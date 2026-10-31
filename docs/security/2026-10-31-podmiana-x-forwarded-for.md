# Podmienialny adres klienta przez `X-Forwarded-For` i limit logowania obchodzony wariantem adresu

**Status:** ✅ naprawione w zadaniu [055](../tasks/055-limity-prob-odporne-na-podmiane-x-forwarded-for.md).
**Data:** 2026-10-31 · **Źródło:** naprawa tej samej luki w WorkSnapie (zadanie 127, 2026-10-20) i jego
przegląd bezpieczeństwa, przeniesione tutaj przy `/review-task 055`.
**Waga:** Medium (CWE-348, Use of Less Trusted Source; CWE-307, Improper Restriction of Excessive Authentication Attempts).
Aplikacja nie działała jeszcze produkcyjnie — dotyczyło stagingu.

## Mechanizm

1. **Adres klienta.** `trustProxies(at: '*')` Laravel realizuje jako zaufanie do `0.0.0.0/0` i `::/0`. Symfony
   uznawało więc każdy wpis `X-Forwarded-For` za zaufane proxy i zwracało **pierwszy** — wpisany przez klienta.
   Front Google na Cloud Run nie usuwa nagłówka od klienta, tylko dokleja prawdziwy adres na końcu. Skutek:
   - limity prób kluczowane po IP (logowanie portalu `e-mail|IP`, logowanie i rejestracja paneli, strony pod
     tokenem rezerwacji) dostawały świeży licznik przy każdym żądaniu z nowym podrobionym wpisem;
   - dowody zgód (`consent_events.ip_address`) zapisywały adres wybrany przez klienta.
2. **Wariant adresu e-mail.** Klucz limitu logowania portalu brał e-mail z wpisanego tekstu, a kolacja
   `utf8mb4_unicode_ci` kolumny `users.email` zrównuje akcenty, wielkość liter i znaki pełnej szerokości
   (`ｊohn@…`, `jöhn@…` logują do wiersza `john@…`). Każdy wariant, którego `Str::transliterate()` nie zbijał,
   dawał świeży licznik na to samo konto.
3. Portalowe `POST /register` nie miało żadnego limitu żądań.

Trasy dla zalogowanych (`verification.*`, 2FA) **nie były** podatne — `throttle` kluczuje tam po id użytkownika.

## Naprawa

- `trustProxies(at: ['REMOTE_ADDR'], headers: …)` — zaufany jest tylko bieżący peer (front Google), więc `ip()`
  zwraca najprawszy wpis. Maska nagłówków bez zmian. Decyzja: [ADR-003, aktualizacja z 2026-10-31](../adr/ADR-003-zaufanie-do-proxy-i-maska-naglowkow.md).
- Limit nieudanych logowań per **konto** dopasowane w bazie (`App\Services\AccountLoginThrottle`: 10 prób / 15 min
  ze wszystkich IP), w portalu i w obu panelach, obok dotychczasowych limitów per IP.
- `throttle:6,1` na portalowym `POST /register`.
- Zgody zapisane przed naprawą zostają bez adnotacji (zadanie 055, R2).

## Weryfikacja

Test: `tests/Feature/ForwardedForThrottleTest.php`. Panel testowany **prawdziwym żądaniem HTTP do endpointu
Livewire** — `Livewire::test()` nie przenosi nagłówków żądania do wywołań metod, więc test przez nie przechodził
niezależnie od reguły adresu.

**Sprawdzone negatywnie** (2026-10-31):
- po powrocie do `at: '*'` czerwienieje 7 testów: adres klienta (3 z 4 przypadków; „bez nagłówka" słusznie zostaje
  zielony), adres w dowodzie zgody, limity portalu, panelu i stron pod tokenem;
- po wyłączeniu limitu konta czerwienieją 4 testy limitu konta (portal, panel, warianty Unicode, jednakowy komunikat).

⚠️ **Do zrobienia po wdrożeniu na staging:** żądanie z dopisanym `X-Forwarded-For: 1.2.3.4` (np. rejestracja albo
nieudane logowanie) i sprawdzenie, że zapisany / limitowany adres ≠ `1.2.3.4`. Reguła stoi na założeniu, że peerem
kontenera jest front Google, a najprawszy wpis to adres klienta.

## Wniosek

**`at: '*'` nie znaczy „ufaj platformie", tylko „ufaj każdemu wpisowi".** Bezpieczne było zaufanie do nagłówków
(maska z ADR-003), ale nie do adresów. Zmiana ingressu (load balancer, CDN przed Cloud Run) dokłada hop i wymaga
przeglądu `trustProxies`.
