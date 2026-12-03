<?php

namespace App\Filament\Resources\LongTermPermitResource\Pages;

use App\Filament\Resources\LongTermPermitResource;
use App\Filament\Resources\LongTermPermitResource\Pages\Concerns\ManagesPermitScope;
use App\Models\LongTermPermit;
use App\Services\FisheryAccess;
use App\Services\FisheryNavigation;
use App\Services\LongTermPermitScope;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * @property LongTermPermit $record
 */
class EditLongTermPermit extends EditRecord
{
    use ManagesPermitScope;

    protected static string $resource = LongTermPermitResource::class;

    /**
     * Łowisko z `?fishery`, zweryfikowane w `mount()` (dostęp + bieżący zakres). Pusty wyłącznie w `/admin`.
     * Przy zapisie liczy się wartość z pola formularza, ponownie zweryfikowana.
     */
    public ?int $contextFisheryId = null;

    public function mount(int|string $record): void
    {
        $permit = $this->resolveRecord($record);

        if ($permit instanceof LongTermPermit) {
            $this->contextFisheryId = self::verifiedContext($permit, request()->get('fishery'));
        }

        parent::mount($record);
    }

    /**
     * ⚠️ R-B1 warstwa 2: łowisko-kontekst to dane od klienta — przechodzi przez bramkę dostępu i musi
     * należeć do BIEŻĄCEGO zakresu pozwolenia, inaczej 404. W panelu właściciela jest obowiązkowe;
     * w `/admin` edycja bez łowiska jest dozwolona (R7).
     */
    private static function verifiedContext(LongTermPermit $permit, mixed $fisheryId): ?int
    {
        if (blank($fisheryId) && FisheryAccess::isAdminPanel()) {
            return null;
        }

        $fisheryId = FisheryAccess::assertFisheryAccessOrAbort(is_numeric($fisheryId) ? $fisheryId : 'invalid');

        if (! LongTermPermitScope::covers($permit, $fisheryId)) {
            abort(404);
        }

        return $fisheryId;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $live = LongTermPermitScope::liveFisheryIds($this->record);
        $context = $this->contextFisheryId;

        $data[LongTermPermitScope::CONTEXT] = $context;
        $data[LongTermPermitScope::TOGGLE] = $context !== null && count($live) > 1;
        $data[LongTermPermitScope::FIELD] = array_values(array_filter($live, fn (int $id): bool => $id !== $context));

        return $data;
    }

    /**
     * ⚠️ R-B1 warstwa 3: bramka przy zapisie, bezstanowa — kontekst z pola formularza weryfikowany
     * PONOWNIE (żądanie Livewire nie niesie `?fishery`). Organizacja pozwolenia się nie zmienia.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $context = self::verifiedContext($this->record, $data[LongTermPermitScope::CONTEXT] ?? null);

        $data = $this->resolveScope($data, $context, (int) $this->record->organization_id);
        unset($data['organization_id']);

        return $data;
    }

    protected function afterSave(): void
    {
        LongTermPermitScope::sync($this->record, $this->resolvedScope);
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    public function getTitle(): string
    {
        return __('Edit long term permit');
    }

    protected function getFormActions(): array
    {
        $cancel = $this->getCancelFormAction();

        if ($this->contextFisheryId !== null) {
            $cancel = FisheryNavigation::getBackToFisheryManagementAction($this->contextFisheryId, 'cancel')($cancel);
        }

        return [$this->getSaveFormAction(), $cancel];
    }

    public function getBreadcrumbs(): array
    {
        return FisheryNavigation::fisheryBreadcrumbs(
            $this->contextFisheryId,
            __('Long term permits'),
            self::permitSectionUrl($this->contextFisheryId),
            __('Edit'),
        );
    }

    public function getRedirectUrl(): string
    {
        return self::permitSectionUrl($this->contextFisheryId);
    }
}
