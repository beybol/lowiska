<?php

namespace App\Filament\Concerns;

use App\Services\FisheryAccess;
use Livewire\Attributes\Locked;

/**
 * Strona `Create*` zasobu podrzędnego wobec łowiska: łowisko z `?fishery`, zweryfikowane w `mount()`
 * i zapamiętane na komponencie.
 *
 * ⚠️ „Utwórz i utwórz kolejne" NIE przeładowuje strony — Filament wypełnia formularz od nowa w żądaniu
 * Livewire, które `?fishery` nie niesie. Wszystko, co czytało `request()->get('fishery')` (pole łowiska,
 * okruszki, przekierowanie), dostawało wtedy pustkę: drugi zapis kończył się 404, a okruszki gubiły łowisko.
 * To samo dotyczy okruszków przy każdym polu `live()` — renderują się w żądaniu Livewire bez `?fishery`.
 * Dlatego po `mount()` łowisko czyta się WYŁĄCZNIE z `$contextFisheryId`.
 *
 * Właściwość jest `#[Locked]` (klient jej nie zmieni), a zapis i tak przechodzi przez
 * `FisheryAccess::forceVerifiedFishery()` — pole `fishery_id` w formularzu to dane od klienta.
 */
trait CreatesInFisheryContext
{
    #[Locked]
    public ?int $contextFisheryId = null;

    protected function rememberFisheryContext(): void
    {
        $this->contextFisheryId = FisheryAccess::assertFisheryAccessOrAbort();
    }

    protected function fillForm(): void
    {
        parent::fillForm();

        // Pola z `SharedFormComponents::getFisheryFields()` liczą się z `?fishery` — przy ponownym wypełnieniu
        // („Utwórz i utwórz kolejne") podstawiamy łowisko zapamiętane w `mount()`.
        $this->data['fishery_id'] = $this->contextFisheryId;

        // Pole z nazwą łowiska mają tylko formularze z `getFisheryFields()` (nie rezerwacja ani pozwolenie).
        if (array_key_exists('fishery_name', $this->data ?? [])) {
            $this->data['fishery_name'] = $this->contextFisheryId === null
                ? null
                : FisheryAccess::findFishery($this->contextFisheryId)?->name;
        }
    }
}
