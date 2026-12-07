<?php

namespace App\Filament\Resources\PositionGroupResource\Pages;

use App\Filament\Concerns\CreatesInFisheryContext;
use App\Filament\Resources\FisheryResource\Pages\ManagePositionGroups;
use App\Filament\Resources\PositionGroupResource;
use App\Services\FisheryAccess;
use App\Services\FisheryNavigation;
use Filament\Resources\Pages\CreateRecord;

class CreatePositionGroup extends CreateRecord
{
    use CreatesInFisheryContext;

    protected static string $resource = PositionGroupResource::class;

    /**
     * ⚠️ Bramka przy zapisie jest obowiązkowa: `fishery_id` przychodzi z pola
     * `Hidden`, czyli od klienta (`autoryzacja.md` §4, warstwa 3).
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return FisheryAccess::forceVerifiedFishery($data);
    }

    public function mount(): void
    {
        $this->rememberFisheryContext();
        parent::mount();
    }

    public function getTitle(): string
    {
        return __('Create position group');
    }

    public function getBreadcrumbs(): array
    {
        $fisheryId = $this->contextFisheryId;

        return FisheryNavigation::fisheryBreadcrumbs(
            $fisheryId,
            __('Position groups'),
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
            PositionGroupResource::class,
            ManagePositionGroups::class,
            $fisheryId,
        );
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            $this->getCreateAnotherFormAction()
                ->label(__('Create and create another position group')),
            $this->getCancelFormAction(),
        ];
    }
}
