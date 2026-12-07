<?php

namespace App\Filament\Resources\PositionResource\Pages;

use App\Filament\Concerns\CreatesInFisheryContext;
use App\Filament\Resources\FisheryResource\Pages\ManagePositions;
use App\Filament\Resources\PositionResource;
use App\Models\AvailabilityBlock;
use App\Models\Position;
use App\Services\AdditionalServiceSync;
use App\Services\FisheryAccess;
use App\Services\FisheryNavigation;
use App\Services\PositionAttributeWriter;
use App\Services\PositionPermitRequirement;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreatePosition extends CreateRecord
{
    use CreatesInFisheryContext;

    protected static string $resource = PositionResource::class;

    protected array $additionalServicesToSync = [];

    /** @var array<int|string, mixed> */
    protected array $attributesToWrite = [];

    /** Wymóg pozwolenia (058) — nie jest kolumną; zapis po modelu przez `PositionPermitRequirement::sync()`. */
    protected array $requiredPermitsToSync = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->additionalServicesToSync = AdditionalServiceSync::extractAdditionalServices($data);

        // ⚠️ Cechy MUSZĄ wypaść ze zbioru przed zapisem modelu: `position_attributes`
        // nie jest kolumną, a zostawione w tablicy trafiłoby do `fill()`.
        $this->attributesToWrite = $data['position_attributes'] ?? [];
        unset($data['position_attributes']);

        $this->requiredPermitsToSync = (array) ($data[PositionPermitRequirement::FIELD] ?? []);
        unset($data[PositionPermitRequirement::FIELD]);

        return FisheryAccess::forceVerifiedFishery($data);
    }

    protected function afterCreate(): void
    {
        AdditionalServiceSync::syncAdditionalServices($this->record, $this->additionalServicesToSync);

        $position = $this->record;
        assert($position instanceof Position);

        app(PositionAttributeWriter::class)->writeForPosition($position, $this->attributesToWrite);

        PositionPermitRequirement::sync($position, $this->requiredPermitsToSync);

        $this->warnAboutBlocksNotCoveringNewPosition($position);
    }

    /**
     * ⚠️ Skutek MATERIALIZOWANIA zbioru blokady: wpis „całe łowisko" trzyma listę
     * konkretnych stanowisk, więc stanowisko założone później NIE wchodzi do niego
     * samo. Operator musi się o tym dowiedzieć przy zapisie, ze wskazaniem, które
     * wpisy go nie obejmują — inaczej nowe stanowisko sprzedaje się w środku
     * zamknięcia całego łowiska (zadanie 016).
     */
    private function warnAboutBlocksNotCoveringNewPosition(Position $position): void
    {
        $blocks = AvailabilityBlock::query()
            ->where('fishery_id', $position->fishery_id)
            ->wholeFishery()
            ->notEndedBefore(now())
            ->get();

        if ($blocks->isEmpty()) {
            return;
        }

        $list = $blocks
            ->map(fn (AvailabilityBlock $block): string => sprintf(
                '%s (%s – %s)',
                $block->reason,
                $block->starts_on->format('d.m.Y'),
                $block->ends_on?->format('d.m.Y') ?? __('until revoked'),
            ))
            ->implode('; ');

        Notification::make()
            ->warning()
            ->title(__('The new position is not covered by existing whole-fishery entries'))
            ->body(__('Add it by hand if it should be: :list', ['list' => $list]))
            ->persistent()
            ->send();
    }

    public function mount(): void
    {
        $this->rememberFisheryContext();
        parent::mount();
    }

    public function getTitle(): string
    {
        return __('Create position');
    }

    public function getBreadcrumbs(): array
    {
        $fisheryId = $this->contextFisheryId;

        return FisheryNavigation::fisheryBreadcrumbs(
            $fisheryId,
            __('Positions'),
            self::sectionUrl($fisheryId),
            __('Create'),
        );
    }

    public function getRedirectUrl(): string
    {
        // Źródłem prawdy jest ZAPISANY rekord, nie parametr URL — przy właścicielu
        // dwóch łowisk rekord mógł wylądować w B, a przekierowanie prowadzić do A.
        $fisheryId = $this->record->fishery_id ?? $this->contextFisheryId;

        return self::sectionUrl($fisheryId);
    }

    private static function sectionUrl(int|string|null $fisheryId): string
    {
        return FisheryNavigation::fisherySectionUrl(
            PositionResource::class,
            ManagePositions::class,
            $fisheryId,
        );
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            $this->getCreateAnotherFormAction()
                ->label(__('Create and create another position')),
            $this->getCancelFormAction(),
        ];
    }
}
