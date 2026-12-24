# ADR-037 — Kontrakt operatora płatności i stany płatności

- **Status:** accepted
- **Data:** 2026-12-08
- **Zadanie:** [075 — Kontrakt płatności i atrapa](../tasks/implemented/075-kontrakt-platnosci-i-atrapa.md) (wiąże też 078 i etap 6)

## Kontekst

Zadanie 075 buduje atrapę płatności (tryb demo), a etap 6 ma podłączyć prawdziwego operatora
**samym adapterem**, bez przebudowy zamówień. Płatności są asynchroniczne: powrót przeglądarki
nie jest dowodem zapłaty, źródłem prawdy jest powiadomienie operatora, które może przyjść
wielokrotnie, z opóźnieniem albo po wygaśnięciu blokady. Odbiorcą środków jest firma łowiska
sprzedaży (niezmiennik S1). Żaden istniejący ADR nie opisuje tego kontraktu.

## Alternatywy

### Opcja A — własny interfejs + byt `Payment`
Interfejs sterownika z czterema operacjami: rozpocznij (→ adres przekierowania), obsłuż powrót
(tylko odczyt), obsłuż powiadomienie (jedyne źródło prawdy, idempotentne), odczytaj status.
`Payment` w relacji 1:N do zamówienia; stany `started` → `paid` | `failed` | `abandoned`
(`refunded` zarezerwowany na etap 6). Dziennik surowych zdarzeń w osobnej tabeli, unikalność
`(driver, identyfikator u operatora)`, odbiorca = firma łowiska sprzedaży.

**Zalety:**
- ponowna płatność, zwrot i dziennik powiadomień w etapie 6 bez migracji stanów;
- idempotencja wymuszona schematem; atrapa i prawdziwy operator idą tą samą ścieżką.

**Wady:**
- więcej kodu i tabel w demo, niż sama atrapa potrzebuje.

### Opcja B — stan płatności jako kolumny zamówienia
**Zalety:**
- najmniej kodu w demo.

**Wady:**
- ponowna płatność, zwroty i dziennik powiadomień wymuszą przebudowę w etapie 6 — dokładnie to,
  czego 075 ma uniknąć.

### Opcja C — biblioteka abstrakcji płatności (np. Omnipay)
**Zalety:**
- gotowe adaptery części operatorów.

**Wady:**
- nowa zależność w `composer.json` i kształt narzucony przed wyborem operatora;
- podział płatności na odbiorcę (S1) zwykle leży poza abstrakcją.

## Rekomendacja

**Opcja A.** Ustalenia towarzyszące:

- w demo **brak publicznego adresu powiadomień** — atrapa woła obsługę powiadomienia wewnętrznie;
  niepodpisany publiczny adres oznaczający zamówienie jako opłacone byłby luką; endpoint powstaje
  z prawdziwym operatorem w etapie 6;
- sterownik wybierany konfiguracją (`fake` w demo); „płatność symulowana” wynika ze sterownika,
  bez osobnej flagi;
- bramka startu (R65) w `AppServiceProvider` wzorem `assertUploadDiskIsSafe()`, nie
  w `bootstrap/app.php`.

## Decyzja
Decyzja: A

## Aktualizacja — 2026-12-24, zadanie 088: kontrakt pod prawdziwego operatora

Operatorem będzie Tpay. Opcja A zostaje, kontrakt z atrapy wymagał uzupełnienia:

- **Surowa treść zamiast tablicy** w `notification()` i `PaymentNotifications::handle()` — podpis operatora obejmuje
  treść żądania bajt w bajt.
- **Kwota i waluta w powiadomieniu**, porównywane ściśle pod blokadą wiersza płatności. Niezgodność (także nadpłata)
  nie opłaca zamówienia i wymaga człowieka — automatyczne przyjęcie innej kwoty rozjechałoby zamówienie z rozliczeniem.
- **Piąta operacja — `cancel()`**: bez niej zamówienie wygasłe u nas dałoby się nadal opłacić u operatora.
- **Lista dozwolona pól dziennika** zamiast surowej treści: powiadomienie zawiera dane płacącego, a pełną treść w razie
  sporu ma operator. Listę podaje sterownik, filtruje jedno miejsce. Odrzucone: pełna treść z retencją i czyszczeniem.
- **Odmowa usunięcia zamiast kaskady** (łowisko → zamówienie → płatność → zdarzenie). Odrzucone: zakaz tylko przy
  opłaconej płatności (klucz obcy tego nie wyrazi) i zamówienie z pustym łowiskiem (nowe kolumny, obsługa braku łowiska).
