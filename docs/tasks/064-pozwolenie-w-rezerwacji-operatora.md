# 064 — Pozwolenie w rezerwacji operatora

## Opis problemu

Etap 4.1 dał konfigurację (058: wymóg na stanowisku i limity, 059: usługi wymagające pozwolenia, 060: opłata
rezerwacyjna i cena posiadacza), a zadania 062–063 — posiadaczy. Zapis rezerwacji nadal nie wie, czy rezerwujący
ma pozwolenie. To zadanie łączy jedno z drugim w jedynej ścieżce zapisu rezerwacji (`dostepnosc.md` §6).

## Wymagania

- **Status posiadacza** ustala jedno miejsce: aktywne pozwolenia wędkarza, których **zamrożony zakres obejmuje
  łowisko** i których **sezon obejmuje cały pobyt**.
- **Ważność na cały pobyt:** pobyt wykraczający poza sezon pozwolenia nie korzysta z niego — przy stanowisku
  z wymogiem rezerwacja jest odrzucona z wyjaśnieniem; na stanowisku bez wymogu — wyceniana jak dla osoby bez
  pozwolenia (do potwierdzenia — pytanie 1).
- **Wymóg stanowiska (058):** stanowisko z wymogiem przyjmuje wyłącznie posiadacza jednego z wymaganych rodzajów
  (pozwolenie wypadłe z zakresu pomijane).
- **Dobór pozwolenia i limity (058):** spośród pasujących pozwoleń — pierwsze z wolnym limitem, przy równych —
  z wcześniejszym końcem ważności; rezerwacja **zapisuje użyte pozwolenie**. Limit aktywnych rezerwacji naraz
  i dób w miesiącu liczony po zapisanych rezerwacjach tego pozwolenia, łącznie dla zakresu łowisk.
- **Usługi wymagające pozwolenia (059):** usługa z wymogiem dostępna wyłącznie posiadaczowi jednego ze wskazanych
  rodzajów — nowy powód niedostępności usługi.
- **Cena posiadacza (060):** wycena dostaje status posiadacza jako parametr; rozbicie z pozycją zniżki i nazwą użytego
  pozwolenia.
- **Wyjątki operatora:** odmowa z wymogu stanowiska albo limitu — czy operator może ją przekroczyć wyjątkiem
  z powodem (ADR-026), jak reguły sprzedaży? (pytanie 2).
- **Zamrożone warunki:** użyte pozwolenie (id, nazwa, numer) i status posiadacza w warunkach; nowa wersja schematu.
- **Mieszana obsada:** obowiązuje założenie — posiadacz rezerwuje „jako członek stowarzyszenia”: jedna opłata
  rezerwacyjna, opłata stanowiskowa według ceny posiadacza dla całej obsady.
- **Panel:** formularz rezerwacji pokazuje pozwolenie, z którego skorzysta wędkarz, i pozostały limit; kalendarz
  operacyjny oznacza rezerwację posiadacza; lista rezerwacji — filtr „posiadacz pozwolenia”.
- **Anulacja pozwolenia przed ważnością** przy istniejących rezerwacjach na nim — kolizja (ADR-027) albo blokada
  anulacji (pytanie 3).
- Reguły dotyczą wyłącznie nowych rezerwacji i zmian warunków istniejących (decyzja z 058).

## Kryteria akceptacji

- [ ] Rezerwacja posiadacza na stanowisku z wymogiem przechodzi; osoby bez pozwolenia — odmowa z wyjaśnieniem.
- [ ] Dobór pozwolenia i limity zgodne z regułą; użyte pozwolenie zapisane w rezerwacji i w warunkach.
- [ ] Limit pozwolenia na kilka łowisk liczy rezerwacje z obu łowisk.
- [ ] Pobyt poza sezonem pozwolenia obsłużony zgodnie z rozstrzygnięciem pytania 1.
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

- [ ] `docs/conventions/dostepnosc.md` §6, `cennik.md`, `rezerwacje.md`
- [ ] `docs/processes/02-tworzenie-rezerwacji.md`, `06-wycena-pobytu.md`
- [ ] `docs/project/POZWOLENIA-DLUGOOKRESOWE.md` — odpowiedzi
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- **Po zadaniu 061** (refaktoryzacja `ReservationBooking::write()`) — nowe kroki dochodzą do zrefaktoryzowanej
  metody; bramka złożoności (ratchet) nie przyjmie nowych gałęzi w starym kształcie.
- Po zadaniach 058, 059, 060, 062; dla pozwoleń na kilka łowisk — po 063.
- Pliki konwencji: `dostepnosc.md`, `cennik.md`, `rezerwacje.md`, `autoryzacja.md`, `dziennik-zmian.md`.
- Warstwa oferty nie liczy niczego własnego (`cennik.md` §5) — status posiadacza wchodzi jako parametr.

### Otwarte pytania (dla `/review-task`)

1. **Pobyt częściowo poza sezonem pozwolenia** na stanowisku bez wymogu: cały pobyt jak bez pozwolenia, czy doby
   w sezonie po cenie posiadacza, a pozostałe pełne? (w założeniach: „do rozważenia”).
2. **Wyjątek operatora** od wymogu stanowiska i od limitu — dozwolony z powodem (ADR-026) czy twarda odmowa?
3. **Anulacja pozwolenia przed ważnością przy rezerwacjach na nim:** blokada anulacji, kolizja do rozstrzygnięcia
   przez operatora, czy rezerwacje przechodzą na cenę bez pozwolenia?
4. **Wybór pozwolenia ręcznie przez operatora** (gdy pasuje kilka) — w zakresie, czy wyłącznie reguła?
5. **ADR (kandydat):** miejsce sprawdzania wymogu i limitów — nowa warstwa obok `StaySellability` (zależna od
   wędkarza) czy krok zapisu rezerwacji.

## Rozstrzygnięcia

- **Dobór pozwolenia: pierwsze z wolnym limitem, przy równych wcześniejszy koniec ważności; rezerwacja zapisuje
  użyte pozwolenie** (decyzja autora, 06.12.2026).
- **Reguły dotyczą tylko nowych rezerwacji** (decyzja autora, 06.12.2026).

## Powiązane ADR-y

- [ADR-026 — Zamrożenie warunków rezerwacji](../adr/ADR-026-zamrozenie-warunkow-rezerwacji.md)
- [ADR-027 — Kolizje konfiguracji z rezerwacjami](../adr/ADR-027-kolizje-konfiguracji-z-rezerwacjami.md)
- [ADR-031 — Rodzaj pozwolenia z zakresem łowisk](../adr/ADR-031-zakres-lowisk-pozwolenia-dlugookresowego.md)
