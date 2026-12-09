<?php

namespace App\Filament\Resources\FisheryResource\Pages;

use App\Filament\Resources\FisheryResource;
use App\Filament\Resources\PermitPurchaseResource;
use App\Filament\Resources\ReservationResource;
use App\Models\Fishery;
use App\Models\PermitPurchase;
use App\Models\Reservation;
use App\Services\Booking\ReservationBooking;
use App\Services\FisheryNavigation;
use App\Services\Permits\PermitSale;
use App\Support\RowActions;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * „Do kontaktu" — JEDNA kolejka spraw operatora: rezerwacje i pozwolenia wędkarzy, których wędkarza trzeba
 * powiadomić inną drogą (brak adresu, błąd wysyłki, „To nie ja", rezygnacja z pozwolenia) — zadanie 062, R5.
 *
 * ⚠️ Tabela na danych własnych (`records()`), bo łączy dwa modele. Filament NIE zawęża takich danych ani nie pyta
 * polityk: wiersze biorą się WYŁĄCZNIE z relacji łowiska strony (dostęp do niego sprawdza `mount()` przez politykę
 * rodzica), a akcja „Oznacz jako załatwione" pobiera rekord ponownie z tej relacji i pyta `update` na NIM.
 * Klucz wiersza (`reservation-12`, `permit-7`) to dane od klienta.
 */
class ManageToContact extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = FisheryResource::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-phone';

    protected string $view = 'filament.resources.fishery-resource.pages.manage-to-contact';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        // ⚠️ Dostęp jawnie przez politykę rodzica — strona nie ma własnej polityki (`autoryzacja.md` §5).
        abort_unless(auth()->user()?->can('view', $this->getRecord()) ?? false, 404);
    }

    public static function getNavigationLabel(): string
    {
        return __('To contact');
    }

    public function getTitle(): string
    {
        return __('To contact').': '.$this->fishery()->name;
    }

    public function getBreadcrumb(): string
    {
        return __('To contact');
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return FisheryNavigation::fisheryBreadcrumbs($this->fishery()->getKey(), __('To contact'));
    }

    private function fishery(): Fishery
    {
        /** @var Fishery $fishery */
        $fishery = $this->getRecord();

        return $fishery;
    }

    /**
     * @param  array<string, mixed>  $urlParameters
     * @return array<int, NavigationItem>
     */
    public static function getNavigationItems(array $urlParameters = []): array
    {
        $items = parent::getNavigationItems($urlParameters);
        $fishery = $urlParameters['record'] ?? null;

        if ($fishery instanceof Fishery) {
            foreach ($items as $item) {
                $item->badge(static::badgeFor($fishery), 'danger');
            }
        }

        return $items;
    }

    public static function badgeFor(Fishery $fishery): ?string
    {
        $count = $fishery->reservations()->toContact()->count() + $fishery->permitPurchases()->toContact()->count();

        return $count > 0 ? (string) $count : null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (array $filters): Collection => $this->rows($filters['type']['value'] ?? null))
            ->columns([
                TextColumn::make('type')
                    ->label(__('Type'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'permit' ? __('Permit') : __('Reservation'))
                    ->color(fn (string $state): string => $state === 'permit' ? 'info' : 'gray'),
                TextColumn::make('angler')
                    ->label(__('Angler'))
                    ->description(fn (array $record): ?string => $record['phone'])
                    ->placeholder(__('Access revoked'))
                    ->wrap(),
                TextColumn::make('subject')
                    ->label(__('Concerns'))
                    ->description(fn (array $record): ?string => $record['detail'])
                    ->wrap(),
                TextColumn::make('status')
                    ->label(__('Status')),
                TextColumn::make('since')
                    ->label(__('Since')),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('Type'))
                    ->options(['reservation' => __('Reservation'), 'permit' => __('Permit')]),
            ])
            ->recordActions([RowActions::menu([
                Action::make('open')
                    ->label(__('View'))
                    ->icon('heroicon-m-eye')
                    ->url(fn (array $record): ?string => $record['url'])
                    ->visible(fn (array $record): bool => $record['url'] !== null),
                Action::make('markHandled')
                    ->label(__('Mark as handled'))
                    ->icon('heroicon-m-phone')
                    ->requiresConfirmation()
                    ->modalHeading(__('The angler has been contacted'))
                    // Widoczność i akcja pytają tę samą politykę (`autoryzacja.md` §5); akcja pobiera rekord ponownie.
                    ->visible(fn (array $record): bool => (bool) $record['can_update'])
                    ->action(function (array $record): void {
                        $model = $this->find((string) $record['key']);
                        abort_if($model === null, 404);
                        Gate::authorize('update', $model);

                        $model instanceof Reservation
                            ? (new ReservationBooking)->markContacted($model)
                            : (new PermitSale)->markContacted($model);

                        Notification::make()->success()->title(__('Saved'))->send();
                    }),
            ])])
            ->emptyStateHeading(__('Nobody to contact'))
            ->emptyStateDescription(__('Reservations and permits whose angler could not be emailed appear here.'));
    }

    /**
     * Wiersze z relacji TEGO łowiska — najdawniej oczekujące na kontakt na górze. Każdy typ tylko dla tego, kto może
     * przeglądać jego listę (`viewAny`) — wiersze niosą dane kontaktowe wędkarzy, a dostęp do łowiska to za mało
     * (przegląd bezpieczeństwa 058–064).
     *
     * @return Collection<string, array<string, mixed>>
     */
    private function rows(?string $type): Collection
    {
        $fishery = $this->fishery();
        $rows = collect();

        if ($type !== 'permit' && Gate::allows('viewAny', Reservation::class)) {
            foreach ($fishery->reservations()->toContact()->with(['angler.user', 'position', 'fishery'])->get() as $reservation) {
                $rows->put('reservation-'.$reservation->getKey(), $this->row('reservation', $reservation, [
                    'subject' => ($reservation->position->name ?? '').' · #'.$reservation->getKey(),
                    'detail' => $reservation->stayLabel(),
                    'status' => ReservationResource::statusLabel($reservation),
                    'url' => Gate::allows('view', $reservation) ? ReservationResource::getUrl('view', ['record' => $reservation]) : null,
                ]));
            }
        }

        if ($type !== 'reservation' && Gate::allows('viewAny', PermitPurchase::class)) {
            foreach ($fishery->permitPurchases()->toContact()->with(['angler.user', 'fishery', 'activeReservations'])->get() as $purchase) {
                $rows->put('permit-'.$purchase->getKey(), $this->row('permit', $purchase, [
                    'subject' => $purchase->permit_name.' · '.__('No. :number', ['number' => $purchase->number]),
                    // Rezygnacja z pozwolenia z rezerwacjami na nim — rezerwacje zostają, operator decyduje (064, R3).
                    'detail' => collect([$purchase->is_for_child ? $purchase->child_name : null, $purchase->seasonLabel(), $purchase->reservationsNotice()])->filter()->implode(' · '),
                    // Płatność (087) — „Do zwrotu" po anulacji wpłaconego pozwolenia: zwrot rozlicza łowisko poza systemem.
                    'status' => $purchase->status->label().' · '.__('Payment').': '.$purchase->payment_status->label(),
                    'url' => FisheryNavigation::fisherySectionUrl(PermitPurchaseResource::class, ManagePermitPurchases::class, $fishery->getKey()),
                ]));
            }
        }

        return $rows->sortBy('since_sort');
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function row(string $type, Reservation|PermitPurchase $model, array $fields): array
    {
        $contact = $model->angler?->effectiveContact() ?? [];
        $since = $model->needs_contact_at;

        return array_merge([
            'key' => $type.'-'.$model->getKey(),
            'type' => $type,
            'can_update' => Gate::allows('update', $model),
            'angler' => $contact['name'] ?? null,
            'phone' => collect([$contact['phone'] ?? null, $contact['email'] ?? null])->filter()->implode(' · ') ?: null,
            'since' => $since === null ? null : CarbonImmutable::instance($since)->setTimezone($this->fishery()->timezoneName())->format('d.m.Y H:i'),
            'since_sort' => $since?->getTimestamp() ?? 0,
        ], $fields);
    }

    /** Rekord wiersza ponownie z relacji łowiska strony — klucz wiersza jest daną od klienta. */
    private function find(string $key): Reservation|PermitPurchase|null
    {
        if (preg_match('/^(reservation|permit)-(\d+)$/', $key, $match) !== 1) {
            return null;
        }

        $relation = $match[1] === 'reservation' ? $this->fishery()->reservations() : $this->fishery()->permitPurchases();

        return $relation->whereKey((int) $match[2])->first();
    }
}
