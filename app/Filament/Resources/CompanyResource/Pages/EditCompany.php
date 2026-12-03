<?php

namespace App\Filament\Resources\CompanyResource\Pages;

use App\Filament\Resources\CompanyResource;
use App\Models\Company;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCompany extends EditRecord
{
    protected static string $resource = CompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * Pole „Owner" (tylko `/admin`) nie jest kolumną — w edycji pokazuje właściciela organizacji firmy.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Company $company */
        $company = $this->getRecord();
        $data[CompanyResource::OWNER_FIELD] = $company->organization?->owner()?->id;

        return $data;
    }

    /**
     * Zmiana konta w polu „Owner" przepina firmę do organizacji tego konta (zadanie 056 R7), a hak
     * `updated` w `Company` — jej łowiska.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Company $company */
        $company = $this->getRecord();

        return CompanyResource::assignOrganization($data, $company);
    }

    public function getTitle(): string
    {
        return __('Edit company');
    }
}
