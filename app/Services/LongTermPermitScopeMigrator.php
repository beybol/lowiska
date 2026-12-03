<?php

namespace App\Services;

/**
 * Plan przeniesienia pozwoleń długookresowych z `fishery_id` na organizację i zakres łowisk
 * (zadanie 057, ADR-031 opcja C).
 *
 * Czysta funkcja wołana z migracji `2026_12_03_110000_long_term_permit_scope` — osobno, bo logiki
 * w ciele migracji nie da się przetestować na zasianych danych (`dziennik-zmian.md` §2; test:
 * `tests/Unit/LongTermPermitScopeMigratorTest.php`).
 *
 * Reguły:
 * - łowisko pozwolenia = obecne `fishery_id`, a gdy go nie ma (`set null` po twardym usunięciu łowiska)
 *   — ostatnia niepusta wartość `fishery_id` z dziennika zmian pozwolenia;
 * - organizacja pozwolenia = organizacja tego łowiska; zakres = jeden wiersz z tym łowiskiem;
 * - łowisko, którego już nie ma, nie wchodzi do zakresu (pozwolenie bez zakresu jest ukryte — R3);
 * - pozwolenie, którego organizacji nie da się ustalić, dostaje własną organizację BEZ członków
 *   (`organization_id` jest NOT NULL; wzorzec zadania 056) i trafia do raportu;
 * - nazwa = opis bez znaczników HTML, przycięty do 255 znaków; pusty opis → `#{id}`.
 */
final class LongTermPermitScopeMigrator
{
    public const NAME_LENGTH = 255;

    /**
     * @param  list<array{id: int, fishery_id: int|null, description: string|null}>  $permits
     * @param  array<int, int>  $fisheryOrganizations  id łowiska (także usuniętego miękko) → id organizacji
     * @param  array<int, list<int|null>>  $loggedFisheries  id pozwolenia → wartości `fishery_id` z dziennika,
     *                                                       chronologicznie
     * @return array{
     *     permits: array<int, array{organization_id: int|null, fishery_id: int|null, name: string}>,
     *     unresolved: list<int>,
     * }
     *   `organization_id` null = pozwolenie dostaje organizację bez członków;
     *   `fishery_id` null = pozwolenie bez zakresu.
     */
    public static function plan(array $permits, array $fisheryOrganizations, array $loggedFisheries): array
    {
        $planned = [];
        $unresolved = [];

        foreach ($permits as $permit) {
            $fisheryId = $permit['fishery_id'] ?? self::lastLogged($loggedFisheries[$permit['id']] ?? []);
            $organizationId = $fisheryId === null ? null : ($fisheryOrganizations[$fisheryId] ?? null);

            if ($organizationId === null) {
                $unresolved[] = $permit['id'];
                $fisheryId = null;
            }

            $planned[$permit['id']] = [
                'organization_id' => $organizationId,
                'fishery_id' => $fisheryId,
                'name' => self::name($permit['id'], $permit['description']),
            ];
        }

        return ['permits' => $planned, 'unresolved' => $unresolved];
    }

    /**
     * @param  list<int|null>  $values
     */
    private static function lastLogged(array $values): ?int
    {
        foreach (array_reverse($values) as $value) {
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    private static function name(int $id, ?string $description): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) $description)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $text === '' ? '#'.$id : mb_substr($text, 0, self::NAME_LENGTH);
    }
}
