# ADR-033 — Posiadacz pozwolenia wędkarza: kogo wskazuje zakup, jak zapisać dziecko, co zamrażamy

- **Status:** accepted
- **Data:** 2026-12-07
- **Zadanie:** [062 — Pozwolenie wędkarza: przypisanie przez operatora i potwierdzenie](../tasks/implemented/062-pozwolenie-wedkarza-przypisanie-i-potwierdzenie.md)

## Kontekst

Zadanie 062 wprowadza rekord zakupu pozwolenia (roboczo `PermitPurchase`): operator wpisuje pozwolenie sprzedane
poza systemem, wędkarz potwierdza je tym samym mechanizmem co rezerwację. Do tej pory system zna **rodzaj**
pozwolenia (057, ADR-031: należy do organizacji, ma zakres łowisk), ale nie zna **posiadaczy**.

Ustalenia, które wiążą wybór:

- ADR-024: łowisko widzi wędkarza wyłącznie przez relację `fishery_anglers`; rezerwacja wskazuje relację, nigdy
  `users`. Wędkarz może nie mieć konta (sam e-mail albo sam telefon), a połączenie z kontem jest dobrowolne.
- Token potwierdzenia żyje na relacji wędkarza z łowiskiem — jedno kliknięcie ma potwierdzić oczekujące rezerwacje
  **i pozwolenia** (rozstrzygnięcie autora w 062).
- Pozwolenie dla dziecka kupuje opiekun ze swojego konta; jest imienne (imię i nazwisko dziecka); „jedno pozwolenie
  danego rodzaju na osobę” liczy się dla dziecka, nie dla kupującego. System nie zna wieku ani definicji dziecka.
- Pozwolenie na kilka łowisk kupuje się w jednym z nich (łowisko sprzedaży); rozpoznawanie posiadacza w pozostałych
  łowiskach zakresu to zadanie 063 („wędkarze w obrębie organizacji”), a użycie statusu przy rezerwacji — 064.
- Rodzaj pozwolenia może się zmienić po sprzedaży (nazwa, sezon, cena, zakres) — zakup ma pamiętać warunki z chwili
  sprzedaży, wzorem zamrożonych warunków rezerwacji (ADR-026).

Dlaczego to ADR: **zasięg** — posiadacz i zamrożony zakres są czytane przez 063, 064, etap 5 („Moje pozwolenia”)
i etap 7 (zakup w portalu); **koszt odwrócenia** — zmiana wskazania posiadacza albo przeniesienie dziecka do osobnego
rekordu po fakcie to migracja danych zakupów i przepisanie sprawdzania „jedno na osobę”; **uzasadnienie** — „dlaczego
pozwolenie nie wskazuje konta wędkarza” i „dlaczego dziecko jest polem, a nie osobą” nie wynikają z kodu.

## Alternatywy

### Opcja A — relacja wędkarza z łowiskiem sprzedaży; dziecko jako pola na zakupie; zamrożone kolumny + tabela zakresu

- `permit_purchases.fishery_angler_id` → relacja kupującego z **łowiskiem sprzedaży** (`fishery_id` zakupu musi się
  z nią zgadzać, jak przy rezerwacji).
- Dziecko: `child_name` (+ postać znormalizowana do sprawdzania „jedno na osobę”) na zakupie; „osoba” = relacja
  posiadacza albo para (relacja opiekuna, znormalizowane imię i nazwisko dziecka).
- Zamrożone w chwili wpisu: nazwa rodzaju, sezon od–do, cena (i cena uzgodniona), flaga „dla dziecka” — kolumny
  zakupu; zakres łowisk — tabela `permit_purchase_fishery` (status posiadacza sprawdza się po niej, nie po bieżącym
  zakresie rodzaju).
- Rozpoznanie w innych łowiskach organizacji — przez powiązanie relacji z 063, bez zmiany kształtu zakupu.

**Zalety:**
- Spójne z ADR-024 i rezerwacjami: ta sama widoczność, ten sam token potwierdzenia, ta sama lista „Do kontaktu”,
  działa dla wędkarza bez konta.
- Sprawdzanie limitów i „jednego na osobę” w jednej transakcji z blokadą, bez nowego bytu osoby.
- Najmniejsza migracja; dziecko nie staje się kontem ani danymi osobowymi poza zakupem.

**Wady:**
- Posiadacz jest „przypięty” do łowiska sprzedaży — rozpoznanie w innych łowiskach zakresu zależy od 063.
- Tożsamość dziecka to napis: literówka w imieniu omija „jedno na osobę” (operator widzi istniejące pozwolenia
  dziecka przy opiekunie; normalizacja ogranicza ryzyko, nie usuwa go).

### Opcja B — posiadacz jako osoba niezależna od łowiska (konto `users` albo nowa tabela osób organizacji)

Zakup wskazuje konto wędkarza albo rekord „osoby” na poziomie organizacji; relacja z łowiskiem tylko do kontaktu.

**Zalety:**
- Status posiadacza od razu widoczny we wszystkich łowiskach zakresu, bez 063.
- Jedna tożsamość dla zakupów w wielu łowiskach.

**Wady:**
- Łamie ADR-024 (łowisko nie zapisuje do `users`; wędkarz bez konta nie istnieje poza relacją) albo wprowadza trzecią
  tożsamość (osoba organizacji) obok konta i relacji — z własnym scalaniem i RODO.
- Token potwierdzenia na relacji przestaje wskazywać wprost zakupy do potwierdzenia.
- Przesądza 063 zamiast pozwolić mu rozstrzygnąć tożsamość między łowiskami.

### Opcja C — jak A, ale dziecko jako osobny rekord osoby przypięty do opiekuna

Tabela dzieci opiekuna (imię i nazwisko, relacja opiekuna); zakup dla dziecka wskazuje ten rekord.

**Zalety:**
- „Jedno na osobę” po identyfikatorze, nie po napisie; kolejne sezony wskazują to samo dziecko.
- Gotowe pod „Moje pozwolenia” i junior przy rezerwacji (pytanie otwarte w założeniach).

**Wady:**
- Nowy byt z danymi osobowymi dziecka, ekran zarządzania nim i reguły widoczności — więcej niż potrzebuje 062.
- Założenia nie rozstrzygają jeszcze roli juniora przy rezerwacji; model może się okazać nietrafiony.

## Rekomendacja

**Opcja A.** Wpisuje zakup w istniejący model wędkarza (ADR-024) dokładnie tak jak rezerwację, więc potwierdzenie,
„Do kontaktu”, widoczność i testy autoryzacji idą znanym torem, a wędkarz bez konta jest obsłużony od razu.
Rozpoznawanie posiadacza poza łowiskiem sprzedaży zostaje w 063, które i tak rozstrzyga tożsamość między łowiskami.
Dziecko jako pola na zakupie wystarcza do reguły „jedno na osobę” i jest tanie do rozbudowy: przejście na Opcję C
później to jednorazowe wyprowadzenie rekordów dzieci z istniejących zakupów (grupowanie po opiekunie i znormalizowanym
imieniu). Zamrożenie wzorem ADR-026 (kopia warunków + tabela zakresu) jest wspólne dla A i C.

## Decyzja
Decyzja: A

## Aktualizacja (2026-12-07) — osoba w organizacji (zadanie 063)

Zakup nadal wskazuje relację łowiska sprzedaży. Za „osobę” uznaje się jednak osobę wędkarza w organizacji
([ADR-034](ADR-034-tozsamosc-wedkarza-w-organizacji.md)), a nie samą relację:

- „jedno pozwolenie danego rodzaju na osobę” liczy pozwolenia wszystkich relacji tej osoby w organizacji;
- własne pozwolenie opiekuna przy pozwoleniu dla dziecka może pochodzić z innego łowiska organizacji, jeśli jego
  zamrożony zakres obejmuje łowisko sprzedaży;
- status posiadacza w łowisku X wyznaczają żywe zakupy osoby z zamrożonym zakresem obejmującym X.

## Aktualizacja (2026-12-08) — pozwolenie w rezerwacji (zadanie 064)

- Status posiadacza dają wyłącznie pozwolenia `Active`; oczekujące (`Pending`) nie uprawniają, choć zajmują limit
  sprzedaży (decyzja autora 07.12.2026, R4).
- Pozwolenie dla dziecka nie daje statusu posiadacza opiekunowi, na którego zapisuje się rezerwacja — jego posiadaczem
  jest dziecko.
- Rezerwacja zapisuje użyte pozwolenie (`reservations.permit_purchase_id` i kopia w warunkach); limity rodzaju liczą się
  po tych wskazaniach.
- Anulacja albo zwrot pozwolenia z rezerwacjami na nim nie zmienia rezerwacji — operator dostaje ostrzeżenie z listą
  (R3).

## Aktualizacja (2026-12-07) — anulacja kaskadowa pozwoleń dzieci (przegląd 058–064)

- Anulacja albo zwrot własnego pozwolenia opiekuna anuluje (odpowiednio: zwraca) jego żywe pozwolenia dla dzieci,
  które to pozwolenie uzasadniało — chyba że opiekunowi zostaje inne własne żywe pozwolenie spełniające wymóg sprzedaży.
  Decyzja autora z przeglądu (07.12.2026): wymóg pozwolenia opiekuna obowiązuje przez cały czas życia pozwolenia
  dziecka, nie tylko przy wpisie.
- Kaskada respektuje regułę anulacji: pozwolenie dziecka, którego ważność już się zaczęła, zostaje.

## Aktualizacja (2026-12-09) — płatność pozwolenia i uprawnienia tylko z wpłaconego (zadanie 087)

- Płatność jest osobnym wymiarem pozwolenia (`permit_purchases.payment_status`, ten sam słownik `PaymentStatus` co
  rezerwacje), domyślnie „nieopłacone”; pozwolenie dla dziecka ma własną płatność (R78, R79).
- Definicja posiadacza zmienia się: status posiadacza i wszystko, co z niego wynika (cena posiadacza, wymóg stanowiska,
  dobór i limity, wymóg usług, ulga w dniówkach), dają wyłącznie pozwolenia `Active` i „wpłacone” — opłacone albo
  płatne na miejscu (R77, R80, R84). Reguła ma jeden dom: `PermitEntitlements`.
- Wpłata potwierdza pozwolenie oczekujące (źródło `Payment`, R75). Stan „zwrócone” znika — anulacja pozwolenia
  wpłaconego daje „anulowane” z płatnością „do zwrotu” i „Do kontaktu” (R76).
- Limit sprzedaży, „jedno na osobę” i wymóg pozwolenia opiekuna przy pozwoleniu dla dziecka płatności nie patrzą (R86).
- Rezerwacje już zapisane zachowują zamrożone pozwolenie (ADR-026); zmiana terminu, stanowiska lub obsady dobiera
  pozwolenie od nowa (R81). Wariant decyzji A, bez nowego ADR-u (R87).
