<?php

namespace App\Livewire\Portal;

use App\Enums\ReservationKind;
use App\Models\Fishery;
use App\Services\AmountFormatter;
use App\Services\DayOffer;
use App\Services\DayPassDays;
use App\Services\Orders\DayPurchaseState;
use App\Services\Orders\OnlineSale;
use App\Services\PortalFisheries;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Okno „Kup wejściówkę" nad kalendarzem portalu — OSOBNY mały komponent Livewire obok `FisheryCalendar` (zadanie 086,
 * 086-R2): mały kalendarz dni z okresów sprzedaży (`DayPassDays`, R4), dwa pola osób (R13), cena na żywo i przejście do
 * konfiguratora wejściówki. Wybór nie trafia do adresu kalendarza (086-R8) — niesie go adres strony zakupu.
 *
 * Bez skryptu przycisk jest zwykłym linkiem do strony zakupu wejściówki z pierwszym dniem w sprzedaży.
 *
 * ⚠️ Każda właściwość publiczna to dane od klienta: dzień spoza listy `DayPassDays` jest ignorowany, liczby osób
 * normalizuje `DayPurchaseState`, łowisko pobiera się przy każdym żądaniu z łowisk opublikowanych po zablokowanym id.
 */
class DayPassPicker extends Component
{
    #[Locked]
    public int $fisheryId;

    public bool $open = false;

    public ?string $date = '';

    public ?string $anglers = '1';

    public ?string $companions = '0';

    private ?Fishery $fishery = null;

    public function mount(int $fisheryId, int $anglers = 1): void
    {
        $this->fisheryId = $fisheryId;
        $this->anglers = (string) $anglers;
    }

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    /** Dzień z małego kalendarza — wyłącznie dzień w sprzedaży (R4). */
    public function pick(string $date): void
    {
        foreach (DayPassDays::for($this->fishery()) as $day) {
            if ($day['sellable'] && $day['date']->toDateString() === $date) {
                $this->date = $date;
            }
        }
    }

    public function render(): View
    {
        $fishery = $this->fishery();
        $days = DayPassDays::for($fishery);
        $sellable = array_values(array_filter($days, fn (array $day): bool => $day['sellable']));
        $chosen = collect($sellable)->first(fn (array $day): bool => $day['date']->toDateString() === $this->date)['date'] ?? ($sellable[0]['date'] ?? null);
        $state = DayPurchaseState::fromInput(ReservationKind::DayPass, [
            'date' => $chosen?->toDateString(),
            'anglers' => $this->anglers,
            'companions' => $this->companions,
        ]);
        $verdict = $chosen === null ? null : (new DayOffer($fishery))->offer(ReservationKind::DayPass, $chosen, $state->anglers, $state->companions);
        $total = $verdict?->totalInCents();

        $this->date = (string) $state->date;
        $this->anglers = (string) $state->anglers;
        $this->companions = (string) $state->companions;

        return view('livewire.portal.day-pass-picker', [
            'fishery' => $fishery,
            'days' => $days,
            'chosen' => $chosen,
            'price' => $total === null ? null : AmountFormatter::forVisitor($total, $fishery->currency?->name),
            'refusal' => $verdict === null || $total !== null ? null : $verdict->refusalReason()?->label(),
            'buyUrl' => $chosen === null ? null : OnlineSale::dayUrl($fishery, $state),
        ]);
    }

    private function fishery(): Fishery
    {
        if ($this->fishery === null) {
            $fishery = PortalFisheries::published()->with('currency')->whereKey($this->fisheryId)->first();

            abort_if($fishery === null || ! $fishery->day_pass_sale_enabled, 404);

            $this->fishery = $fishery;
        }

        return $this->fishery;
    }
}
