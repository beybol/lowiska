# 073 — Zakup online (demo): specyfikacja ścieżki i makiety

## Kontekst etapu 7 (wspólny dla zadań 073–078)

Wersja demonstracyjna sprzedaży online ([ROADMAPA.md](../../project/ROADMAPA.md), etap 7, zmiana kolejności z 07.12.2026):
**tylko staging**, **ścieżka szczęśliwa**, **atrapa płatności zawsze kończąca się sukcesem** (o kształcie prawdziwej
płatności), **bez zwrotów i anulacji**. Rezerwacja stanowiska i zakup pozwoleń w pełnym zakresie reguł etapu 4.
**Jedno zamówienie = jedno łowisko sprzedaży**; pozwolenie może obejmować kilka łowisk organizacji. Wędkarz bez
pozwolenia, który wybiera stanowisko z wymogiem, w tej samej transakcji wybiera pozwolenie spełniające wymóg.
Dane wymagane przez łowisko przy każdym zakupie online (rezerwacji i pozwoleniu) — z „Danych dodatkowych” konta (072). Etap 7 idzie po 066, 067, 068 i 072.

## Opis problemu

Portal pokazuje ofertę, cennik i dostępność (etapy 2–3), a wędkarz ma konto (etap 5), ale nie może niczego kupić.
Przed zadaniami technicznymi etapu 7 potrzebny jest obraz całej ścieżki zakupu — tak jak etap 0 zaczął się od
makiet (zasada z roadmapy: każdy etap zaczyna się od specyfikacji i makiet).

## Wymagania

- **Makieta ścieżki** `docs/project/mockups/makieta-073-zakup-online.html` (styl portalu, PL; desktop i telefon):
  1. **Wejście z kalendarza strony łowiska** — wybór stanowiska i pobytu (doby), obsada (łowiący, osoby towarzyszące),
     usługi dodatkowe (także usługi wymagające pozwolenia — 059), cena z rozbiciem (opłata rezerwacyjna, cena posiadacza — 060);
  2. **Stanowisko z wymogiem pozwolenia, wędkarz bez pozwolenia** — lista pozwoleń spełniających wymóg (058) z ceną
     i zakresem; wybór dodaje pozwolenie do zakupu, a rezerwacja przelicza się jak dla posiadacza;
  3. **Zakup samego pozwolenia** — wejście ze strony łowiska (gdzie portal pokazuje ofertę pozwoleń — pytanie 1);
     pozwolenie dla dziecka (dane dziecka, pozwolenie opiekuna);
  4. **Logowanie / rejestracja w trakcie** — gość trafia do logowania albo rejestracji i wraca do zakupu;
  5. **Dane wymagane** — brak danych dodatkowych wymaganych przez łowisko (072) — przy rezerwacji i przy pozwoleniu: uzupełnienie bez opuszczania zakupu;
  6. **Podsumowanie** — pozycje (rezerwacja, pozwolenie), rozbicie ceny, **obowiązki informacyjne** z tabeli „Co musi
     unieść koszyk” (zasady zwrotu w brzmieniu z chwili sprzedaży, brak prawa odstąpienia, łowisko stroną umowy, podział
     obowiązków łowisko–portal, wersje dokumentów), akceptacja dokumentów łowiska (i Fisherya przy pierwszym połączeniu
     z łowiskiem — ADR-024/028), czas blokady;
  7. **„Przejdź do płatności”** → ekran atrapy (wyraźnie oznaczony „tryb demonstracyjny”) → powrót;
  8. **Potwierdzenie zakupu** — co kupiono, link do „Moich rezerwacji” / „Moich pozwoleń”; stan „płatność w toku”;
  9. **Odmowy na ścieżce** — termin zajęty w międzyczasie, wygasła blokada, wyczerpany limit sprzedaży pozwolenia,
     limit rezerwacji posiadacza — komunikaty (bez obsługi zwrotów).
- **Makieta:** [`makieta-073-zakup-online.html`](../../project/mockups/makieta-073-zakup-online.html) — pytania 35–51
  (obejmują też otwarte pytania z 076 i 077).
- **Specyfikacja w treści zadania** (sekcja „Rozstrzygnięcia” po przeglądzie makiety): kolejność kroków, co blokuje
  zasoby i kiedy, co widzi operator łowiska w kalendarzu w czasie blokady.
- Rozstrzygnięcia tej makiety wiążą zadania 074–078.

## Kryteria akceptacji

- [ ] Makieta obejmuje kroki 1–9 i została zaakceptowana przez autora. — zaakceptowana 08.12.2026 z poprawkami (R100).
- [ ] Rozstrzygnięcia przeglądu makiety zapisane w zadaniu i odnotowane w zadaniach 074–078, których dotyczą.

## Zakres testów

- **Tier:** —
- **Uruchamiamy:** —
- **Uzasadnienie:** zadanie zmienia wyłącznie `docs/**` (makieta, specyfikacja).

## Zakres wyłączeń

- Zwroty, anulacja zamówienia, zmiana rezerwacji po zakupie.
- Prawdziwy operator płatności, ekran bramki.
- Wersja EN makiety (interfejs i tak jest dwujęzyczny z plików `lang/`).

## Zmiany dokumentacji

- [ ] `docs/project/ROADMAPA.md` — tabela „Co musi unieść koszyk”: odnośniki do ekranów makiety

## Ograniczenia techniczne

- Punkt wyjścia: makiety portalu v1 (`design/fisherya-design.html`, ekrany 3–7: konfigurator, finalizacja, potwierdzenie),
  lista zmian etapu 4 z zadania 027 (§7), makieta 066 (konto).

## Rozstrzygnięcia

Decyzje autora z 08.12.2026 po przeglądzie makiety (numeracja pytań z makiety; wiążą 074–078):

- **R35 — oferta pozwoleń:** nowa zakładka „Pozwolenia” na stronie łowiska obok „Cennika”; w „Cenniku” linijka z odsyłaczem.
- **R36 — logowanie:** konfigurator bez logowania; logowanie / rejestracja przy przejściu do podsumowania; zakup wymaga
  zweryfikowanego adresu. Stan konfiguratora w adresie (ADR-022) — powrót po logowaniu bez sesyjnego koszyka.
- **R37 — blokada:** zamówienie i blokada powstają przy wejściu na podsumowanie, na 15 min; rozpoczęta płatność przedłuża
  blokadę do wyniku płatności, najwyżej o kolejne 15 min; „Zmień wybór” zwalnia blokadę.
- **R38 — pozwolenie dobierane do rezerwacji:** bez domyślnego wyboru, lista po cenie; jedno pasujące — zaznaczone.
- **R39 — posiadacz z kilkoma pasującymi pozwoleniami:** system wybiera wg reguły 058 i pokazuje które.
- **R40 — posiadacz z wyczerpanym limitem:** odmowa z wyjaśnieniem, bez propozycji innego pozwolenia.
- **R41 — usługa wymagająca pozwolenia bez pozwolenia:** widoczna, zablokowana z dopiskiem; wybór pozwolenia ją odblokowuje.
- **R42 — pozwolenie dla dziecka i pozwolenie opiekuna w jednym zamówieniu:** dozwolone.
- **R43 — zawartość zamówienia:** najwyżej jedna rezerwacja + pozwolenia (własne, dzieci); dwa stanowiska = dwa zamówienia.
- **R44 — telefon:** wymagany do zakupu; brak w koncie — pole na podsumowaniu, zapis w koncie.
- **R45 — faktura na firmę:** poza demo.
- **R46 — limit sprzedaży w portalu:** „ostatnie sztuki”, gdy zostało ≤ 5; bez dokładnej liczby.
- **R47 — przedsprzedaż pozwolenia** na sezon, który się nie zaczął: dozwolona, jeśli rodzaj jest w sprzedaży.
- **R48 — numer zamówienia:** indywidualny, nie pozwala oszacować sprzedaży łowiska ani systemu — rok + 6 losowych znaków
  z wielkich liter i cyfr (np. `2027/K7Q2XM`), unikalny w systemie, alfabet bez znaków mylących (0/O, 1/I/L) —
  32 znaki (decyzja autora, 08.12.2026). Doprecyzowanie: alfabet ma 31 znaków — R103.
- **R49 — wejście z kalendarza:** przycisk „Rezerwuj” w podpowiedzi z rozbiciem; na telefonie — na karcie stanowiska.
- **R50 — zmiana cennika między zamówieniem a płatnością:** obowiązuje cena z zamówienia.
- **R51 — horyzont i przedsprzedaż rezerwacji online:** te same reguły co kalendarz portalu.
- Blokada w kalendarzu operatora — makieta 074; strona atrapy — 075; maile — 078.
- Z makiety 075: oznaczenie trybu demo **tylko w koszyku i na stronie atrapy** (bez paska w portalu); atrapa — tylko
  „Zapłać”, powiadomienie od razu (075 R60–R62, R66).

Rozstrzygnięcia z `/review-task` (08.12.2026):

- **R100 — makieta zaakceptowana z poprawkami** (decyzja autora): pozycji „płatność w toku” w „Moich rezerwacjach”
  (§7) w demo nie budujemy — przed opłaceniem nie ma rezerwacji (R57), a powiadomienie atrapy przychodzi od razu (R61);
  wraca w etapie 6. Stan „płatność w toku” tylko na ekranie potwierdzenia (R104).
- **R101 — zamówienie tworzy POST z CSRF** („Dalej — podsumowanie”), potem przekierowanie na GET podsumowania
  zamówienia. Gość trafia do logowania z powrotem na adres konfiguratora (stan w adresie, R36); po zalogowaniu wszystko
  liczy się od nowa i wędkarz klika „Dalej” ponownie. GET nie zmienia stanu (`strona-publiczna.md` §11).
- **R102 — odświeżenie podsumowania nie tworzy nowego zamówienia.** Po wygaśnięciu „Sprawdź termin ponownie” wraca do
  konfiguratora; kolejne „Dalej” tworzy nowe zamówienie z nowym numerem.
- **R103 — numer zamówienia:** wyświetlany jako `2027/K7Q2XM`, w adresie `2027-K7Q2XM`. Alfabet A–Z i 0–9 bez 0, O, 1,
  I, L ma **31 znaków** (poprawka rachunkowa R48). Rok wg strefy aplikacji. Unikalność wymuszona indeksem.
- **R104 — „płatność w toku”** tylko na ekranie potwierdzenia, odświeżanie bez JS (`meta refresh`).
- **R105 — bez przełącznika „sprzedaż online” w łowisku** (decyzja autora): zakup online dostępny, gdy środowisko ma
  włączone płatności, łowisko jest opublikowane, ma `public_availability_enabled` (R55) i firmę (odbiorca). Warunek
  w jednym miejscu (usługa). Przełącznik — z onboardingiem operatora w etapie 6.
- **R106 — rozbicie na doby** pokazuje konfigurator; podsumowanie — kwoty pozycji z rozwinięciem rozbicia.
- **R107 — godziny blokady** pokazywane w strefie łowiska.
- **R108 — nowe adresy ścieżki zakupu** rejestrowane przed trasami regionu i łowiska; sprawdzić `PortalSlugs::RESERVED`.
- **R109 — podział ekranów między zadania i kolejność 077 → 076** (decyzja autora):
  - **074** — zamówienie, blokada, realizacja (bez ekranów portalu poza tym, co wymaga test);
  - **075** — strona atrapy i minimalna strona stanu zamówienia (powrót); treść uzupełnia 078;
  - **077** — zakładka „Pozwolenia” strony łowiska, ścieżka zakupu samego pozwolenia, **wspólny ekran podsumowania**
    (dane wymagane, obowiązki informacyjne, dokumenty, telefon, licznik blokady, „Przejdź do płatności”, oznaczenie
    trybu demo), logowanie w trakcie, relacja przy pierwszym zakupie, usługa doboru pozwoleń do stanowiska;
  - **076** — przycisk „Rezerwuj”, konfigurator, pozycja rezerwacji w zamówieniu, dobór pozwolenia w konfiguratorze;
  - **078** — ekran potwierdzenia, maile, wyróżnienie sprzedaży online w panelu.
- **R110 — „Zrezygnuj” z konta dla rezerwacji i pozwolenia opłaconych online zablokowane w demo** (decyzja autora):
  bez przycisku, serwer odmawia, tekst odsyła do łowiska; mail nadal pokazuje zasady zwrotu jako informację.
- **R190 — tabela „Co musi unieść koszyk” w `ROADMAPA.md` wskazuje ekrany makiety 073** (kolumna „Ekran makiety 073”).
  Katalog `docs/project/` jest w `.gitignore`, więc ta zmiana nie trafia do commita (decyzja implementacyjna — do
  potwierdzenia).

## Powiązane ADR-y

- [ADR-022](../../adr/ADR-022-mechanizm-interakcji-portalu.md) — stan konfiguratora w adresie
- [ADR-036 — Zamówienie, czasowa blokada zasobów i realizacja po płatności](../../adr/ADR-036-zamowienie-blokada-i-realizacja.md)
- [ADR-037 — Kontrakt operatora płatności i stany płatności](../../adr/ADR-037-kontrakt-operatora-platnosci.md)
