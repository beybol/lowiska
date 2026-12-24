<?php

namespace App\Filament\Resources\FisheryResource\Pages;

use App\Filament\Concerns\WritesInTransaction;
use App\Filament\Resources\FisheryResource;
use App\Models\Fishery;
use App\Rules\PublishedFisheryKeepsVerifiedCompany;
use App\Services\FisheryPublication;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditFishery extends EditRecord
{
    // Sprawdzenie firmy i zapis łowiska w jednej transakcji — `mutateFormDataBeforeSave()`.
    use WritesInTransaction;

    protected static string $resource = FisheryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    public function getTitle(): string
    {
        return __('Edit fishery');
    }

    /** Firma mogła stracić weryfikację po walidacji formularza — drugie sprawdzenie pod blokadą (zadanie 089). */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Fishery $fishery */
        $fishery = $this->getRecord();
        $companyId = isset($data['company_id']) ? (int) $data['company_id'] : null;

        if (array_key_exists('company_id', $data)
            && $companyId !== $fishery->company_id
            && ! FisheryPublication::canMoveTo($fishery, $companyId)) {
            throw ValidationException::withMessages(['data.company_id' => PublishedFisheryKeepsVerifiedCompany::message()]);
        }

        return $data;
    }

    /**
     * ⚠️ Flagi wymagań wobec wędkarza wracają z bazy jako `bool`, a stanem `Select`a z opcjami
     * 1/0 musi być liczba: `(string) false` to pusty łańcuch, czyli „nie podano", więc „nie"
     * znikałoby z formularza i ginęło przy zapisie (`panel-admina.md` §2). `null` zostaje `null`.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach (FisheryResource::ANGLER_RULE_FLAGS as $flag) {
            if (is_bool($data[$flag] ?? null)) {
                $data[$flag] = (int) $data[$flag];
            }
        }

        return $data;
    }
}
