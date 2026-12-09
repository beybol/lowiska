<?php

namespace App\Services;

use App\Enums\PermitHolding;
use App\Enums\SaleUnavailabilityReason;
use App\Models\Position;
use App\Models\PriceRule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use LogicException;

/**
 * Warstwa oferty pobytu — **jedyne wejście** dla kalendarza podglądowego (019), przyszłego
 * koszyka i portalu (ADR-015).
 *
 * Odpowiada na jedno pytanie: **czy ten pobyt jest sprzedawalny i wyceniony.**
 *
 * ⚠️ Od chwili, w której dziura w cenniku jest odmową, na pytanie „czy wolno to sprzedać"
 * odpowiadają **dwaj niezależni dostawcy**: reguły pobytu (`StaySellability`, ADR-013) i cennik
 * (`StayPricing`, ADR-014). Żaden z nich nie zna drugiego i **nie ma znać**. Gdyby składał ich
 * każdy pytający z osobna, powstałyby trzy implementacje składania — dokładnie to, czego
 * zabraniają ADR-012 i ADR-013, a rozjazd między nimi nie zapaliłby się nigdzie, bo każda
 * osobno „działa".
 *
 * ⚠️ **Kolejność jest ta sama co wszędzie: najpierw sprzedawalność, potem cena.** Pobyt
 * niesprzedawalny **nie jest wyceniany**, więc odmowa niesie przyczynę trwalszą („stanowisko
 * wycofane" przed „brak ceny"). U każdego wołającego z osobna byłaby to konwencja, którą trzeba
 * pamiętać — i którą pierwszy nowy ekran by złamał, bo odwrotna kolejność też „działa", tylko
 * zwraca gorszy komunikat.
 *
 * ⚠️ **Panel konfiguracyjny nadal woła to, co odpowiada na jego pytanie** — sam cennik albo samą
 * sprzedawalność. Ta klasa jest wejściem dla pytających o sprzedaż, nie obowiązkową bramą
 * do wszystkiego.
 *
 * ⚠️ **GRANICA NA PRZYSZŁOŚĆ: ta warstwa nie liczy niczego własnego.** Pierwsza reguła sprzedażowa
 * zapisana tutaj, a nie w `StaySellability` albo w cenniku, czyni z niej czwarte źródło prawdy —
 * i wtedy ADR-015 trzeba odwrócić, a nie rozszerzyć.
 */
final class StayOffer
{
    /**
     * Ile długości pobytu wolno sprawdzić, zanim uznamy dobę za niesprzedawalną.
     *
     * ⚠️ Bezpiecznik, nie reguła biznesowa. Realnie pętla kręci się tyle razy, ile wynosi
     * `min_nights` (formularz ogranicza je do 365), bo odmowa ze spoiwa nie iteruje — skacze
     * od razu na długość pakietu.
     */
    private const MAX_LENGTH_PROBES = 400;

    /**
     * ⚠️ Zależności budują się RAZ na instancję, bo warstwa konstruuje się **per stanowisko**,
     * tak jak `PositionAvailability` i `StaySellability`. Gdyby powstawały przy każdym wywołaniu,
     * memoizacja dopuszczona przez `dostepnosc.md` §2 (blokady i cennik wczytane raz na instancję)
     * przestałaby działać — a wtedy pomiar kosztu w 019 wyszedłby zły **z powodu kształtu
     * konstruktora, nie realnej ceny algorytmu**, i skłoniłby do bufora, którego może w ogóle
     * nie trzeba.
     */
    private ?StaySellability $sellability = null;

    private ?StayPricing $pricing = null;

    private ?StayServicePricing $servicePricing = null;

    /**
     * @param  array<int, PriceRule>|null  $rules  cennik łowiska wczytany przez wołającego —
     *                                             kalendarz (019) podaje go raz dla wszystkich
     *                                             stanowisk; `null` = wycena wczyta go sama
     * @param  PermitHolding  $holding  czy pytający ma pozwolenie: `Holder` — cena posiadacza i wymóg spełniony,
     *                                  `None` — wymóg stanowiska odmawia, `Unverified` — cena bez zniżki, wymóg
     *                                  niesprawdzany (zapis rezerwacji rozstrzyga go sam, zadanie 064)
     * @param  array<int, int>  $heldPermitIds  rodzaje pozwoleń pytającego ważnych w całym pobycie — dla wymogu
     *                                          pozwolenia usług (059); ustala je `PermitEntitlements` (zadanie 064)
     * @param  array<int, int>  $unpaidPermitIds  rodzaje aktywnych, nieopłaconych pozwoleń pytającego — tylko powód
     *                                            odmowy usługi „nieopłacone" (zadanie 087, R82)
     */
    public function __construct(
        private readonly Position $position,
        private readonly ?array $rules = null,
        // `false` wyłącznie dla publicznego widoku bez zajętości (zadanie 046, `PositionAvailability`).
        private readonly bool $includeOccupancy = true,
        // Kto pyta — w sensie pozwolenia (zadanie 060). `Unverified` = dzisiejsze kanały bez posiadacza.
        private readonly PermitHolding $holding = PermitHolding::Unverified,
        private readonly array $heldPermitIds = [],
        private readonly array $unpaidPermitIds = [],
    ) {}

    /**
     * @param  int  $anglers  liczba łowiących
     * @param  int  $companions  liczba osób towarzyszących
     */
    public function offer(
        CarbonInterface|string $startsOn,
        int $nights,
        int $anglers = 1,
        int $companions = 0,
    ): StayOfferVerdict {
        // 0. Wymóg pozwolenia stanowiska (058) — własność stanowiska, niezależna od dat, więc najtrwalsza.
        // Rozstrzyga `PermitRequirement`; ta warstwa tylko pyta (zadanie 060, R8).
        if (PermitRequirement::refuses($this->position, $this->holding)) {
            return StayOfferVerdict::permitHoldersOnly();
        }

        // 1. Sprzedawalność — przyczyna trwalsza idzie pierwsza.
        $sellability = $this->sellability()->verdict($startsOn, $nights);

        if (! $sellability->sellable) {
            return StayOfferVerdict::notSellable($sellability);
        }

        // 2. Cena. Dopiero tutaj, i wyłącznie dla pobytu, który wolno sprzedać.
        $breakdown = $this->pricing()->breakdown($startsOn, $nights, $anglers, $companions);

        if (! $breakdown->isPriced()) {
            // ⚠️ Powód „brak ceny" nazywa TA warstwa, nie wycena — dzięki temu wycena zostaje
            // wolna od słownika odmów sprzedaży. Powód TŁUMACZY SIĘ z `PricingFailure` i nie
            // jest stały: brak pasującej stawki daje `NoPriceDefined`, brak kwoty za osobę
            // towarzyszącą — `NoCompanionPrice`. To rozróżnienie jest sednem 018, bo pierwsze
            // każe operatorowi dopisać regułę, a drugie poprawić pole w regule, która już jest.
            // ⚠️ Remis nierozstrzygalny PRZESTAŁ ISTNIEĆ razem z priorytetami (ADR-014,
            // sekcja „Aktualizacja") — nie wracaj z nim do tego opisu.
            return StayOfferVerdict::notPriced($breakdown);
        }

        return StayOfferVerdict::offered($breakdown);
    }

    /**
     * Najkrótszy KUPOWALNY pobyt rozpoczynający się tą dobą — druga odpowiedź tej warstwy,
     * potrzebna kalendarzowi (019) do widoku „ceny od".
     *
     * ⚠️ **Metoda SZUKA, ale nie ROZSTRZYGA.** Nie czyta `min_nights`, `max_nights` ani
     * `presale_min_nights` i nie wie nic o spoiwie — pyta o każdą długość `StaySellability`
     * i czyta z odmowy, co robić dalej. Dzięki temu zwolnienie świąteczne z minimum (reguła 7),
     * minimum przedsprzedaży i przycinanie pakietu działają tu **same z siebie**, bo obsługuje
     * je warstwa niżej. Gdyby te progi odczytać tutaj, warstwa oferty stałaby się czwartym
     * źródłem prawdy — czyli dokładnie tym, czego zakazuje ADR-015.
     *
     * ⚠️ **Odmowa ze spoiwa niesie zakres pakietu, więc nie trzeba zgadywać po jednej dobie.**
     * Gdy pakiet zaczyna się PRZED pytaną dobą — pobytu nie da się tu zacząć. Gdy zaczyna się
     * w niej, skaczemy od razu do długości pokrywającej cały pakiet, zamiast dochodzić do niej
     * po jednej dobie.
     */
    public function shortestOffer(
        CarbonInterface|string $startsOn,
        int $anglers = 1,
        int $companions = 0,
    ): ShortestStayVerdict {
        $nights = 1;

        for ($attempt = 0; $attempt < self::MAX_LENGTH_PROBES; $attempt++) {
            $verdict = $this->offer($startsOn, $nights, $anglers, $companions);

            if ($verdict->available) {
                // ⚠️ Niezmiennik spoza sygnatury, więc sprawdzany w runtime: oferta dostępna
                // zawsze niesie rozbicie. Jawny wyjątek, nie `assert()` — asercje są wyłączone
                // w obrazie produkcyjnym (zadanie 023).
                return ShortestStayVerdict::found(
                    $nights,
                    $verdict->breakdown ?? throw new LogicException('An available offer always carries a price breakdown.'),
                );
            }

            $sellability = $verdict->sellability;

            // Odmowa ze spoiwa: albo „zacznij wcześniej", albo skok na długość pakietu.
            if ($sellability?->bundleFirstDay !== null && $sellability->bundleLastDay !== null) {
                $first = CarbonImmutable::parse($startsOn, $sellability->bundleFirstDay->timezone)->startOfDay();

                if ($sellability->bundleFirstDay->lt($first)) {
                    return ShortestStayVerdict::startsEarlier(
                        $verdict->reason ?? throw new LogicException('A refused offer always carries a reason.'),
                        $sellability->bundleFirstDay,
                    );
                }

                $nights = max($nights + 1, (int) $first->diffInDays($sellability->bundleLastDay) + 1);

                continue;
            }

            // Wyłącznie „za krótki" i „poniżej minimum przedsprzedaży" da się naprawić
            // wydłużeniem. Każdy inny powód — za długi, doba niesprzedawalna, poza horyzontem,
            // brak ceny — przy dłuższym pobycie może się tylko pogorszyć.
            if ($verdict->reason !== SaleUnavailabilityReason::StayTooShort
                && $verdict->reason !== SaleUnavailabilityReason::BelowPresaleMinimum) {
                return ShortestStayVerdict::none($verdict->reason);
            }

            $nights++;
        }

        return ShortestStayVerdict::none(SaleUnavailabilityReason::StayTooLong);
    }

    /**
     * Czy doba może NALEŻEĆ do pobytu — pytanie kalendarza portalu przy przeciąganiu zaznaczenia (zadanie 080, R282).
     *
     * Składa tych samych dwóch dostawców co `offer()` i w tej samej kolejności, ale każdego pyta o SAMĄ dobę:
     * `StaySellability::nightVerdict()` (dostępność i horyzont sprzedaży), potem cennik o cenę tej jednej doby.
     * Reguły o pobycie — minimum, pakiet, przedsprzedaż, wymóg pozwolenia — nie mają tu głosu: doba z taką odmową
     * może należeć do innego pobytu (dłuższego, zaczętego wcześniej albo kupowanego z pozwoleniem).
     *
     * ⚠️ Nie pytaj o to `offer()` z jedną dobą: odmowa pobytu zapada tam WCZEŚNIEJ niż horyzont i cena, więc
     * zasłoniłaby odmowę samej doby. ⚠️ To wygoda zaznaczania, nie werdykt: o tym, czy zakres wolno kupić,
     * rozstrzyga `offer()` pytane o cały pobyt.
     */
    public function nightCanJoinStay(CarbonInterface|string $night, int $anglers = 1, int $companions = 0): bool
    {
        return $this->sellability()->nightVerdict($night)->sellable
            && $this->pricing()->breakdown($night, 1, $anglers, $companions)->isPriced();
    }

    /**
     * Usługi dodatkowe pobytu z wyceną, limitem i liczbą egzemplarzy, które zostały (zadanie 039,
     * aktualizacja ADR-015 z 08.10.2026).
     *
     * ⚠️ Liczy je osobna usługa (`StayServicePricing`) — ta warstwa tylko ją składa, tak jak
     * sprzedawalność i cennik pobytu. Wycena usług nie pyta o sprzedawalność pobytu: wołający, który
     * chce oferty, pyta najpierw `offer()`.
     *
     * @param  array<int, int>  $quantities  id usługi → liczba egzemplarzy
     */
    public function services(
        CarbonInterface|string $startsOn,
        int $nights,
        array $quantities = [],
        ?int $excludingReservationId = null,
    ): StayServicesQuote {
        return $this->servicePricing()->quote($startsOn, $nights, $quantities, $excludingReservationId);
    }

    private function servicePricing(): StayServicePricing
    {
        return $this->servicePricing ??= new StayServicePricing($this->position, $this->heldPermitIds, $this->includeOccupancy, $this->unpaidPermitIds);
    }

    private function sellability(): StaySellability
    {
        return $this->sellability ??= new StaySellability($this->position, $this->includeOccupancy);
    }

    private function pricing(): StayPricing
    {
        return $this->pricing ??= new StayPricing($this->position, $this->rules, $this->holding->isHolder());
    }
}
