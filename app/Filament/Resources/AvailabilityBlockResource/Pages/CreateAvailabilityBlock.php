<?php

namespace App\Filament\Resources\AvailabilityBlockResource\Pages;

use App\Filament\Concerns\CreatesInFisheryContext;
use App\Filament\Resources\AvailabilityBlockResource;
use App\Filament\Resources\FisheryResource\Pages\ManageAvailabilityBlocks;
use App\Services\CollisionGate;
use App\Services\FisheryAccess;
use App\Services\FisheryNavigation;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAvailabilityBlock extends CreateRecord
{
    use CreatesInFisheryContext;

    protected static string $resource = AvailabilityBlockResource::class;

    /**
     * ⚠️ Bramka przy zapisie jest obowiązkowa: `fishery_id` przychodzi z pola
     * `Hidden`, czyli od klienta (`autoryzacja.md` §4, warstwa 3).
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // ⚠️ Kolejność: NAJPIERW weryfikacja łowiska, potem etykieta. `withSelectionLabel()`
        // wyszukuje grupę po `fishery_id`, więc musi dostać wartość już przepuszczoną
        // przez bramkę — odwrotne zagnieżdżenie liczyło etykietę z danych od klienta
        // i było bezpieczne wyłącznie dlatego, że bramka przerywa przez `abort()`.
        return AvailabilityBlockResource::withSelectionLabel(FisheryAccess::forceVerifiedFishery($data));
    }

    /**
     * ⚠️ Blokada kolidująca z rezerwacjami NIE zapisuje się tutaj — szkic idzie do ekranu decyzji,
     * gdzie zmiana i decyzje zapisują się razem (ADR-027, zadanie 044). Bez kolizji — jak dotąd.
     * Zawieszenie cechy tylko informuje o objętych rezerwacjach (ADR-027 pkt 8).
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $gate = (new CollisionGate)->forBlock($data, (array) ($this->data['positions'] ?? []));

        if ($gate['redirect'] !== null) {
            $this->redirect($gate['redirect']);
            $this->halt();
        }

        if ($gate['informational'] > 0) {
            Notification::make()->info()
                ->title(trans_choice('The suspension applies to :count reservation|The suspension applies to :count reservations', $gate['informational'], ['count' => $gate['informational']]))
                ->send();
        }

        return parent::handleRecordCreation($data);
    }

    public function mount(): void
    {
        $this->rememberFisheryContext();
        parent::mount();
    }

    public function getTitle(): string
    {
        return __('Create availability block');
    }

    public function getBreadcrumbs(): array
    {
        $fisheryId = $this->contextFisheryId;

        return FisheryNavigation::fisheryBreadcrumbs(
            $fisheryId,
            __('Availability blocks'),
            self::sectionUrl($fisheryId),
            __('Create'),
        );
    }

    public function getRedirectUrl(): string
    {
        // Źródłem prawdy jest ZAPISANY rekord, nie parametr URL.
        $fisheryId = $this->record->fishery_id ?? $this->contextFisheryId;

        return self::sectionUrl($fisheryId);
    }

    private static function sectionUrl(int|string|null $fisheryId): string
    {
        return FisheryNavigation::fisherySectionUrl(
            AvailabilityBlockResource::class,
            ManageAvailabilityBlocks::class,
            $fisheryId,
        );
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            $this->getCreateAnotherFormAction()
                ->label(__('Create and create another availability block')),
            $this->getCancelFormAction(),
        ];
    }
}
