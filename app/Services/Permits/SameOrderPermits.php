<?php

namespace App\Services\Permits;

use App\Models\PermitPurchase;

/**
 * Pozwolenia JUŻ przyjęte do tego samego zamówienia (zadanie 077, R132, R133) — migawki zwrócone przez
 * `PermitSale::reserve()` dla wcześniejszych pozycji. Dzięki nim reguły „jedno pozwolenie na osobę" i „opiekun dziecka"
 * widzą także to, czego jeszcze nie ma w `permit_purchases`: pozwolenie powstaje dopiero przy realizacji (ADR-036).
 *
 * ⚠️ Kolejność przyjmowania pozycji ustala `OrderPlacement`: pozwolenia własne PRZED pozwoleniami dzieci — ta sama,
 * w której realizacja je zapisze (`OrderFulfilment::inFulfilmentOrder()`), więc opiekun kupowany w tym samym
 * zamówieniu istnieje, gdy powstaje pozwolenie dziecka.
 */
final readonly class SameOrderPermits
{
    /**
     * @param  list<array<string, mixed>>  $snapshots
     */
    public function __construct(private array $snapshots = []) {}

    /**
     * @param  array<string, mixed>  $snapshot  migawka z `PermitSale::reserve()`
     */
    public function with(array $snapshot): self
    {
        return new self([...$this->snapshots, $snapshot]);
    }

    /**
     * Czy zamówienie niesie już pozwolenie tego rodzaju dla tej samej osoby: własne (`$child` puste) albo dla dziecka
     * o tym samym znormalizowanym imieniu i nazwisku. Ten sam rodzaj ma ten sam sezon, więc sezony zawsze się nakładają.
     */
    public function holds(int $permitId, ?string $child): bool
    {
        foreach ($this->snapshots as $snapshot) {
            if ((int) $snapshot['permit_id'] === $permitId
                && PermitPurchase::normalizeChildName($snapshot['child_name'] ?? null) === $child) {
                return true;
            }
        }

        return false;
    }

    /**
     * Czy zamówienie niesie WŁASNE pozwolenie kupującego (nie dla dziecka) z sezonem nakładającym się na podany.
     * Zakres sprawdza `PermitSale::reserve()` — każda pozycja zamówienia obejmuje łowisko sprzedaży.
     */
    public function hasGuardianPermit(string $from, string $to): bool
    {
        foreach ($this->snapshots as $snapshot) {
            if (! ($snapshot['is_for_child'] ?? false) && $snapshot['valid_from'] <= $to && $snapshot['valid_to'] >= $from) {
                return true;
            }
        }

        return false;
    }
}
