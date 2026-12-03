<?php

namespace App\Filament\Resources\LongTermPermitResource\Pages;

use App\Filament\Resources\LongTermPermitResource;
use App\Filament\Resources\LongTermPermitResource\Pages\Concerns\ManagesPermitScope;
use App\Models\LongTermPermit;
use App\Services\FisheryAccess;
use App\Services\FisheryNavigation;
use App\Services\LongTermPermitScope;
use Filament\Resources\Pages\CreateRecord;

class CreateLongTermPermit extends CreateRecord
{
    use ManagesPermitScope;

    protected static string $resource = LongTermPermitResource::class;

    /**
     * Administrator bez łowiska w adresie wybiera je w formularzu (R7). Wyłącznie wygoda interfejsu:
     * pole działa tylko w `/admin` (`LongTermPermitResource::choosesFishery()`), a łowisko i tak
     * przechodzi przez bramkę przy zapisie.
     */
    public bool $choosesFishery = false;

    /**
     * Łowisko z `?fishery`, zweryfikowane w `mount()`. Wypełnia formularz (także po „Utwórz i dodaj
     * kolejne", którego żądanie nie niesie `?fishery`); przy zapisie liczy się wyłącznie wartość z pola,
     * ponownie zweryfikowana.
     */
    public ?int $contextFisheryId = null;

    public function mount(): void
    {
        // R-B1: łowisko-kontekst obowiązkowe w panelu właściciela; w `/admin` — wybierane w formularzu.
        if (FisheryAccess::isAdminPanel() && blank(request()->get('fishery'))) {
            $this->choosesFishery = true;
        } else {
            $this->contextFisheryId = FisheryAccess::assertFisheryAccessOrAbort();
        }

        parent::mount();
    }

    protected function fillForm(): void
    {
        parent::fillForm();

        if (! $this->choosesFishery) {
            $this->data[LongTermPermitScope::CONTEXT] = $this->contextFisheryId;
        }
    }

    public function getTitle(): string
    {
        return __('Create long term permit');
    }

    public function getBreadcrumbs(): array
    {
        $fisheryId = $this->contextFisheryId;

        return FisheryNavigation::fisheryBreadcrumbs(
            $fisheryId,
            __('Long term permits'),
            self::permitSectionUrl($fisheryId),
            __('Create'),
        );
    }

    /**
     * ⚠️ R-B1 warstwa 3: łowisko-kontekst z pola formularza przechodzi PONOWNIE przez bramkę — żądanie
     * zapisu nie niesie `?fishery`. Organizację pozwolenia ustawia serwer z tego łowiska.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $contextFisheryId = FisheryAccess::assertFisheryAccessOrAbort($data[LongTermPermitScope::CONTEXT] ?? null);
        $organizationId = (int) FisheryAccess::findFishery($contextFisheryId)?->organization_id;

        $data = $this->resolveScope($data, $contextFisheryId, $organizationId);
        $data['organization_id'] = $organizationId;

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var LongTermPermit $permit */
        $permit = $this->record;

        LongTermPermitScope::sync($permit, $this->resolvedScope);
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            $this->getCreateAnotherFormAction()
                ->label(__('Create and create another long term permit')),
            $this->getCancelFormAction(),
        ];
    }

    public function getRedirectUrl(): string
    {
        // Lista łowiska, z którego utworzono — zweryfikowane przy zapisie, w zakresie z definicji.
        return self::permitSectionUrl($this->resolvedScope[0] ?? $this->contextFisheryId);
    }
}
