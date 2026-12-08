# ADR-038 — Livewire jako mechanizm interakcji portalu wędkarza

- **Status:** accepted
- **Data:** 2026-12-08
- **Zadanie:** [080 — Interakcja portalu na Livewire: zakres pobytu w kalendarzu, konfigurator na datach i definicja doby](../tasks/implemented/080-zakres-pobytu-w-portalu-i-definicja-doby.md)
- **Zastępuje:** [ADR-022 — Mechanizm interakcji portalu wędkarza](ADR-022-mechanizm-interakcji-portalu.md) (po przyjęciu tej decyzji)

## Kontekst

[ADR-022](ADR-022-mechanizm-interakcji-portalu.md) wybrał dla portalu zwykłe adresy GET z parametrami i stopniowe
ulepszenie w `portal.js` (podmiana fragmentu kalendarza). Założenie było wtedy trafne: każda interakcja była
**przełącznikiem** — jeden klik, jeden nowy adres, cała odpowiedź z serwera.

Testy wersji demonstracyjnej etapu 7 (08.12.2026) pokazały trzy wymagania, które do tego modelu nie pasują:

- **Zakres pobytu to sekwencja klików ze stanem** (przyjazd, wyjazd, wydłużenie, skrócenie, przejście przez granicę
  tygodnia) z natychmiastowym śladem kliku. Kalendarz panelu właściciela robi to na Livewire (`ManageCalendar`).
- **Konfigurator ma przeliczać cenę na żywo** po zmianie dat, obsady, usług i pozwolenia — dziś to formularz GET
  z przyciskiem „Przelicz cenę” (zadanie 076).
- **To samo zaznaczanie ma działać w dwóch miejscach**: w kalendarzu strony łowiska i w wierszu kalendarza
  w konfiguratorze.

W modelu ADR-022 każde z nich oznacza własny kod w przeglądarce, który powtarza to, co panel ma już po stronie
serwera. Autor zadania wskazał kierunek (08.12.2026): jedna technologia interakcji w portalu — Livewire.

Stan faktyczny sprawdzony przy przeglądzie zadania:

- Livewire **4.4.11** jest już zależnością (przez Filament) — `composer.json` się nie zmienia.
- Portal już dziś ustawia sesję i `XSRF-TOKEN` (`strona-publiczna.md` §4) — Livewire nie dokłada ciasteczka.
- Aplikacja nie wysyła nagłówka `Content-Security-Policy`, więc skrypt Livewire nie wymaga zmian polityki.
- Strona łowiska nie ma limitu żądań; trasa aktualizacji Livewire też go domyślnie nie ma.

Dlaczego ADR, a nie rozstrzygnięcie w zadaniu:

- **Zasięg:** reguła wiąże każdy przyszły element portalu ze stanem (koszyk, formularze z zależnymi polami), nie
  tylko zadanie 080.
- **Koszt odwrócenia:** powrót oznacza przepisanie kalendarza, konfiguratora i ich testów po raz drugi.
- **Uzasadnienie warte zapamiętania:** ADR-022 odpowiadał na pytanie „dlaczego portal nie używa Livewire”; za rok
  ktoś zapyta, dlaczego jednak używa i gdzie jest granica.

## Alternatywy

### Opcja A — zostać przy ADR-022 i rozbudować `portal.js`

Zaznaczenie to kolejne parametry adresu, każdy klik pobiera fragment. Konfigurator przelicza się przez podmianę
fragmentu po zmianie pola.

**Zalety:**
- Bez zmiany mechanizmu i bez przepisywania testów kalendarza.
- Strona zostaje wolna od stanu po stronie przeglądarki poza adresem; pamięć podręczna pośredników nadal możliwa.

**Wady:**
- Ślad kliku, wiersz kalendarza w konfiguratorze i przeliczanie na żywo to własny kod w `portal.js`, bez testów
  po stronie serwera (testy przeglądarkowe — zadanie 035 — jeszcze nie istnieją).
- Druga implementacja zachowania, które panel ma już na Livewire.

### Opcja B — Livewire dla każdego elementu portalu ze stanem zmienianym przez użytkownika

Kalendarz strony łowiska i konfigurator są komponentami Livewire. Strony bez takiego stanu zostają zwykłym Blade.

**Zalety:**
- Jedna technologia interakcji w portalu i w panelach; zachowanie testowane przez `Livewire::test`.
- Zaznaczanie i przeliczanie bez własnego kodu w przeglądarce; wspólne usługi domenowe zostają bez zmian.
- Stan nadal w adresie, pierwszy render nadal po stronie serwera.

**Wady:**
- **Każda właściwość publiczna i każda publiczna metoda komponentu to dane od anonimowego klienta** — nowa
  powierzchnia do pilnowania na stronie bez logowania.
- Strona z komponentem niesie token CSRF i migawkę stanu, więc nie nadaje się do współdzielonej pamięci
  podręcznej (ADR-022 liczył tę możliwość jako zaletę na przyszłość).
- Skrypt Livewire z Alpine na stronach z komponentem (dziś portal ładuje tylko `portal.css` i `portal.js`).
- Żądania aktualizacji idą na trasę Livewire, nie na trasę portalu — język strony i zakres widoczności trzeba
  odtworzyć jawnie (reguły 5 i 6 niżej).
- Przepisanie kalendarza (033, 038, 046) i jego testów w jednym zadaniu.

### Opcja C — podział: kalendarz na adresie (ADR-022), konfigurator na Livewire

**Zalety:**
- Mniejsza zmiana: kalendarz strony łowiska zostaje, jak jest.

**Wady:**
- Dwie implementacje zaznaczania zakresu (fragment w kalendarzu, Livewire w wierszu konfiguratora) — dokładnie to,
  czego zadanie 080 ma uniknąć.
- Dwa mechanizmy do utrzymania i dwa zestawy pułapek.

## Rekomendacja

**Opcja B**, zgodnie z kierunkiem wskazanym przez autora, pod poniższymi regułami. Część z nich wynika z kodu
Livewire i nie była omawiana przy wyborze kierunku — warto je przeczytać przed wpisaniem decyzji.

1. **Granica.** Strona bez stanu zmienianego przez użytkownika to zwykły Blade, bez komponentu. Element ze stanem
   zmienianym przez użytkownika to komponent Livewire. W zadaniu 080: kalendarz strony łowiska i konfigurator
   rezerwacji. Pozostałe strony przechodzą na tę regułę przy swojej następnej zmianie interakcji, nie hurtem.
2. **Stan wyboru w adresie**, pod nazwami zależnymi od języka z `PortalRoutes`. Nazwa w atrybucie `#[Url(as: …)]`
   jest stałą, więc nazwy zależne od języka podaje metoda `queryString()` komponentu. Canonical i `hreflang` — bez
   parametrów; przełącznik języka przenosi stan pod nazwami drugiego języka.
3. **Wszystko z adresu i z komponentu to dane od klienta.** Stan rozpoznają te same klasy co dziś (`PortalCalendar`,
   `StayPurchaseState`) — komponent nie ma własnej walidacji; błędna wartość spada do domyślnej. Publiczne są
   wyłącznie metody będące akcjami użytkownika; żadnego settera przyjmującego nazwę pola.
4. **Przełączniki i komórki to prawdziwe linki** (`href` z adresem stanu po kliknięciu, `rel="nofollow"`),
   przechwytywane przez Livewire. Bez skryptu i dla robota strona działa przeładowaniem, jak dziś.
5. **Komponent nie trzyma modeli we właściwościach publicznych.** Identyfikator łowiska (i stanowiska
   w konfiguratorze) jest `#[Locked]`, a rekord pobiera się przy **każdym** żądaniu z zakresu widoczności
   (łowisko opublikowane; w konfiguratorze — z zakupem online). Łowisko wycofane między żądaniami przestaje
   odpowiadać.
6. **Język żądań aktualizacji ma tę samą implementację co język strony**: `SetPortalLocale` zarejestrowane jako
   trwałe middleware Livewire (`Livewire::addPersistentMiddleware()`), które Livewire odtwarza na żądaniu
   aktualizacji z trasy pierwszego żądania. Bez tego komponent na stronie `/en/…` po pierwszym kliknięciu
   renderowałby się po polsku.
7. **Skrypt Livewire trafia wyłącznie na strony z komponentem** (wstrzykiwanie automatyczne, `inject_assets`) —
   układ portalu nie ładuje go bezwarunkowo, a panele i widoki Breeze nie dostają niczego z portalu. Style portalu
   zostają bez Filamenta (ADR-020 bez zmian). Zakładki i galeria zostają w `portal.js`.
8. **Usługi domenowe nie znają Livewire.** Komponent woła te same usługi co kontroler; `strona-publiczna.md` §1
   („portal niczego nie liczy”) obowiązuje bez zmian. Zapis zamówienia („Dalej”) zostaje zwykłym POST-em z CSRF.

Konsekwencje:

- Z `portal.js` znika podmiana fragmentu, z trasy łowiska — nagłówek `X-Portal-Fragment` i `Vary`.
- Testy kalendarza przechodzą z żądań GET z nagłówkiem fragmentu na `Livewire::test`; test odpowiedzi GET zostaje
  dla pierwszego renderu i linków.
- Trasa aktualizacji Livewire jest wspólna z panelami i nie ma limitu żądań — tak jak dziś strona łowiska. Limit
  dla anonimowych żądań portalu to osobny temat (obok zadania 055), poza zadaniem 080.
- ADR-022 dostaje status „superseded by ADR-038” w chwili implementacji zadania 080.

## Decyzja
Decyzja: B
