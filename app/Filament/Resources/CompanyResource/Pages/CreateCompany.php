<?php

namespace App\Filament\Resources\CompanyResource\Pages;

use App\Filament\Concerns\WritesInTransaction;
use App\Filament\Resources\CompanyResource;
use App\Models\Company;
use App\Models\User;
use App\Services\FisheryAccess;
use App\Services\Payments\Accounts\CompanyPaymentAccounts;
use Filament\Resources\Pages\CreateRecord;

/**
 * ⚠️ Do zadania 012 ta strona pełniła podwójną rolę: zwykłego formularza firmy
 * oraz „kroku 1" ręcznego kreatora zakładania łowiska (tryb `?wizard=1`, własny
 * nagłówek z gołym `<select>`, przekierowania przez `selectCompany()`).
 * Kreator jest teraz natywnym `Wizard`-em w `FisheryResource\Pages\CreateFishery`
 * i zakłada firmę u siebie, więc tamta gałąź zniknęła w całości (ADR-006).
 */
class CreateCompany extends CreateRecord
{
    // Zgłoszenie do Tpay wychodzi dopiero po zatwierdzeniu zapisu firmy (zadanie 089).
    use WritesInTransaction;

    protected static string $resource = CompanyResource::class;

    /**
     * Właściciel zakłada firmę w swojej organizacji; admin wybiera konto właściciela w formularzu
     * (zadania 054, 056 R7). Reguła: `CompanyResource::assignOrganization()`.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return CompanyResource::assignOrganization($data);
    }

    /** Zgłoszenie do Tpay (zadanie 089) — osobą kontaktową jest konto wybrane przez admina albo zalogowany właściciel. */
    protected function afterCreate(): void
    {
        /** @var Company $company */
        $company = $this->getRecord();
        $contact = FisheryAccess::isAdminPanel() ? $company->organization?->owner() : auth()->user();

        if ($contact instanceof User) {
            app(CompanyPaymentAccounts::class)->register($company, $contact);
        }
    }

    protected function getFormActions(): array
    {
        return [
            parent::getCreateFormAction(),
            $this->getCreateAnotherFormAction()
                ->label(__('Create and create another company')),
            parent::getCancelFormAction(),
        ];
    }

    public function getTitle(): string
    {
        return __('Create company');
    }
}
