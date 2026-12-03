<?php

namespace App\Services;

/**
 * Plan przeniesienia własności łowisk i firm z `user_id` na organizacje (zadanie 056, ADR-030).
 *
 * Czysta funkcja wołana z migracji `2026_12_03_100000_create_organizations_and_move_ownership` —
 * osobno, bo logiki w ciele migracji nie da się przetestować na zasianych danych
 * (`dziennik-zmian.md` §2; test: `tests/Unit/OrganizationOwnershipMigratorTest.php`).
 *
 * Reguły:
 * - jedna organizacja na każde konto, które ma firmę albo łowisko; konto zostaje jej członkiem `owner`;
 * - firma należy do organizacji swojego `user_id`;
 * - ⚠️ łowisko Z FIRMĄ należy do organizacji FIRMY, nie swojego `user_id` — migracja domyka korektę
 *   łowisk niespójnych z firmą, wyłączoną z zadania 054 (zadanie 056 R9);
 * - łowisko bez firmy należy do organizacji swojego `user_id`;
 * - rekord bez konta (`user_id` wyzerowane przez `set null` po usunięciu konta) dostaje własną
 *   organizację BEZ członków — `organization_id` jest NOT NULL, a taki rekord był i zostaje
 *   niewidoczny dla każdego operatora.
 */
final class OrganizationOwnershipMigrator
{
    /**
     * @param  list<array{id: int, user_id: int|null}>  $companies
     * @param  list<array{id: int, user_id: int|null, company_id: int|null}>  $fisheries
     * @return array{
     *     organizations: array<string, int|null>,
     *     companies: array<int, string>,
     *     fisheries: array<int, string>,
     *     mismatched_fisheries: list<int>,
     * }
     *   `organizations`: klucz organizacji → id konta-właściciela (null = bez członków);
     *   `companies`/`fisheries`: id rekordu → klucz organizacji;
     *   `mismatched_fisheries`: łowiska, których `user_id` różnił się od `user_id` firmy.
     */
    public static function plan(array $companies, array $fisheries): array
    {
        $organizations = [];
        $companyKeys = [];
        $companyOwners = [];

        foreach ($companies as $company) {
            $key = self::keyFor($company['user_id'], 'company', $company['id']);
            $organizations[$key] = $company['user_id'];
            $companyKeys[$company['id']] = $key;
            $companyOwners[$company['id']] = $company['user_id'];
        }

        $fisheryKeys = [];
        $mismatched = [];

        foreach ($fisheries as $fishery) {
            $companyId = $fishery['company_id'];

            if ($companyId !== null && isset($companyKeys[$companyId])) {
                $fisheryKeys[$fishery['id']] = $companyKeys[$companyId];

                if ($fishery['user_id'] !== $companyOwners[$companyId]) {
                    $mismatched[] = $fishery['id'];
                }

                continue;
            }

            $key = self::keyFor($fishery['user_id'], 'fishery', $fishery['id']);
            $organizations[$key] = $fishery['user_id'];
            $fisheryKeys[$fishery['id']] = $key;
        }

        return [
            'organizations' => $organizations,
            'companies' => $companyKeys,
            'fisheries' => $fisheryKeys,
            'mismatched_fisheries' => $mismatched,
        ];
    }

    private static function keyFor(?int $userId, string $orphanKind, int $recordId): string
    {
        return $userId !== null ? "user:{$userId}" : "{$orphanKind}:{$recordId}";
    }
}
