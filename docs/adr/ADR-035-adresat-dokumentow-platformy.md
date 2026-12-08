# ADR-035 — Adresat dokumentów platformy: wędkarz albo łowisko

- **Status:** accepted
- **Data:** 2026-12-07
- **Zadanie:** [065 — Rozdzielenie kont wędkarzy i właścicieli łowisk](../tasks/implemented/065-rozdzielenie-kont-wedkarzy-i-wlascicieli.md)

## Kontekst

Dokumenty Fisherya (`platform_documents`, [ADR-028](ADR-028-zapis-zgod-i-dokumenty-platformy.md)) mają dziś
jeden zestaw: na każdy rodzaj (`DocumentType`: regulamin, polityka prywatności, inny) obowiązuje najwyżej jedna
wersja. `ConsentRegistry::requiredPlatformDocuments()` zwraca te z nich, które są wymagane przy rejestracji
(`required_at_registration`), a rejestracja zapisuje akceptację każdej wersji.

Zadanie 065 wprowadza osobną ścieżkę „Załóż konto łowiska”. Autor zdecydował (07.12.2026), że rejestracja łowiska
zbiera **osobne dokumenty platformy dla łowisk**, a nie dokumenty wędkarza. Regulamin współpracy z łowiskiem
(przedsiębiorcą, P2B) to inna umowa niż regulamin portalu dla wędkarza (konsumenta). Polityka prywatności może być
wspólna albo osobna.

Rozstrzygnięcie wiąże:

- każdy przyszły dokument platformy;
- ekran wersji w `/admin` (`PlatformDocumentResource`);
- regułę „najwyżej jedna obowiązująca wersja” (`DocumentEffectiveDateIsFree`);
- ponowną akceptację po zmianie dokumentu i powiadomienia z ADR-028 §2. Te ostatnie muszą wiedzieć, do kogo
  należy dokument.

Akceptacje w rejestrze zgód wskazują konkretną wersję dokumentu, więc zmiana modelu po fakcie oznacza migrację danych.

## Alternatywy

### Opcja A — kolumna `audience` w `platform_documents` (`angler` | `fishery`)
Nowy enum `PlatformAudience`. Reguła wersji obowiązującej działa na parze (rodzaj, adresat):
`PlatformDocuments::current(DocumentType, PlatformAudience)`. Rejestracja wędkarza pyta o dokumenty adresata
`angler`, a rejestracja łowiska o dokumenty adresata `fishery`. Istniejące wiersze migracja oznacza jako `angler`.

**Zalety:**
- `DocumentType` zostaje wspólny z dokumentami łowisk i szablonami (ADR-017), bez nowych rodzajów w ich listach
  wyboru.
- Każdy adresat ma ten sam komplet rodzajów: regulamin, politykę i inny dokument.
- Rejestr zgód bez zmian: akceptacja dalej wskazuje wersję.
- Ponowna akceptacja i powiadomienia filtrują po adresacie jedną kolumną.

**Wady:**
- Migracja (T3).
- Wspólna polityka prywatności to dwie wersje o tej samej treści, po jednej dla każdego adresata. Można to
  złagodzić później wartością `both`, gdy będzie potrzebna.

### Opcja B — nowe rodzaje w `DocumentType` (np. `FisheryTerms`, `FisheryPrivacyPolicy`)
Bez nowej kolumny. Rejestracja łowiska wymaga rodzajów „łowiskowych”, a rejestracja wędkarza pozostałych.

**Zalety:**
- Najmniej zmian w schemacie.

**Wady:**
- `DocumentType` jest wspólny z dokumentami łowisk i szablonami. Nowe rodzaje trafiłyby do ich list wyboru,
  chyba że każde miejsce zacznie je odfiltrowywać. Wtedy reguła „kto czego używa” rozsypuje się po kodzie.
- Podział na rodzaje „wędkarskie” i „łowiskowe” musiałby siedzieć w drugiej liście w kodzie (drugi literał tej
  samej wiedzy).

### Opcja C — osobna tabela dokumentów dla łowisk
**Zalety:**
- Pełna separacja.

**Wady:**
- Druga kopia mechanizmu wersji, statusów, ekranu w `/admin` i rejestru zgód (polimorfia albo druga kolumna
  klucza). Odwraca kierunek ADR-028: jeden mechanizm dokumentów.

## Rekomendacja

**Opcja A.** Adresat to cecha dokumentu, a nie jego rodzaj. Kolumna pozwala każdemu adresatowi mieć pełny komplet
rodzajów, nie dotyka dokumentów łowisk ani szablonów i nie zmienia rejestru zgód. Ekran w `/admin` dostaje pole
„Dla kogo” i grupowanie po adresacie. Wartość `both` dla wspólnej polityki prywatności nie wchodzi teraz. Dopiero
gdy dwie kopie tej samej treści okażą się kłopotem, dojdzie bez migracji danych.

## Decyzja
Decyzja: A
