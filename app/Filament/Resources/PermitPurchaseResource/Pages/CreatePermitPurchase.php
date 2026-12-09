<?php

namespace App\Filament\Resources\PermitPurchaseResource\Pages;

use App\Enums\PaymentStatus;
use App\Enums\ReservationSource;
use App\Filament\Concerns\CreatesInFisheryContext;
use App\Filament\Resources\FisheryResource\Pages\ManagePermitPurchases;
use App\Filament\Resources\PermitPurchaseResource;
use App\Filament\Resources\PermitPurchaseResource\PermitHolderData;
use App\Filament\Resources\PermitPurchaseResource\PermitPurchaseActions;
use App\Filament\Resources\ReservationResource\ReservationActions;
use App\Filament\Resources\ReservationResource\ReservationFormSchema;
use App\Filament\Resources\ReservationResource\ReservationFormSubmission;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\PermitPurchase;
use App\Services\AnglerDetails;
use App\Services\FisheryAccess;
use App\Services\FisheryNavigation;
use App\Services\Permits\PermitLinking;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleRequest;
use App\Services\Permits\PermitSalesCount;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * „Dodaj pozwolenie" — wpis pozwolenia sprzedanego poza systemem (zadanie 062), PEŁNA strona jak formularz
 * rezerwacji: wędkarz z podpowiedzią istniejącego (052), rodzaj pozwolenia, imię i nazwisko dziecka przy pozwoleniu
 * dla dziecka, cena z rodzaju albo uzgodniona z powodem, numer automatyczny albo z papierowego pozwolenia.
 *
 * ⚠️ **Zapis idzie przez `PermitSale`, nie przez `Model::create()`** — odmowa (limit, „jedno na osobę", koniec
 * sezonu, brak pozwolenia opiekuna) wraca komunikatem i zostawia formularz otwarty. Po zapisie mail do wędkarza
 * (`PermitLinking`). Łowisko z pola `Hidden` to dane od klienta — przechodzi przez `forceVerifiedFishery()`,
 * a rodzaj i relacja wędkarza są wyszukiwane wyłącznie w tym łowisku.
 */
class CreatePermitPurchase extends CreateRecord
{
    use CreatesInFisheryContext;

    /** Czy mail o pozwoleniu wyszedł — komunikat po zapisie mówi prawdę także przy limicie wysyłek (przegląd 058–064). */
    protected bool $mailed = false;

    protected static string $resource = PermitPurchaseResource::class;

    public function mount(): void
    {
        $this->rememberFisheryContext();
        parent::mount();
    }

    public function form(Schema $schema): Schema
    {
        $fishery = fn (Get $get): ?Fishery => ReservationFormSchema::verifiedFishery($get('fishery_id'));

        return $schema->columns(1)->components([
            Hidden::make('fishery_id')->default(fn (): mixed => request()->get('fishery')),
            Grid::make(['default' => 1, 'lg' => 2])->schema([
                ReservationFormSchema::newAnglerSection($fishery, PermitHolderData::afterAnglerPicked()),
                Section::make(__('Permit'))->schema([
                    Select::make('long_term_permit_id')
                        ->label(__('Permit type'))
                        ->options(fn (Get $get): array => self::permitOptions($fishery($get)))
                        ->required()
                        ->live(),
                    Text::make(fn (Get $get): string => self::permitSummary($fishery($get), self::permit($fishery($get), $get('long_term_permit_id'))))
                        ->visible(fn (Get $get): bool => self::permit($fishery($get), $get('long_term_permit_id')) !== null),
                    TextInput::make('child_name')
                        ->label(__('Name of the child'))
                        ->helperText(__('The angler above is the guardian and needs their own valid permit covering this fishery.'))
                        ->maxLength(255)
                        ->visible(fn (Get $get): bool => (bool) self::permit($fishery($get), $get('long_term_permit_id'))?->is_for_child)
                        ->required(fn (Get $get): bool => (bool) self::permit($fishery($get), $get('long_term_permit_id'))?->is_for_child),
                    // Dane dodatkowe posiadacza (zadanie 072, R29) — numer do kopii przy pozwoleniu, nie do konta.
                    ...PermitHolderData::formFields($fishery, fn (?Fishery $resolved, mixed $id): ?LongTermPermit => self::permit($resolved, $id)),
                    // Płatność (zadanie 087) — domyślnie „nieopłacone" (R78); nieopłacone nie daje uprawnień, wpłata potwierdza.
                    PermitPurchaseActions::paymentSelect()
                        ->helperText(__('An unpaid permit gives no rights until it is paid. "Pay on site" counts as paid.')),
                    TextInput::make('number')
                        ->label(__('Permit number'))
                        ->helperText(__('Leave empty to number it automatically (year/next number). Enter the number of a paper permit to keep it.'))
                        ->maxLength(32),
                    Toggle::make('agreed')->label(__('Agreed price'))->live(),
                    Grid::make(2)->schema([
                        TextInput::make('agreed_total')->label(__('Agreed price'))->numeric()->minValue(0)->required(),
                        TextInput::make('agreed_reason')->label(__('Reason for the agreed price'))->maxLength(500)->required(),
                    ])->visible(fn (Get $get): bool => (bool) $get('agreed')),
                ]),
            ]),
        ]);
    }

    /**
     * Rodzaje, które łowisko może dziś sprzedać: aktywne, tej organizacji, z zakresem obejmującym łowisko.
     *
     * @return Collection<int, LongTermPermit>
     */
    private static function permits(?Fishery $fishery): Collection
    {
        return $fishery === null ? new Collection : self::permitsOf((int) $fishery->getKey(), (int) $fishery->organization_id);
    }

    /**
     * Jedno zapytanie na żądanie — opcje, podsumowanie i widoczność pól pytają o te same rodzaje.
     *
     * @return Collection<int, LongTermPermit>
     */
    private static function permitsOf(int $fisheryId, int $organizationId): Collection
    {
        return once(fn (): Collection => LongTermPermit::query()
            ->whereHas('fisheries', fn ($fisheries) => $fisheries->whereKey($fisheryId))
            ->where('long_term_permits.organization_id', $organizationId)
            ->isActive()
            ->ordered()
            ->get());
    }

    /**
     * @return array<int, string>
     */
    private static function permitOptions(?Fishery $fishery): array
    {
        return self::permits($fishery)
            ->mapWithKeys(fn (LongTermPermit $permit): array => [(int) $permit->getKey() => $permit->name.' · '.$permit->valid_from?->format('d.m.Y').' – '.$permit->valid_to?->format('d.m.Y')])
            ->all();
    }

    private static function permit(?Fishery $fishery, mixed $id): ?LongTermPermit
    {
        return is_numeric($id) ? self::permits($fishery)->firstWhere('id', (int) $id) : null;
    }

    private static function permitSummary(?Fishery $fishery, ?LongTermPermit $permit): string
    {
        if ($permit === null) {
            return '';
        }

        return collect([
            __('Price').': '.$permit->priceLabel($fishery?->currency?->name),
            __('Sold').': '.$permit->soldLabel(),
            // Miejsca trzymane przez zakupy online w toku liczą się do limitu (zadanie 074, R125).
            PermitSalesCount::heldLabel($permit, $fishery),
            $permit->is_for_child ? __('Permit for a child') : null,
        ])->filter()->implode(' · ');
    }

    /**
     * ⚠️ Zapis przez serwis — odmowa wraca komunikatem i zatrzymuje zapis (formularz zostaje).
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $data = FisheryAccess::forceVerifiedFishery($data);
        $fishery = Fishery::query()->findOrFail($data['fishery_id']);
        // ⚠️ Rodzaj i relacja wędkarza od klienta — wyłącznie z TEGO łowiska.
        $permit = self::permit($fishery, $data['long_term_permit_id'] ?? null);
        abort_if($permit === null, 404);

        $angler = filled($data['fishery_angler_id'] ?? null)
            ? (ReservationFormSubmission::findAngler($fishery, $data['fishery_angler_id']) ?? abort(404))
            : new AnglerDetails(
                name: (string) $data['angler_name'],
                email: $data['angler_email'] ?? null,
                phone: $data['angler_phone'] ?? null,
                notes: $data['angler_notes'] ?? null,
            );

        $outcome = (new PermitSale)->sell(new PermitSaleRequest(
            fishery: $fishery,
            permit: $permit,
            angler: $angler,
            source: FisheryAccess::isAdminPanel() ? ReservationSource::Admin : ReservationSource::Operator,
            actor: auth()->user(),
            childName: $data['child_name'] ?? null,
            agreedPriceCents: ! empty($data['agreed']) ? ReservationActions::toCents($data['agreed_total'] ?? null) : null,
            agreedPriceReason: ! empty($data['agreed']) ? ($data['agreed_reason'] ?? null) : null,
            number: $data['number'] ?? null,
            holderCardNumber: $data['holder_card_number'] ?? null,
            paymentStatus: self::paymentOf($data['payment_status'] ?? null),
        ));

        if (! $outcome->succeeded || $outcome->purchase === null) {
            Notification::make()->danger()->title(__('The permit was not saved'))->body($outcome->message())->send();
            $this->halt();
        }

        $this->mailed = (new PermitLinking)->requestConfirmation($outcome->purchase);

        return $outcome->purchase;
    }

    /** Płatność z formularza to dane od klienta — wyłącznie statusy ustawiane ręcznie, inaczej „nieopłacone" (087). */
    private static function paymentOf(mixed $value): PaymentStatus
    {
        return is_string($value) && array_key_exists($value, PaymentStatus::manualOptions())
            ? PaymentStatus::from($value)
            : PaymentStatus::Unpaid;
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return __('The permit was saved');
    }

    /**
     * ⚠️ Komunikat jest TEN SAM bez względu na to, czy adres ma konto w portalu (ADR-024 pkt 3).
     */
    protected function getCreatedNotification(): ?Notification
    {
        $purchase = $this->record instanceof PermitPurchase ? $this->record : null;

        return Notification::make()
            ->success()
            ->title($this->getCreatedNotificationTitle().($purchase !== null ? ' — '.__('No. :number', ['number' => $purchase->number]) : ''))
            ->body(match (true) {
                $this->mailed => __('The angler was emailed about the permit.'),
                $purchase?->fresh()?->needsContact() === true => __('The email was not sent — the permit is on the "To contact" list.'),
                default => null,
            });
    }

    public function getRedirectUrl(): string
    {
        // Źródłem prawdy jest ZAPISANY rekord, nie parametr URL.
        $fisheryId = $this->record->fishery_id ?? $this->contextFisheryId;

        return FisheryNavigation::fisherySectionUrl(PermitPurchaseResource::class, ManagePermitPurchases::class, $fisheryId);
    }

    public function getTitle(): string
    {
        return __('Add permit');
    }

    public function getBreadcrumbs(): array
    {
        // ⚠️ Okruszki renderują się przy KAŻDYM żądaniu Livewire (pola `live()`), a te nie niosą `?fishery`.
        $fisheryId = $this->contextFisheryId;

        return FisheryNavigation::fisheryBreadcrumbs(
            $fisheryId,
            __('Angler permits'),
            FisheryNavigation::fisherySectionUrl(PermitPurchaseResource::class, ManagePermitPurchases::class, $fisheryId),
            __('Add permit'),
        );
    }

    protected function getFormActions(): array
    {
        return [$this->getCreateFormAction()->label(__('Save the permit')), $this->getCancelFormAction()];
    }
}
