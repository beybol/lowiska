# ADR-041 — Konto sprzedawcy u operatora płatności: gdzie żyje jego stan

- **Status:** accepted
- **Data:** 2026-12-24
- **Zadanie:** [089 — Weryfikacja firmy oparta o konto w Tpay](../tasks/089-weryfikacja-firmy-w-tpay.md) (wiąże też 090–092)

## Kontekst

O weryfikacji firmy decyduje status jej konta sprzedawcy w Tpay (089-R1). Ten stan czytają: bramka publikacji łowiska,
warunek sprzedaży online (na każdą komórkę kalendarza), komenda godzinowa, przypomnienia, a w zadaniu 090 sterownik
płatności, który wskaże konto jako odbiorcę środków (S1).

- Konto ma własny cykl życia: niezgłoszone → w weryfikacji → zweryfikowane albo odrzucone, z możliwym cofnięciem, oraz
  własne dane: identyfikator, adres zgłoszenia, zgłoszony NIP, daty zgłoszenia, sprawdzenia i przypomnień.
- Zmiana NIP przez admina oznacza **nowe konto** (089-R10). Stare nadal istnieje w Tpay i mogły na nie trafić wpłaty.
- Operator może się kiedyś zmienić — ADR-037 trzyma płatności per sterownik.
- ADR-037 opisuje płatność, nie jej odbiorcę, więc tej kwestii nie rozstrzyga.

## Alternatywy

### Opcja A — osobna tabela, wiersz na każde zgłoszenie
`company_payment_accounts`: firma, sterownik, identyfikator u operatora (unikalny w parze ze sterownikiem), stan,
zgłoszony NIP i e-mail, daty. Bieżące konto to najnowszy wiersz sterownika; zmiana NIP zakłada kolejny. Firma z kontem
jest chroniona kluczem `restrictOnDelete`, jak zapisy płatności w zadaniu 088.

**Zalety:**
- historia kont zostaje: wiadomo, na które konto szły wpłaty przed zmianą NIP;
- zakaz usunięcia zgłoszonej firmy wymusza sama baza;
- drugi operator nie wymaga migracji; `companies` nie rośnie o kilkanaście kolumn.

**Wady:**
- stan trzeba wczytywać relacją z góry, inaczej kalendarz portalu dostanie N+1;
- „bieżące konto" to reguła, która musi mieć jeden dom.

### Opcja B — kolumny w `companies`
**Zalety:**
- najmniej kodu; stan wczytuje się razem z firmą.

**Wady:**
- zmiana NIP nadpisuje identyfikator starego konta — historia zostaje tylko w dzienniku zmian;
- drugi operator albo rozdzielenie później wymaga migracji danych i przepisania wszystkich miejsc odczytu;
- `Company` loguje całe `$fillable`, więc zapis sprawdzenia co godzinę zaśmiecałby dziennik firmy.

### Opcja C — osobna tabela, jeden wiersz na firmę i sterownik
**Zalety:**
- bieżące konto jest jednoznaczne (indeks unikalny), bez reguły „najnowszy wiersz"; drugi operator bez migracji.

**Wady:**
- zmiana NIP nadal nadpisuje stare konto, czyli gubi to, co odróżnia A od B.

## Rekomendacja

**Opcja A.** Konto jest zapisem powiązanym z rozliczeniami, więc nie powinno znikać przy zmianie NIP, a koszt przejścia
z B na A po uruchomieniu sprzedaży jest wysoki. Ustalenia towarzyszące:

- bieżące konto i pytanie „czy firma jest zweryfikowana" mają **jeden dom**; publikacja, sprzedaż online i sterownik
  z 090 pytają tylko tam;
- stan zmienia wyłącznie usługa kont, nigdy formularz ani panel;
- `companies.is_verified` znika — druga prawda obok stanu konta byłaby furtką do ręcznej weryfikacji.

## Decyzja
Decyzja: A
