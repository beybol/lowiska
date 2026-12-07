# ADR-034 — Tożsamość wędkarza między łowiskami jednej organizacji

- **Status:** accepted
- **Data:** 2026-12-07
- **Zadanie:** [063 — Wędkarze w obrębie organizacji](../tasks/implemented/063-wedkarze-w-obrebie-organizacji.md)

## Kontekst

ADR-024 opisuje wędkarza jako relację z łowiskiem (`fishery_anglers`). Jedyną tożsamością ponad łowiskiem jest
konto (`user_id`, zweryfikowany e-mail). Wędkarz **bez konta** istnieje wyłącznie jako rekord relacji jednego
łowiska. ADR-033 przypina posiadacza pozwolenia do relacji z **łowiskiem sprzedaży**. Rozpoznanie posiadacza
w pozostałych łowiskach zakresu oddał zadaniu 063.

Zadanie 063 (decyzja autora z 03.12.2026) czyni wędkarzy zasobem wspólnym łowisk organizacji. Relacja i zgody
zostają jednak per łowisko. Operator Leśnego wybiera wędkarza z Gackiego i powstaje **nowa** relacja z Leśnym.
Potrzebna jest odpowiedź na pytanie, po czym system pozna, że te dwie relacje to ta sama osoba. Od odpowiedzi
zależy, czy pozwolenie kupione w Gackim na oba jeziora obejmie wędkarza w Leśnym. Dotyczy to także wędkarzy
bez konta, którzy przy rezerwacji telefonicznej są przypadkiem typowym.

Ograniczenia:

- E-mail wpisany przez operatora **nie jest zweryfikowany**. ADR-024 pkt 4 mówi, że tożsamością jest zweryfikowany
  e-mail. Literówka albo cudzy adres nie mogą automatycznie przypisać komuś cudzego pozwolenia.
- Wędkarz może mieć sam telefon, bez adresu e-mail.
- Dane od operatora nie propagują się między łowiskami (rozstrzygnięcie zadania 063). Zmiana e-maila w jednej
  relacji nie może więc zrywać ani tworzyć tożsamości.
- Unikalność `(fishery_id, user_id)` i `(fishery_id, znormalizowany e-mail)` zostaje bez zmian.

Dlaczego to ADR:

- **Zasięg:** tożsamość między łowiskami czytają 063 (widoczność, wybór), 064 (cena posiadacza przy rezerwacji),
  etap 5 („Moje pozwolenia”, scalanie) i reguła „jedno pozwolenie na osobę” z ADR-033.
- **Koszt odwrócenia:** zmiana po fakcie to migracja relacji, przeliczenie posiadaczy i reguł „jedno na osobę”.
- **Uzasadnienie:** pytanie „dlaczego wędkarz z tym samym e-mailem w dwóch łowiskach nie jest uznany za jedną
  osobę” nie wynika z kodu.

## Alternatywy

### Opcja A — wskaźnik na relację źródłową (`fishery_anglers.source_fishery_angler_id`)

Relacja utworzona przez wybór wędkarza z innego łowiska pamięta relację, z której ją skopiowano. Ta sama osoba to
relacje połączone łańcuchem wskaźników albo tym samym `user_id`.

**Zalety:**
- Najmniejsza zmiana: jedna kolumna z kluczem obcym.
- Tożsamość wynika wyłącznie z jawnego wyboru operatora, bez zgadywania po e-mailu.

**Wady:**
- Łańcuchy i drzewa (Gackie → Leśne → Trzecie) wymagają zapytań rekurencyjnych przy każdym sprawdzeniu posiadacza.
- Usunięcie albo anonimizacja relacji środkowej rwie łańcuch.
- Dwie relacje utworzone niezależnie (przed 063 albo przez pomyłkę operatora) nie mają jak się połączyć bez konta.

### Opcja B — klucz wyliczany: `user_id` albo znormalizowany e-mail w obrębie organizacji

Bez migracji. Tą samą osobą są relacje łowisk jednej organizacji o tym samym `user_id`, a dla relacji bez konta
o tym samym znormalizowanym `given_email`.

**Zalety:**
- Zero nowych kolumn; działa od razu także dla relacji sprzed 063.
- Proste zapytanie bez rekurencji.

**Wady:**
- Łamie ADR-024 pkt 4: niezweryfikowany e-mail staje się tożsamością. Literówka operatora daje cudzemu wędkarzowi
  pozwolenie i cenę posiadacza (064).
- Wędkarz z samym telefonem nigdy nie zostanie rozpoznany.
- Zmiana e-maila w jednej relacji (bez propagacji) po cichu rozłącza tożsamość.

### Opcja C — wspólny identyfikator osoby w organizacji (`organization_anglers`, bez danych osobowych)

Tabela `organization_anglers` (`id`, `organization_id`, znaczniki czasu) nie przechowuje żadnych danych osobowych.
Dane zostają w relacjach. Każda relacja dostaje `organization_angler_id` (NOT NULL, ten sam `organization_id` co
łowisko relacji):

- nowa relacja wpisana od zera dostaje nowy identyfikator osoby;
- relacja utworzona przez wybór wędkarza z innego łowiska **dziedziczy** identyfikator relacji źródłowej;
- połączenie relacji z kontem, gdy w organizacji istnieje już osoba z tym `user_id`, przepina relację do tej osoby.
  Robi to jawna, jednorazowa operacja w ścieżce `AnglerLinking`. Tylko zweryfikowany e-mail scala osoby,
  zgodnie z ADR-024 pkt 4;
- migracja wstecz: relacje z tym samym `user_id` w organizacji dostają jedną osobę, pozostałe po osobie każda.
  Nie łączymy po e-mailu.

Posiadacz w łowisku X to relacja w X, której `organization_angler_id` ma żywy zakup z zamrożonym zakresem
obejmującym X. Wymaga to przeniesienia sprawdzania „jedno na osobę” (ADR-033) na identyfikator osoby. Zakup nadal
wskazuje relację łowiska sprzedaży.

**Zalety:**
- Brak łańcuchów: jedno porównanie identyfikatora, indeks, bez rekurencji.
- Działa dla wędkarza bez konta i z samym telefonem; tożsamość tworzy jawny wybór operatora albo zweryfikowane
  konto, nigdy niezweryfikowany e-mail.
- Nie ma trzeciego zestawu danych osobowych. Identyfikator jest kluczem grupującym, a RODO-wo wszystko zostaje
  w relacjach łowisk.
- Naturalne miejsce na scalanie z etapu 5: przepięcie relacji na inną osobę, bez kopiowania danych.

**Wady:**
- Migracja z wypełnieniem wstecz i nowy niezmiennik do pilnowania (zgodność `organization_id` osoby i łowiska,
  także przy przeniesieniu łowiska do innej organizacji, ADR-030).
- Przepięcie przy łączeniu z kontem to dodatkowa gałąź w `AnglerLinking`.
- Dwie relacje tej samej osoby bez konta, wpisane niezależnie, pozostają dwiema osobami aż do scalenia (etap 5).

## Rekomendacja

**Opcja C.** To jedyny wariant, który jednocześnie:

- obsługuje wędkarza bez konta i z samym telefonem;
- nie robi z niezweryfikowanego e-maila tożsamości (ADR-024 pkt 4);
- daje sprawdzenie posiadacza jednym porównaniem.

Opcja A zawiera tę samą informację, ale ukrytą w łańcuchu wskaźników. Każdy odczyt (064 przy każdej wycenie) płaci
za rekurencję, a łańcuch jest kruchy przy anonimizacji. Opcja B jest kusząco tania, lecz wprost wpuszcza literówkę
operatora do ceny i pozwoleń. Tabela osoby bez danych osobowych nie jest „trzecią tożsamością” w rozumieniu ADR-033
opcji B, bo nie ma własnych danych do synchronizacji i nie ma ekranu. Jej jedyną rolą jest grupowanie relacji.

Przy wyborze C, po decyzji, ADR-024 dostaje sekcję „Aktualizacja”: widoczność w obrębie organizacji i tożsamość
przez `organization_angler_id`. ADR-033 dostaje krótką adnotację, że „jedno na osobę” liczy się po osobie
organizacji.

## Decyzja
Decyzja: C

## Aktualizacja (2026-12-07) — przeniesienie łowiska a sprzedane pozwolenia (przegląd 058–064)

- Przeniesienie łowiska do innej organizacji przepina osoby relacji (`moveFishery()`), ale **nie** przepina pozwoleń:
  pozwolenie zostaje przy organizacji i relacji sprzedaży, a jego posiadacz traci status w przeniesionym łowisku.
- Przeniesienie nie jest blokowane. Decyzja autora z przeglądu (07.12.2026): formularz łowiska i firmy tylko ostrzega
  przed zapisem liczbą żywych pozwoleń sprzedanych w łowiskach albo obejmujących je (`PermitTransferWarning`).
  Odrzucone: odmowa przeniesienia przy żywych pozwoleniach oraz przepinanie pozwoleń do nowej organizacji.
