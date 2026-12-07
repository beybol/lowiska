# 059 — Usługi wymagające pozwolenia

## Opis problemu

Część uprawnień zależy od **rodzaju** pozwolenia. Przykład z cennika Zielonki 2027: łódkę RC mogą używać
wyłącznie posiadacze pozwolenia „Open RC”, a pozwoleń tych jest ograniczona liczba. Ustalenie z założeń
([POZWOLENIA-DLUGOOKRESOWE.md](../../project/POZWOLENIA-DLUGOOKRESOWE.md)): uprawnienie jest **usługą
dodatkową** dostępną na wybranych stanowiskach, a operator wskazuje, które rodzaje pozwoleń ją odblokowują.

W bazie istnieje tabela `additional_service_long_term_permit` (od 2025 r.) bez relacji Eloquenta, bez UI
i bez znaczenia (G13, zadania 020 i 057). To zadanie nadaje jej znaczenie:
**„usługa wymaga pozwolenia jednego z tych rodzajów”**.

## Wymagania

- **Pole w formularzu usługi:** „Wymaga pozwolenia” — wielokrotny wybór rodzajów pozwoleń **obejmujących
  łowisko usługi**. Pusta lista = usługa dostępna dla każdego (jak dziś). Pole działa przy **obu zasięgach**
  („całe łowisko” i „wybrane stanowiska”) — R2.
- **Lista opcji = ta sama co w wymogu stanowiska z 058** (R3/R4 zadania 058: bieżące aktywne normalnie, przyszłe
  z dopiskiem sezonu, przeszłe i bieżące nieaktywne ukryte, chyba że już przypisane do tej usługi) — R4. Lista
  i warunek „pozwolenie obejmuje łowisko” mają jeden dom wspólny dla stanowiska i usługi.
- **Tryb działania** (decyzja autora, 06.12.2026): usługa jest **do wyboru** przez posiadacza jednego ze
  wskazanych rodzajów; **bez automatycznego dodawania**. Cena — z usługi (także 0,00 = „bezpłatna”).
- **Wymóg pozwolenia jest powodem niedostępności usługi — rozwiązanie docelowe, od razu** (R1): nowa wartość
  `ServiceUnavailabilityReason` (np. `PermitRequired`), zwracana przez `PositionServices`, gdy usługa ma
  obowiązujący wymóg, a pytający **nie jest posiadaczem** jednego ze wskazanych pozwoleń. Do czasu 4.2 w systemie
  nie ma posiadaczy, więc usługa z wymogiem jest niedostępna dla każdego — to skutek danych, nie rozwiązanie
  tymczasowe. Operator może ją dobrać do rezerwacji tylko wyjątkiem z powodem (ADR-026), jak każdą niedostępną
  usługę. Opis powodu dla operatora: „wymaga pozwolenia: Open RC” (nazwy obowiązujących pozwoleń).
- **Usługa z wymogiem pozwolenia nie może być obowiązkowa** (R5): nie da się jej przypiąć z `is_required`
  (bramka w `AdditionalServiceSync` — repeater stanowiska i akcja „Przypnij usługę”), a formularz usługi odrzuca
  ustawienie wymogu, gdy usługa ma przypięcia obowiązkowe (z komunikatem wskazującym stanowiska).
  „Stanowisko tylko dla posiadaczy” załatwia wymóg z 058.
- **Reguła na wartościach:** wskazane pozwolenia muszą obejmować łowisko usługi (zakres z 057) — także przy
  podmienionym stanie komponentu (`autoryzacja.md` §4, warstwa 4). Zapis przez `AdditionalServiceSync` albo
  osobny jedyny dom zapisu tej relacji.
- **Pozwolenie, które przestaje obejmować łowisko usługi** (zmiana zakresu z 057, przejście łowiska do innej
  organizacji): wymóg tego pozwolenia przestaje działać przy tej usłudze — odczyt pomija pozwolenia spoza
  zakresu (bez kasowania wierszy, analogicznie do zakresu liczonego w 057).
- **Relacje Eloquenta** po obu stronach (z generykami).
- **Widoczność:** wymóg widać na liście usług (plakietka z nazwami pozwoleń) i na liście usług stanowiska
  w kalendarzu podglądowym (020/019) — usługa jako niedostępna z powodem „wymaga pozwolenia: Open RC”
  (liczy się do dopisku „N niedostępne” plakietki usług).
- **Wymóg nieaktualny** (R3): gdy wszystkie wskazane pozwolenia wypadły z zakresu łowiska, usługa jest dostępna
  dla każdego (jak pusta lista), a operator dostaje **ostrzeżenie w formularzu** i plakietkę **„wymóg nieaktualny”**
  na liście usług — wzorem „wybrane stanowiska” bez przypięć (makieta, sekcja 2).
- **Dziennik zmian** obejmuje zmianę listy wymaganych pozwoleń.

### Granica z 4.2

- Powód niedostępności działa już w tym zadaniu (R1). 4.2 dokłada wyłącznie **kontekst posiadacza** — pytanie
  „czy ten wędkarz ma jedno ze wskazanych pozwoleń” — w miejscu, które to zadanie przygotowuje w `PositionServices`
  (parametr/obiekt kontekstu, domyślnie „brak posiadanych pozwoleń”). To zadanie: konfiguracja, odczyt i powód
  niedostępności w jednym miejscu oraz obraz w panelu.

### Projekt formularza

- Makieta przed implementacją: [`makieta-059-uslugi-wymagajace-pozwolenia.html`](../../project/mockups/makieta-059-uslugi-wymagajace-pozwolenia.html)
  (pole w formularzu usługi, plakietka na liście, wpis w liście usług kalendarza podglądowego).
  Rozstrzygnięcia z przeglądu makiety wiążą tak samo jak treść zadania. Odstępstwa od makiety: lista opcji wg R4
  (nie „nieaktywne wyszarzone”), usługa z wymogiem w kalendarzu jako niedostępna z powodem (R1).

## Kryteria akceptacji

- [x] Makieta zaakceptowana przez autora przed `/implement-task` (06.12.2026, z odstępstwami R1/R4).
- [ ] Operator wskazuje rodzaje pozwoleń przy usłudze (oba zasięgi); lista opcji = ta sama co w wymogu stanowiska
      (058, R3/R4), z jednego domu.
- [ ] Zapis odrzuca pozwolenie spoza zakresu łowiska — także przy podmienionym stanie komponentu.
- [ ] Pozwolenie, które wypadło z zakresu łowiska, nie jest już wymogiem usługi (bez utraty wiersza).
- [ ] Usługa z obowiązującym wymogiem jest niedostępna z powodem „wymaga pozwolenia: …” w `PositionServices`,
      w kalendarzu podglądowym, w wycenie i przy zapisie rezerwacji (wyjątek z powodem przechodzi, ADR-026).
- [ ] Usługi z wymogiem nie da się przypiąć jako obowiązkowej (repeater, akcja zbiorcza, formularz usługi).
- [ ] Wymóg widoczny na liście usług; wymóg nieaktualny — ostrzeżenie w formularzu i plakietka na liście.
- [ ] Istniejące wiersze `additional_service_long_term_permit` przeżywają zmianę (G13).
- [ ] Testy w zadeklarowanym zakresie zielone; pełny pakiet **odroczony** na koniec sesji
      (`/review-implementation`, Krok 1). Pint.

## Zakres testów

- **Tier:** T2
- **Uruchamiamy:** `docker compose exec app php artisan test --filter="AdditionalService|PositionServices|PositionAdditionalServices|ServicePin|SaleCalendar|StayOffer|StayService|LongTermPermit|PositionPermitRequirement|BookingService|ReservationBooking|ReservationForm"`
- **Uzasadnienie:** bez migracji i bez zmian polityk — tabela `additional_service_long_term_permit` ma już klucz
  główny i obce z kaskadą (sprawdzone przy przeglądzie), więc wyzwalacze T3 nie występują. Nowy powód
  niedostępności (R1) zmienia odpowiedź `PositionServices`, z której korzystają wycena usług, kalendarz, formularz
  rezerwacji i ścieżka zapisu (`BookingServiceCheck`) — stąd testy wołających; wspólny dom listy opcji (R4)
  dotyka wymogu stanowiska z 058.

## Zakres wyłączeń

- Kontekst posiadacza (kto ma jakie pozwolenie) i dopuszczenie posiadacza do usługi — etap 4.2; tu usługa z wymogiem
  jest niedostępna dla każdego (R1).
- Automatyczne dodawanie usługi posiadaczowi (decyzja autora, 06.12.2026).
- Limit liczby uprawnień (np. Open RC) — to limit sprzedaży pozwolenia z 057, nie usługi.
- Zastrzeżenie stanowisk dla posiadaczy — zadanie 058.

## Zmiany dokumentacji

- [ ] `docs/conventions/dostepnosc.md` §5 — usługi na stanowisku: wymóg pozwolenia jako powód niedostępności (R1),
      zakaz obowiązkowej (R5), wymóg nieaktualny (R3)
- [ ] `docs/conventions/cennik.md` §7 — jeśli zmienia się obraz usługi
- [ ] `docs/conventions/konfiguracja-lowiska.md` §8 i §11 — `additional_service_long_term_permit` ma znaczenie
      (⚠️ punkt §11 „… zostaje bez znaczenia do czasu zadania o usługach wymagających pozwolenia” **przepisać**);
      wspólny dom listy opcji stanowiska i usługi
- [ ] `docs/conventions/rezerwacje.md` — jeśli wyjątek dla usługi niedostępnej (ADR-026) wymaga dopisku o nowym powodzie
- [ ] `docs/conventions/dziennik-zmian.md`
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Pliki konwencji do przeczytania przed edycją: `dostepnosc.md` §5, `cennik.md` §7,
  `konfiguracja-lowiska.md` §11, `autoryzacja.md` §4, `dziennik-zmian.md`.
- `PositionServices` jest jedynym domem odpowiedzi „jakie usługi ma stanowisko i czy są dostępne”.

- **Jeden dom listy opcji i warunku zakresu** (R4) — dziś `PositionPermitRequirement::options()` /
  `constrainToCovering()` (058); przy implementacji wynieść część wspólną do klasy obsługującej stanowisko
  i usługę (warunek „pozwolenie obejmuje łowisko” — przez łowisko usługi wprost, nie przez stanowisko).
  Drugi zapis warunku sezonu to defekt.
- `PositionServiceProblem` niesie dziś niepustą cechę — powód „wymaga pozwolenia” potrzebuje innego kształtu
  (lista pozwoleń zamiast cechy); `description()` pozostaje jedynym tekstem dla operatora.
- Dziennik zmian relacji jawnie (`dziennik-zmian.md` §4): wpis `updated` na usłudze ze zbiorem przed/po, tylko
  przy zmianie. Eager-load wymogu na liście usług i w `PositionServices` (bez zapytania per usługa).

## Rozstrzygnięcia

- **Usługa do wyboru, z własną ceną; bez automatycznego dodawania** (decyzja autora, 06.12.2026).

Z przeglądu `/review-task` (06.12.2026):

- **R1. Wymóg pozwolenia jest powodem niedostępności usługi już w tym zadaniu — rozwiązanie docelowe** (decyzja
  autora: 4.2 wchodzi zaraz potem i oba trafiają na staging razem). Niedostępna dla nieposiadacza; bez posiadaczy
  w systemie — dla każdego, z wyjątkiem z powodem (ADR-026). 4.2 dokłada tylko kontekst posiadacza.
- **R2. Wymóg działa przy obu zasięgach usługi** — wymóg mówi „kto”, zasięg „gdzie”; to niezależne osie.
- **R3. Wymóg nieaktualny (wszystkie pozwolenia poza zakresem) = usługa dla każdego, z ostrzeżeniem** w formularzu
  i plakietką na liście — skutek odpowiada pustej liście, czyli regule „odczyt pomija, wiersz zostaje” z 057/058.
- **R4. Lista opcji ta sama co w wymogu stanowiska (058, R3/R4), z jednego domu** — odstępstwo od makiety, która
  pokazywała nieaktywne wyszarzone.
- **R5. Usługa z wymogiem pozwolenia nie może być obowiązkowa** — obowiązkowa niedostępna usługa blokowałaby
  rezerwację stanowiska nieposiadaczowi, dublując wymóg stanowiska z 058; zgodne z decyzją „do wyboru”.
- **R6. Bez nowego ADR-a** — nowa wartość enumu, definicje i widoczność są odwracalne bez migracji danych;
  znaczenie tabeli wynika z ADR-031 i założeń w `POZWOLENIA-DLUGOOKRESOWE.md`.

## Powiązane ADR-y

- [ADR-031 — Rodzaj pozwolenia z zakresem łowisk](../../adr/ADR-031-zakres-lowisk-pozwolenia-dlugookresowego.md) — kontekst
