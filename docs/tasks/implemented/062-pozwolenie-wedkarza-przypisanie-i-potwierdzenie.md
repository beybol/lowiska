# 062 — Pozwolenie wędkarza: przypisanie przez operatora i potwierdzenie

## Opis problemu

Po etapie 4.1 łowisko definiuje rodzaje pozwoleń (057), wymóg pozwolenia na stanowisku i limity (058), usługi
wymagające pozwolenia (059) oraz cenę posiadacza (060). W systemie nie ma jednak **posiadaczy**: nie da się zapisać,
że konkretny wędkarz kupił konkretne pozwolenie.

Dziś pozwolenia sprzedaje się poza systemem (przelew, siedziba, sklepy, telefon). Pierwszym krokiem jest więc
**wpisanie przez operatora** pozwolenia sprzedanego poza systemem — tak jak rezerwacja ręczna z etapu 3 — wraz
z potwierdzeniem przez wędkarza tym samym mechanizmem co rezerwacja
([POZWOLENIA-DLUGOOKRESOWE.md](../../project/POZWOLENIA-DLUGOOKRESOWE.md), [ROADMAPA.md](../../project/ROADMAPA.md), etap 4.2).
Zakup przez wędkarza w portalu — etap 7.

## Wymagania

### Pozwolenie wędkarza (rekord zakupu)

- Nowy byt (roboczo `PermitPurchase`) — osobna tabela, analogiczna do rezerwacji:
  - **łowisko sprzedaży** (wpłata i prowizja idą do firmy tego łowiska; pozwolenie wpisane przez operatora jest
    sprzedażą offline — jak rezerwacja offline nie generuje prowizji);
  - **posiadacz** — relacja wędkarza z łowiskiem sprzedaży (`fishery_anglers`, ADR-024);
  - **pozwolenie dla dziecka:** kupującym jest opiekun (rekord wędkarza), a pozwolenie wskazuje **imię i nazwisko
    dziecka**; opiekun musi mieć własne ważne pozwolenie obejmujące łowisko sprzedaży;
  - **zamrożone w chwili wpisu:** nazwa rodzaju, sezon (od–do), cena, **zakres łowisk** (osobna tabela — status
    posiadacza sprawdza się po zamrożonym zakresie, ADR-031);
  - **status:** oczekuje na potwierdzenie / aktywne / anulowane / zwrócone (R3); źródło (operator); kto wpisał; numer
    pozwolenia (unikalny w organizacji) — domyślnie nadawany „RRRR/kolejny” w organizacji (np. 2027/0042), operator
    może zamiast tego wpisać numer z papierowego pozwolenia (R4);
  - dziennik zmian.
- **Reguły zapisu (jedno miejsce, z blokadą jak przy rezerwacjach):**
  - **limit sprzedaży** rodzaju liczony łącznie (oczekujące i aktywne zajmują miejsce);
  - **jedno pozwolenie danego rodzaju na osobę** w nakładającym się sezonie — „osoba” = posiadacz, a przy pozwoleniu
    dla dziecka — dziecko (opiekun może kupić pozwolenia dla kilkorga dzieci);
  - **brak wpisu po końcu sezonu** rodzaju; wpis w trakcie sezonu dozwolony;
  - rodzaj pozwolenia musi być aktywny i obejmować łowisko sprzedaży.
- **Anulacja i zwrot** — wyłącznie **do rozpoczęcia ważności** (dnia `valid_from`, strefa łowiska); później tylko
  odczyt. Operator wybiera „anuluj” (bez wpłaty → status „anulowane”) albo „zwrot” (była wpłata, oddana poza
  systemem → status „zwrócone”) — R3.

### Potwierdzenie — ustawienie łowiska wspólne z rezerwacjami

- Sekcja „Rezerwacje” na „Sprzedaż i sezony” staje się **„Rezerwacje i pozwolenia”**: przełącznik potwierdzania
  ręcznych wpisów obejmuje **rezerwacje i pozwolenia** (decyzja autora, 06.12.2026):
  - **potwierdzanie wyłączone** → pozwolenie aktywne od razu; wędkarz z adresem dostaje mail-powiadomienie
    z „To nie ja”;
  - **potwierdzanie włączone** → pozwolenie „oczekuje na potwierdzenie”, mail z „Potwierdź” i „To nie ja”.
  - ⚠️ **Okno wygaśnięcia dotyczy wyłącznie rezerwacji** — niepotwierdzone pozwolenie **nie wygasa** (decyzja
    autora, 06.12.2026), jest widoczne u operatora jako „czeka na potwierdzenie” i zajmuje miejsce w limicie.
- **Mechanizm jak przy rezerwacjach** (proces `01-potwierdzenie-rezerwacji-i-konto.md`): token połączenia żyje
  na relacji wędkarza (`fishery_anglers`), więc **jedno kliknięcie potwierdza oczekujące rezerwacje i pozwolenia**
  tego wędkarza w łowisku. Połączenie z kontem **dobrowolne** (decyzja autora, 06.12.2026), zgody łowiska jak dziś.
- **Strony pod tokenem** (R2): strona „Potwierdź” (token relacji) wylicza i potwierdza oczekujące rezerwacje
  i pozwolenia; pozwolenie dostaje **własny token zarządzania** i własną, równoległą do rezerwacji stronę
  „Zrezygnuj / To nie ja” — strony rezerwacji bez zmian.
- **„To nie ja”** — prośba cofnięta, pozwolenie trafia do „Do kontaktu” — **wspólnej listy z rezerwacjami**
  (kolumna typu, R5).
- **„Zrezygnuj”** — anulacja ze zwrotem, dostępna **tylko przed rozpoczęciem ważności**; po tym terminie mail
  i strona pokazują wyłącznie „To nie ja” (decyzja autora, 06.12.2026).
- Mail pozwolenia — wspólny szablon maili (zadanie 040).

### Ekrany operatora

- **Sub-nawigacja łowiska:** lista pozwoleń wędkarzy (nazwa rodzaju, posiadacz / dziecko, sezon, status, numer,
  łowisko sprzedaży przy pozwoleniu na kilka łowisk) z filtrem po statusie i rodzaju.
- **„Dodaj pozwolenie”** — wybór wędkarza jak w formularzu rezerwacji (podpowiedź istniejącego wędkarza, zadanie
  052; nowy wędkarz z imieniem i nazwiskiem, adresem, telefonem), rodzaj pozwolenia, przy pozwoleniu dla dziecka —
  imię i nazwisko dziecka; cena — z rodzaju, z możliwością ceny uzgodnionej (jak w rezerwacji).
- **Karta wędkarza** („Wędkarze”, zadanie 048) pokazuje jego pozwolenia.
- **Rodzaj pozwolenia (057)** pokazuje liczbę sprzedanych / limit.
- Akcje wiersza: potwierdź (operator), anuluj, zwrot, „oznacz jako załatwione” — wzorzec `ReservationResource`.

### Projekt formularza

- Makieta przed implementacją: `docs/project/mockups/makieta-062-pozwolenia-wedkarzy.html` (lista, „Dodaj pozwolenie”,
  karta wędkarza, mail i strona potwierdzenia).

## Kryteria akceptacji

- [ ] Makieta zaakceptowana przez autora przed `/implement-task`.
- [ ] Operator wpisuje pozwolenie istniejącemu i nowemu wędkarzowi; przy pozwoleniu dla dziecka — z imieniem
      i nazwiskiem dziecka i sprawdzeniem pozwolenia opiekuna.
- [ ] Limit sprzedaży, „jedno na osobę”, koniec sezonu i aktywność rodzaju pilnowane przy zapisie — także przy
      równoległych zapisach (blokada).
- [ ] Zamrożone nazwa, sezon, cena i zakres — zmiana rodzaju po wpisie ich nie zmienia.
- [ ] Ustawienie „Rezerwacje i pozwolenia” steruje statusem nowego pozwolenia; pozwolenie nie wygasa.
- [ ] Jedno kliknięcie w mailu potwierdza oczekujące rezerwacje i pozwolenia wędkarza; połączenie z kontem dobrowolne.
- [ ] „Zrezygnuj” tylko przed rozpoczęciem ważności; „To nie ja” → „Do kontaktu”.
- [ ] Anulacja i zwrot po rozpoczęciu ważności odrzucone.
- [ ] Operator nie widzi ani nie edytuje pozwoleń wędkarzy innego łowiska (testy negatywne, `autoryzacja.md` §4).
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** nowe tabele (migracje), nowy zasób z polityką, zmiana wspólnej ścieżki potwierdzenia
  rezerwacji (`AnglerLinking`, strony pod tokenem) — wyzwalacze T3.

## Zakres wyłączeń

- Status posiadacza w rezerwacji, wymóg stanowiska, limity, cena posiadacza — zadanie 064.
- Widoczność wędkarza w innych łowiskach organizacji — zadanie 063 (do tego czasu pozwolenie na kilka łowisk
  rozpoznaje się wyłącznie w łowisku sprzedaży).
- Zakup przez wędkarza w portalu, płatności — etap 7.
- „Moje pozwolenia” na koncie wędkarza — etap 5.
- Cofnięcie pozwolenia jako sankcja i blokada zakupów — czeka na odpowiedź łowiska.
- Warunki zakupu (karta wędkarska, zdjęcie) — do doprecyzowania w założeniach.
- Wydruk pozwolenia.

## Zmiany dokumentacji

- [ ] `docs/conventions/rezerwacje.md` — §5 ustawienie wspólne; potwierdzenie obejmuje pozwolenia
- [ ] `docs/conventions/konfiguracja-lowiska.md` §11 — pozwolenia wędkarzy
- [ ] nowy plik konwencji `docs/conventions/pozwolenia-wedkarzy.md` (stany, reguły zapisu, numeracja, tokeny) — R6
- [ ] `docs/processes/01-potwierdzenie-rezerwacji-i-konto.md` — pozwolenia w tym samym przepływie
- [ ] `docs/conventions/autoryzacja.md` — nowa polityka
- [ ] `docs/conventions/dziennik-zmian.md`
- [ ] `CLAUDE.md` — model domenowy; wiersz tabeli routingu dla `pozwolenia-wedkarzy.md`
- [ ] `docs/project/POZWOLENIA-DLUGOOKRESOWE.md` — anulacja/zwrot, numeracja
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Pliki konwencji do przeczytania przed edycją: `rezerwacje.md`, `konfiguracja-lowiska.md`, `autoryzacja.md`,
  `integracje.md` (maile), `strona-publiczna.md` (strony pod tokenem), `dziennik-zmian.md`.
- Po zadaniu 061 (refaktoryzacja `ReservationBooking::write()`) — wzorce blokady i zapisu bierzemy z wersji po
  refaktoryzacji.

### Otwarte pytania (rozstrzygnięte w `/review-task` 07.12.2026 — patrz „Rozstrzygnięcia”; zostawione jako kontekst)

1. **ADR (kandydat):** kogo wskazuje pozwolenie — relację wędkarza z łowiskiem sprzedaży (ADR-024) czy osobę
   niezależną od łowiska; jak zapisać dziecko (pola na pozwoleniu czy osobny rekord osoby); co zamrażamy
   (wzorem ADR-026).
2. **Strony pod tokenem:** uogólnić obecne strony rezerwacji („Potwierdź”, „Zarządzaj”) na rezerwacje i pozwolenia,
   czy dodać równoległe dla pozwoleń? Token zarządzania jest dziś na rezerwacji (`manage_token_hash`) — pozwolenie
   potrzebuje własnego.
3. **Anuluj czy zwrot:** dwa statusy, czy jeden „anulowane” z informacją o zwrocie? Zwrot pieniędzy offline robi
   operator poza systemem.
4. **Numer pozwolenia:** format (np. rok + kolejny numer w organizacji) i czy operator może wpisać numer z papierowego
   pozwolenia (migracja sprzedanych przed startem systemu).
5. **„Do kontaktu”:** wspólna lista z rezerwacjami czy osobna?
6. **Zmiana ustalenia z 18.11.2026:** w założeniach stało, że pozwolenie wędkarza tymczasowego działa dopiero po
   potwierdzeniu. Wspólne ustawienie (potwierdzanie wyłączone = aktywne od razu) to zastępuje — do potwierdzenia
   przez autora i poprawy w założeniach.

## Rozstrzygnięcia

- **Potwierdzenie mechanizmem rezerwacji, połączenie z kontem dobrowolne** (decyzja autora, 06.12.2026).
- **Wspólne ustawienie „Rezerwacje i pozwolenia” dla potwierdzania; wygasanie tylko rezerwacji** (decyzja autora,
  06.12.2026).
- **„Zrezygnuj” tylko przed rozpoczęciem ważności** (decyzja autora, 06.12.2026).

Z przeglądu `/review-task` (07.12.2026):

- **R1. Posiadacz, dziecko i zamrożenie — [ADR-033](../../adr/ADR-033-posiadacz-pozwolenia-wedkarza.md)** (pytanie 1;
  rekomendacja: relacja wędkarza z łowiskiem sprzedaży, dziecko jako pola na zakupie, zamrożone kolumny + tabela
  zakresu).
- **R2. Strony pod tokenem: wspólne „Potwierdź”, osobna strona „Zrezygnuj / To nie ja” z własnym tokenem pozwolenia**
  (decyzja autora) — jedno kliknięcie potwierdza oba typy bez przebudowy działającej ścieżki rezygnacji z rezerwacji;
  rezygnacja zawsze dotyczy jednego rekordu.
- **R3. Dwa statusy: „anulowane” (bez wpłaty) i „zwrócone” (wpłata oddana poza systemem)** (decyzja autora) — lista
  i filtr rozróżniają je bez sięgania w szczegóły.
- **R4. Numer: automat „RRRR/kolejny” w organizacji albo numer ręczny z papierowego pozwolenia** (decyzja autora) —
  migracja sprzedanych przed startem bez zmiany numerów; unikalność w organizacji pilnuje baza.
- **R5. „Do kontaktu” — wspólna lista rezerwacji i pozwoleń z kolumną typu** (decyzja autora) — jedna kolejka spraw
  operatora, tak jak jeden mail potwierdza oba typy.
- **R6. Reguły pozwoleń wędkarzy w nowym pliku `docs/conventions/pozwolenia-wedkarzy.md`** (decyzja autora) —
  `rezerwacje.md` zbliża się do limitu rozmiaru, a 063/064 dołożą kolejne reguły.
- **R7. Pytanie 6 zamknięte** — założenia (`POZWOLENIA-DLUGOOKRESOWE.md`) już opisują wspólne ustawienie potwierdzania
  zastępujące ustalenie z 18.11.2026.

## Powiązane ADR-y

- [ADR-024 — Wędkarz jako tożsamość globalna i relacja z łowiskiem](../../adr/ADR-024-wedkarz-jako-tozsamosc-globalna-i-relacja-z-lowiskiem.md)
- [ADR-026 — Zamrożenie warunków rezerwacji](../../adr/ADR-026-zamrozenie-warunkow-rezerwacji.md)
- [ADR-031 — Rodzaj pozwolenia z zakresem łowisk](../../adr/ADR-031-zakres-lowisk-pozwolenia-dlugookresowego.md)
- [ADR-033 — Posiadacz pozwolenia wędkarza](../../adr/ADR-033-posiadacz-pozwolenia-wedkarza.md) —
  **Decyzja do wypełnienia przez autora**
