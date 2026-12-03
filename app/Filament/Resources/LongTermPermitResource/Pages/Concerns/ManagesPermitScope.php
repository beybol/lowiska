<?php

namespace App\Filament\Resources\LongTermPermitResource\Pages\Concerns;

use App\Filament\Resources\FisheryResource\Pages\ManageLongTermPermits;
use App\Filament\Resources\LongTermPermitResource;
use App\Models\Fishery;
use App\Services\FisheryAccess;
use App\Services\FisheryNavigation;
use App\Services\LongTermPermitScope;
use Filament\Actions\Action;

/**
 * Wspólne dla tworzenia i edycji pozwolenia: łowisko-kontekst, złożenie zakresu z formularza
 * i potwierdzenie ograniczenia zakresu (R6).
 *
 * @property array<string, mixed>|null $data
 */
trait ManagesPermitScope
{
    /**
     * Zakres złożony i zwalidowany przy zapisie — zapisywany po utworzeniu/zapisie rekordu.
     *
     * @var list<int>
     */
    private array $resolvedScope = [];

    /**
     * Zakres z danych formularza → walidacja → pola nie-kolumny usunięte z danych.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function resolveScope(array $data, ?int $contextFisheryId, ?int $organizationId): array
    {
        $scope = LongTermPermitScope::resolve(
            $contextFisheryId,
            (bool) ($data[LongTermPermitScope::TOGGLE] ?? false),
            $data[LongTermPermitScope::FIELD] ?? [],
        );

        LongTermPermitScope::validate($scope, $organizationId, $contextFisheryId);

        /** @var list<int> $scope */
        $this->resolvedScope = $scope;

        unset($data[LongTermPermitScope::FIELD], $data[LongTermPermitScope::TOGGLE], $data[LongTermPermitScope::CONTEXT]);

        return $data;
    }

    /**
     * R6: wyłączenie „Obejmuje wiele łowisk" przy innych zaznaczonych łowiskach — po potwierdzeniu.
     * Anulowanie zostawia przełącznik włączony (formularz cofnął go przed otwarciem okna).
     */
    public function limitScopeAction(): Action
    {
        return Action::make('limitScope')
            ->requiresConfirmation()
            ->modalHeading(fn (): string => __('Limit the permit to fishery :name?', [
                'name' => FisheryAccess::findFishery($this->data[LongTermPermitScope::CONTEXT] ?? null)->name ?? '',
            ]))
            ->modalDescription(fn (): string => __('The permit will disappear from: :names.', [
                'names' => $this->otherScopeNames(),
            ]))
            ->modalSubmitActionLabel(__('Limit'))
            ->action(function (): void {
                $this->data[LongTermPermitScope::FIELD] = [];
                $this->data[LongTermPermitScope::TOGGLE] = false;
            });
    }

    private function otherScopeNames(): string
    {
        $selected = array_filter(
            (array) ($this->data[LongTermPermitScope::FIELD] ?? []),
            fn (mixed $id): bool => is_numeric($id),
        );

        $query = Fishery::query()->whereKey(array_map('intval', $selected));

        if (! FisheryAccess::isAdminPanel()) {
            $query->forCurrentUser();
        }

        return $query->orderBy('name')->pluck('name')->implode(', ');
    }

    protected static function permitSectionUrl(int|string|null $fisheryId): string
    {
        return FisheryNavigation::fisherySectionUrl(
            LongTermPermitResource::class,
            ManageLongTermPermits::class,
            $fisheryId,
        );
    }
}
