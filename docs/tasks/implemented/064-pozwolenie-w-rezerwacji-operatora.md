# 064 — Pozwolenie w rezerwacji operatora

## Opis problemu

Etap 4.1 dał konfigurację (058: wymóg na stanowisku i limity, 059: usługi wymagające pozwolenia, 060: opłata
rezerwacyjna i cena posiadacza), a zadania 062–063 — posiadaczy. Zapis rezerwacji nadal nie wie, czy rezerwujący
ma pozwolenie. To zadanie łączy jedno z drugim w jedynej ścieżce zapisu rezerwacji (`dostepnosc.md` §6) i domyka  
proces od strony paneli.


## Wymagania

- **Status posiadacza** ustala jedno miejsce (nowa usługa, R6): pozwolenia wędkarza w stanie **`Active`**
  (oczekujące — `Pending` — nie uprawniają, R4), których **zamrożony zakres obejmuje łowisko**. Wędkarz to osoba
  (`organization_angler_id`, ADR-034), więc liczą się pozwolenia kupione w każdym łowisku organizacji
  (`FisheryAngler::permitsCoveringFishery()`).
- **Sezon a pobyt (R1):**
  - **stanowisko z wymogiem** przyjmuje wyłącznie pozwolenie, którego sezon obejmuje **cały pobyt** —
    inaczej odmowa z wyjaśnieniem;
  - **stanowisko bez wymogu** — wystarczy, że sezon obejmuje **co najmniej jedną dobę** pobytu: cały pobyt
    wyceniany ceną posiadacza (na korzyść wędkarza).
- **Wymóg stanowiska (058):** stanowisko z wymogiem przyjmuje wyłącznie posiadacza jednego z wymaganych rodzajów
  (pozwolenie wypadłe z zakresu pomijane).
- **Dobór pozwolenia i limity (058):** spośród pasujących pozwoleń — pierwsze z wolnym limitem, przy równych —
  z wcześniejszym końcem ważności; rezerwacja **zapisuje użyte pozwolenie**. Limit aktywnych rezerwacji naraz
  i dób w miesiącu liczony po zapisanych rezerwacjach tego pozwolenia, łącznie dla zakresu łowisk.
- **Usługi wymagające pozwolenia (059):** usługa z wymogiem dostępna wyłącznie posiadaczowi jednego ze wskazanych
  rodzajów — nowy powód niedostępności usługi.
- **Cena posiadacza (060):** wycena dostaje status posiadacza jako parametr; rozbicie z pozycją zniżki i nazwą użytego
  pozwolenia.
- **Wyjątki operatora (R2):** odmowę z wymogu pozwolenia stanowiska, z limitu pozwolenia i z wymogu pozwolenia
  usługi operator przekracza wyjątkiem z powodem — jak reguły sprzedaży (ADR-026 pkt 8), wpis
  w `reservation_terms.exceptions`, ten sam mechanizm przenoszenia wyjątków co po 061.
- **Zamrożone warunki:** użyte pozwolenie (id, nazwa, numer) i status posiadacza w warunkach; nowa wersja schematu.
- **Mieszana obsada:** obowiązuje założenie — posiadacz rezerwuje „jako członek stowarzyszenia”: jedna opłata
  rezerwacyjna, opłata stanowiskowa według ceny posiadacza dla całej obsady.
- **Panel:** formularz rezerwacji pokazuje pozwolenie, z którego skorzysta wędkarz, i pozostały limit; kalendarz
  operacyjny oznacza rezerwację posiadacza; lista rezerwacji — filtr „posiadacz pozwolenia”.
- **Anulacja / zwrot pozwolenia przed ważnością (R3)** przy rezerwacjach zapisanych na nim: rezerwacje
  **zostają** z zamrożonymi warunkami (G8); okno anulacji/zwrotu pokazuje ich listę (operator może je anulować
  ręcznie), a rezygnacja wędkarza linkiem trafia na listę „Do kontaktu” z tą samą informacją.
- Reguły dotyczą wyłącznie nowych rezerwacji i zmian warunków istniejących (decyzja z 058).

## Kryteria akceptacji

- [ ] Rezerwacja posiadacza na stanowisku z wymogiem przechodzi; osoby bez pozwolenia — odmowa z wyjaśnieniem.
- [ ] Dobór pozwolenia i limity zgodne z regułą; użyte pozwolenie zapisane w rezerwacji i w warunkach.
- [ ] Limit pozwolenia na kilka łowisk liczy rezerwacje z obu łowisk.
- [ ] Pobyt częściowo poza sezonem: odmowa na stanowisku z wymogiem, cena posiadacza na całym pobycie na
  stanowisku bez wymogu (R1); pozwolenie `Pending` nie daje statusu (R4).
- [ ] Wyjątek operatora z powodem przekracza wymóg stanowiska, limit i wymóg usługi; zapisany w warunkach (R2).
- [ ] Anulacja/zwrot pozwolenia z rezerwacjami: ostrzeżenie z listą, rezerwacje bez zmian (R3).
- [ ] Dwie równoległe rezerwacje nie przekraczają limitu pozwolenia (blokada wiersza, R6).
- [ ] Usługa z wymogiem pozwolenia niedostępna dla osoby bez właściwego pozwolenia.
- [ ] Cena posiadacza w wycenie i rozbiciu; łowisko bez pozwoleń wycenia jak dziś (regresja).
- [ ] Istniejące rezerwacje bez zmian.
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** zmiana jedynej ścieżki zapisu rezerwacji, wyceny i zamrożonych warunków — leży na każdej
  ścieżce sprzedaży; migracja (użyte pozwolenie na rezerwacji).

## Zakres wyłączeń

- Rezerwacja i zakup przez wędkarza w portalu — etap 7.
- Wyróżnianie wymogu w publicznej dostępności portalu.
- Sankcje (cofnięcie pozwolenia) — czeka na odpowiedź łowiska.
- Pozwolenia dobowe bez stanowiska.

## Zmiany dokumentacji

- [ ] `docs/conventions/dostepnosc.md` §6, `cennik.md`, `rezerwacje.md` (~39,4 KB — przed dopisaniem
  skonsolidować albo przenieść wątek pozwoleń do `pozwolenia-wedkarzy.md`), `pozwolenia-wedkarzy.md`
  (anulacja z rezerwacjami, R3)
- [ ] ADR-032 i ADR-033 — sekcja „Aktualizacja” (status posiadacza przy zapisie, R1/R4)
- [ ] `app/Enums/PermitHolding.php` — docblock „zapis rezerwacji — etap 4.2” przestaje być prawdą
- [ ] `docs/processes/02-tworzenie-rezerwacji.md`, `06-wycena-pobytu.md`
- [ ] `docs/project/POZWOLENIA-DLUGOOKRESOWE.md` — odpowiedzi
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- **Po zadaniu 061** (refaktoryzacja `ReservationBooking::write()`) — nowe kroki dochodzą do zrefaktoryzowanej
  metody; bramka złożoności (ratchet) nie przyjmie nowych gałęzi w starym kształcie.
- Po zadaniach 058, 059, 060, 062; dla pozwoleń na kilka łowisk — po 063.
- Pliki konwencji: `dostepnosc.md`, `cennik.md`, `rezerwacje.md`, `autoryzacja.md`, `dziennik-zmian.md`,
  `pozwolenia-wedkarzy.md`.
- Warstwa oferty nie liczy niczego własnego (`cennik.md` §5) — status posiadacza wchodzi jako parametr.

- ⚠️ `ReservationBooking` (po 061) ma złożoność klasy **99** przy progu 80 — każda nowa gałąź w tej klasie
  czerwieni CI. Logikę pozwolenia trzyma osobna klasa decyzyjna (R6); w `write()` dochodzi wyłącznie wywołanie
  kroku, wzorem 061 (R1 tamtego zadania: wynik, nie wyjątek).

## Rozstrzygnięcia

- **Dobór pozwolenia: pierwsze z wolnym limitem, przy równych wcześniejszy koniec ważności; rezerwacja zapisuje
  użyte pozwolenie** (decyzja autora, 06.12.2026).
- **Reguły dotyczą tylko nowych rezerwacji** (decyzja autora, 06.12.2026). Zmiana warunków istniejącej
  rezerwacji (termin, stanowisko, obsada) przechodzi przez te same reguły; limit liczy wtedy rezerwacje
  pozwolenia **bez niej samej**.
- **R1. Sezon a pobyt** (decyzja autora, 07.12.2026): stanowisko z wymogiem — pozwolenie musi obejmować cały
  pobyt; stanowisko bez wymogu — wystarczy jedna doba w sezonie, a cena posiadacza obejmuje cały pobyt
  („na korzyść wędkarza”). Znacznik posiadacza zostaje jeden na rezerwację (`cennik.md`, 060).
- **R2. Wyjątek operatora z powodem** od wymogu pozwolenia stanowiska, limitu pozwolenia i wymogu pozwolenia
  usługi (decyzja autora, 07.12.2026) — spójnie z regułami sprzedaży (ADR-026 pkt 8). Kanał wędkarza
  (etap 7) nigdy ich nie omija.
- **R3. Anulacja/zwrot pozwolenia z rezerwacjami na nim** (decyzja autora, 07.12.2026): rezerwacje zostają
  z zamrożonymi warunkami, operator dostaje ostrzeżenie z listą; rezygnacja linkiem — informacja na liście
  „Do kontaktu”. Bez rozszerzania kolizji ADR-027 na pozwolenia (to nie zmiana konfiguracji) i bez blokady,
  która zablokowałaby też rezygnację wędkarza.
- **R4. Status posiadacza dają wyłącznie pozwolenia `Active`** (decyzja autora, 07.12.2026); `Pending`
  (czeka na potwierdzenie wędkarza) nie uprawnia, choć zajmuje limit sprzedaży (062).
- **R5. Brak ręcznego wyboru pozwolenia przez operatora** — wyłącznie reguła doboru (decyzja autora
  z 06.12.2026, „dobór jest prostą regułą”); formularz pokazuje wynik reguły i pozostały limit.
- **R6. Miejsce sprawdzania — bez ADR-a.** Status posiadacza i dobór pozwolenia ustala jedna nowa usługa
  w `app/Services/Permits/` (zależna od wędkarza i bazy, więc **nie** w `StayOffer`/`StaySellability`, które
  zostają czyste — `cennik.md` §5); jej wynik (`PermitHolding` + użyte pozwolenie) wchodzi do oferty i wyceny
  jako parametr, tak jak dziś przełącznik kalendarza podglądowego. Limity sprawdza krok zapisu pod transakcją,
  z blokadą wiersza użytego pozwolenia (`lockForUpdate`), żeby dwie równoległe rezerwacje nie przekroczyły
  limitu. Odwrócenie nie wymaga migracji danych, a kształt wynika z istniejących niezmienników
  (`dostepnosc.md` §6, `cennik.md` §5) — kryterium kosztu odwrócenia niespełnione, więc rozstrzygnięcie, nie ADR.

## Powiązane ADR-y

- [ADR-026 — Zamrożenie warunków rezerwacji](../../adr/ADR-026-zamrozenie-warunkow-rezerwacji.md)
- [ADR-027 — Kolizje konfiguracji z rezerwacjami](../../adr/ADR-027-kolizje-konfiguracji-z-rezerwacjami.md)
- [ADR-031 — Rodzaj pozwolenia z zakresem łowisk](../../adr/ADR-031-zakres-lowisk-pozwolenia-dlugookresowego.md)
- [ADR-032 — Opłata rezerwacyjna i cena posiadacza](../../adr/ADR-032-oplata-rezerwacyjna-i-cena-posiadacza.md)
- [ADR-033 — Posiadacz pozwolenia wędkarza](../../adr/ADR-033-posiadacz-pozwolenia-wedkarza.md)
- [ADR-034 — Tożsamość wędkarza w organizacji](../../adr/ADR-034-tozsamosc-wedkarza-w-organizacji.md)
