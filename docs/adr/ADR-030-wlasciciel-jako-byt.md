# ADR-030 — Właściciel jako byt, a nie użytkownik

- **Status:** accepted
- **Data:** 2026-12-03
- **Zadanie:** [056 — Właściciel jako organizacja](../tasks/implemented/056-wlasciciel-jako-organizacja.md)

## Kontekst

Dziś właścicielem łowiska i firmy jest **użytkownik**: `fisheries.user_id` i `companies.user_id`
(niezmiennik z zadania 054: właściciel łowiska = właściciel jego firmy). Własność sprawdza się przez
`user_id` w ośmiu politykach, w `FisheryAccess` i w zakresach `forCurrentUser()`.

Etap 4 dokłada dwa kolejne byty, które należą do właściciela, a nie do jednego łowiska
([POZWOLENIA-DLUGOOKRESOWE.md](../project/POZWOLENIA-DLUGOOKRESOWE.md)):

- **rodzaj pozwolenia** może obejmować kilka łowisk jednego właściciela, także łowiska różnych firm
  ([ADR-031](ADR-031-zakres-lowisk-pozwolenia-dlugookresowego.md));
- **wędkarze** są widoczni we wszystkich łowiskach właściciela (relacja z łowiskiem zostaje — ADR-024).

Dwa przyszłe wymagania podważają `user_id` jako identyfikator właściciela:

1. **Organizacja jako właściciel.** Pierwszy klient to stowarzyszenie: zarząd się zmienia, a konto
   jednej osoby nie powinno być właścicielem łowisk, pozwoleń i bazy wędkarzy. Przy `user_id` zmiana
   osoby oznacza przepisanie własności wszystkich rekordów.
2. **Pracownicy.** Właściciel da pracownikom dostęp do wszystkich albo wybranych łowisk, w pełnym albo
   ograniczonym zakresie. Ten model da się zbudować także na `user_id`, ale wtedy „mieć dostęp” i „być
   właścicielem” sprawdzane są w różnych miejscach.

Każda tabela kluczowana `user_id` dodana w etapie 4 to kolejne miejsce do migracji przy późniejszym
refaktorze.

Dlaczego to ADR: **zasięg** — własność wiąże każdy zasób panelu właściciela i każdą politykę;
**koszt odwrócenia** — migracja kluczy własności w wielu tabelach i przepisanie polityk;
**uzasadnienie** — „dlaczego łowisko nie należy do użytkownika” nie wynika z kodu.

## Alternatywy

### Opcja A — zostajemy przy `user_id`, refaktor później
Pozwolenia i wędkarze w etapie 4 też kluczowane `user_id`.

**Zalety:**
- Najmniej pracy teraz; spójne z obecnym kodem.

**Wady:**
- Refaktor później obejmie co najmniej cztery tabele zamiast dwóch.
- Problem stowarzyszenia (zmiana osoby) zostaje nierozwiązany do czasu refaktoru.

### Opcja B — minimalny byt właściciela teraz, bez pracowników
Tabela właścicieli (`organizations`, w kodzie `Organization`) i tabela członkostwa (`organization_user`: właściciel,
użytkownik, rola — dziś tylko `owner`). `organization_id` w łowiskach, firmach, pozwoleniach i (pośrednio)
w widoczności wędkarzy. Migracja: jeden właściciel dla każdego użytkownika, który ma łowisko albo firmę.

**Zalety:**
- Etap 4 od razu buduje na docelowym kluczu.
- Zmiana osoby to zmiana członkostwa, nie własności rekordów.
- Pracownicy dochodzą później jako kolejna rola w tym samym miejscu, bez zmiany kluczy.

**Wady:**
- Duże zadanie przed etapem 4.2: osiem polityk, `FisheryAccess`, zakresy, kreator łowiska i firmy,
  hak z zadania 054 — pełny pakiet testów (T3).
- Warstwa pośrednia w każdym sprawdzeniu dostępu.

### Opcja C — pełny model z pracownikami i zakresami uprawnień teraz
**Zalety:**
- Jedna przebudowa zamiast dwóch.

**Wady:**
- Projektowanie uprawnień pracowników bez klienta, który ich dziś potrzebuje — budowa na zapas (Z4).

## Rekomendacja

Opcja B. Niezmiennik z zadania 054 przechodzi na `organization_id` (łowisko należy do właściciela swojej firmy).
Po przyjęciu ADR-024 dostaje sekcję „Aktualizacja” o widoczności wędkarzy w obrębie właściciela.

Ustalone z autorem (03.12.2026): nazwa w kodzie `Organization` (`Owner` kolidowałby z panelem `/owner`
i rolą Shielda `owner`); organizacja dziś bez nazwy i bez UI. Kierunek docelowy: użytkownik należy do
kilku organizacji i przełącza się między nimi — dlatego sprawdzenie dostępu operuje na zbiorze
organizacji użytkownika, a w bazie nie ma unikalnego `user_id` w członkostwie. Kolumny `user_id`
w łowiskach i firmach znikają; rola członkostwa jest odrębna od roli Shielda. Szczegóły —
`## Rozstrzygnięcia` zadania 056 (R3–R7).

## Decyzja
Decyzja: B

## Aktualizacja (zadanie 065, 07.12.2026) — dostęp do panelu właściciela = członkostwo

Do zadania 065 panel `/owner` wpuszczał każde konto, a rolę Shielda `owner` nadawały rejestracja i pierwsze logowanie
przez Google. Od zadania 065 obowiązuje:

- **Wejście do `/owner` rozstrzyga członkostwo w organizacji** (`User::organizationIds()` niepuste), a nie rola
  Shielda. Rola mówi, co wolno robić w panelu, a członkostwo, czy konto w ogóle jest kontem łowiska. Przyszłe role
  pracowników dochodzą jako kolejne role członkostwa i nie zmieniają kryterium wejścia.
- **Rolę `owner` nadaje wyłącznie założenie członkostwa** (`OrganizationProvisioner`). Rejestracja i logowanie
  w portalu tworzą konto wędkarza: bez roli i bez organizacji.
- Konto może być naraz wędkarzem (relacje z łowiskami, ADR-024/034) i członkiem organizacji. To dwie niezależne rzeczy.

Uzasadnienie: kryterium wiąże każdą przyszłą rolę w organizacji. Rola nadawana „przy okazji” logowania mieszała dwie
grupy użytkowników (TODO-6). Decyzja autora zapisana w wymaganiach zadania 065.
