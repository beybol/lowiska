<?php

namespace App\Filament\Resources\PositionResource\Pages;

use App\Enums\PositionStatus;
use App\Filament\Resources\FisheryResource\Pages\ManagePositions;
use App\Filament\Resources\PositionResource;
use App\Models\Position;
use App\Services\AdditionalServiceSync;
use App\Services\CollisionGate;
use App\Services\FisheryAccess;
use App\Services\FisheryNavigation;
use App\Services\PositionAttributeWriter;
use App\Services\PositionPermitRequirement;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditPosition extends EditRecord
{
    protected static string $resource = PositionResource::class;

    protected array $additionalServicesToSync = [];

    /** @var array<int|string, mixed> */
    protected array $attributesToWrite = [];

    /** Wymóg pozwolenia (058) — nie jest kolumną; zapis po modelu przez `PositionPermitRequirement::sync()`. */
    protected array $requiredPermitsToSync = [];

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->additionalServicesToSync = AdditionalServiceSync::extractAdditionalServices($data);

        // ⚠️ Jak przy tworzeniu — `position_attributes` nie jest kolumną.
        $this->attributesToWrite = $data['position_attributes'] ?? [];
        unset($data['position_attributes']);

        $this->requiredPermitsToSync = (array) ($data[PositionPermitRequirement::FIELD] ?? []);
        unset($data[PositionPermitRequirement::FIELD]);

        // ⚠️ Bramka MUSI działać także przy edycji, nie tylko przy tworzeniu.
        // `mount()` sprawdza łowisko rekordu SPRZED zmiany, a `fishery_id` jest
        // w formularzu polem `Hidden` — bez tego dało się przenieść własny rekord
        // pod cudze łowisko, podmieniając wartość w żądaniu zapisu.
        $data = FisheryAccess::forceVerifiedFishery($data);

        // ⚠️ Wycofanie stanowiska z przyszłymi rezerwacjami wymaga jawnej decyzji (ADR-027, zadanie 044):
        // pozostałe zmiany zapisują się teraz, a samo wycofanie — na ekranie decyzji, razem z decyzjami.
        $position = $this->record;
        $withdrawing = PositionStatus::tryFrom((string) (($data['status'] ?? null) instanceof PositionStatus ? $data['status']->value : ($data['status'] ?? '')));

        if ($position instanceof Position && $position->status === PositionStatus::Available && $withdrawing === PositionStatus::Withdrawn) {
            $this->withdrawalDecisionUrl = (new CollisionGate)->forWithdrawal($position);

            if ($this->withdrawalDecisionUrl !== null) {
                $data['status'] = PositionStatus::Available->value;
            }
        }

        return $data;
    }

    /** Ekran decyzji o rezerwacjach przy wycofaniu — po zapisie pozostałych zmian. */
    protected ?string $withdrawalDecisionUrl = null;

    protected function afterSave(): void
    {
        AdditionalServiceSync::syncAdditionalServices($this->record, $this->additionalServicesToSync);

        $position = $this->record;
        assert($position instanceof Position);

        app(PositionAttributeWriter::class)->writeForPosition($position, $this->attributesToWrite);

        PositionPermitRequirement::sync($position, $this->requiredPermitsToSync);
    }

    public function mount(string|int $record): void
    {
        parent::mount($record);
        $this->record->load('additionalServices', 'attributeValues.attribute', 'groups');
        FisheryAccess::assertFisheryAccessOrAbort($this->record->fishery_id);

        $this->form->fill(
            PositionResource::getEloquentFormData($this->record)
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            // ⚠️ Usunięcie nie omija mechanizmu kolizji (047, F1) — reguła w `CollisionGate`.
            DeleteAction::make()->before(fn (DeleteAction $action) => PositionResource::refuseDeletionWithReservations(collect([$this->position()]), $action)),
        ];
    }

    protected function getFormActions(): array
    {
        return FisheryNavigation::getEditFormActionsForFishery(
            $this->record,
            $this->getSaveFormAction(),
            $this->getCancelFormAction(),
        );
    }

    public function getBreadcrumbs(): array
    {
        $fisheryId = $this->record->fishery_id ?? null;

        return FisheryNavigation::fisheryBreadcrumbs(
            $fisheryId,
            __('Positions'),
            self::sectionUrl($fisheryId),
            __('Edit'),
        );
    }

    public function getRedirectUrl(): string
    {
        if ($this->withdrawalDecisionUrl !== null) {
            Notification::make()->warning()
                ->title(__('Other changes were saved. Withdrawing the position needs a decision about its reservations.'))
                ->send();

            return $this->withdrawalDecisionUrl;
        }

        return self::sectionUrl($this->record->fishery_id ?? null);
    }

    private static function sectionUrl(int|string|null $fisheryId): string
    {
        return FisheryNavigation::fisherySectionUrl(
            PositionResource::class,
            ManagePositions::class,
            $fisheryId,
        );
    }

    public function getFormState(): array
    {
        return PositionResource::getEloquentFormData($this->record);
    }

    public function getTitle(): string
    {
        return __('Edit position');
    }

    private function position(): Position
    {
        $record = $this->getRecord();
        assert($record instanceof Position);

        return $record;
    }
}
