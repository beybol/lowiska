# Logowanie i zakładanie konta

## W skrócie

**Logowanie.** Do konta wchodzi się adresem e-mail i hasłem albo przez Google. Po **każdym** logowaniu na adres
konta przychodzi sześciocyfrowy kod (ważny 10 minut, pięć prób). Dopiero po jego wpisaniu użytkownik trafia do
panelu — administrator do panelu administratora, członek organizacji (konto łowiska) do panelu łowiska, wędkarz
na „Moje konto" w portalu (w języku konta). Wyjątek: jeśli wędkarz właśnie łączy rezerwację z kontem (proces 1), po logowaniu wraca
na stronę łączenia. Konto wędkarza, które wejdzie na adres panelu łowiska, wraca do portalu z informacją, jak
założyć konto łowiska.

**Google a istniejące konto.** Jeśli ktoś ma konto założone hasłem i zaloguje się przez Google na ten sam adres,
system łączy oba sposoby logowania — ale tylko gdy Google **potwierdza** adres. Hasło dalej działa. Jedno konto
może mieć jednego dostawcę logowania.

**Zakładanie konta.** Konto zakłada wyłącznie sam użytkownik — formularzem w portalu, przez Google albo
z linku w mailu o rezerwacji. Takie konto to **konto wędkarza**: bez dostępu do panelu łowiska. Konto dostaje
**język** bieżącej strony portalu — w nim przychodzą maile; zmienia się go w profilu. Za każdym razem
musi **zaakceptować regulamin i zapoznać się z polityką prywatności Fisherya dla wędkarzy** (gdy Fisherya ma
obowiązującą wersję).

**Konto łowiska.** Powstaje na dwa sposoby. (1) Strona „Załóż konto łowiska", do której prowadzi wyłącznie landing
„Dla łowisk" w stopce portalu: nowe konto albo — po zalogowaniu — istniejące konto wędkarza (zachowuje swoje
rezerwacje i połączenia z łowiskami). Wymaga akceptacji **dokumentów Fisherya dla łowisk**; potem kreator łowiska.
(2) Administrator nadaje dostęp wskazanemu kontu w panelu administratora. W obu przypadkach konto dostaje
organizację i rolę właściciela — rola nie przychodzi z samą rejestracją ani logowaniem. Przy Google zgody zaznacza się na osobnym ekranie
po powrocie od Google — konto powstaje dopiero potem. System zapisuje, kto, kiedy, gdzie i którą wersję
(w którym języku) zaakceptował.

## Logowanie

```mermaid
flowchart TD
    A{"Jak?"} -- "e-mail + hasło" --> P["Sprawdzenie hasła"]
    A -- "Google" --> G["Powrót od Google"]
    G --> G1{"Google potwierdza adres<br/>i podaje identyfikator?"}
    G1 -- "nie" --> GX["Odmowa"]
    G1 -- "tak" --> G2{"Konto z tym Google już jest?"}
    G2 -- "tak" --> IN["Zalogowany"]
    G2 -- "nie" --> G3{"Konto na ten adres?"}
    G3 -- "tak, bez dostawcy" --> G4["Dowiązanie Google do konta"] --> IN
    G3 -- "tak, z innym dostawcą" --> GX
    G3 -- "nie" --> NEW["Zakładanie konta — niżej"]
    P --> IN
    IN --> CODE["Kod na adres konta<br/>(10 min, 5 prób)"]
    CODE --> W{"Trwa łączenie rezerwacji<br/>z kontem?"}
    W -- "tak" --> LINK["Strona łączenia (proces 1)"]
    W -- "nie" --> PANEL{"Kim jest konto?"}
    PANEL -- "administrator" --> ADM["Panel administratora"]
    PANEL -- "członek organizacji" --> OWN["Panel łowiska"]
    PANEL -- "wędkarz" --> POR["„Moje konto” w portalu<br/>(w języku konta)"]
```

## Zakładanie konta

```mermaid
flowchart TD
    S{"Skąd?"} -- "formularz /register" --> F["Dane + hasło + zgody Fisherya dla wędkarzy"]
    S -- "Google (nowy adres)" --> GC["Ekran zgód Fisherya dla wędkarzy<br/>(dane z Google czekają)"]
    S -- "link z maila o rezerwacji" --> RL["Dane + hasło na adres z rezerwacji<br/>+ zgody Fisherya i łowiska"]
    F --> V{"Zgody zaznaczone?"}
    GC --> V
    RL --> V
    V -- "nie" --> FX["Konto nie powstaje,<br/>formularz pokazuje brakujące zgody"]
    V -- "tak" --> C["Konto + zapis akceptacji<br/>(kto, kiedy, gdzie, wersja, język)"]
    C --> R{"Skąd?"}
    R -- "formularz / Google" --> ROLE["Konto wędkarza, bez roli;<br/>kod logowania (Google) albo weryfikacja adresu"]
    R -- "link z maila" --> ANG["Konto wędkarza, adres już zweryfikowany;<br/>od razu połączone z łowiskiem"]
```

## Konto łowiska

```mermaid
flowchart TD
    L["Landing „Dla łowisk”<br/>(link w stopce portalu)"] --> RP{"Strona „Załóż konto łowiska”<br/>— kto?"}
    RP -- "gość" --> NF["Dane + hasło<br/>+ zgody Fisherya dla łowisk"]
    RP -- "gość z kontem wędkarza" --> SI["Zaloguj się (hasło albo Google)<br/>→ powrót na stronę"]
    SI --> CF
    RP -- "zalogowany, bez organizacji" --> CF["Potwierdzenie dla konta<br/>+ zgody Fisherya dla łowisk"]
    RP -- "zalogowany, z organizacją" --> OP["Panel łowiska"]
    NF --> ORG["Organizacja + członkostwo + rola właściciela<br/>+ zapis zgód"]
    CF --> ORG
    ADM["Administrator: „Nadaj dostęp do panelu łowiska”"] --> ORG2["Organizacja + członkostwo + rola właściciela"]
    ORG --> WZ["Kreator łowiska w panelu łowiska"]
```

## Dla zespołu

| Krok | Gdzie | Decyzja |
|---|---|---|
| Kod 2FA, licznik prób | `TwoFactorController`, `TwoFactorMiddleware` | `autoryzacja.md` §6 |
| Google i dowiązanie po adresie | `SocialAuthController` | ADR-019 |
| Dokąd po logowaniu | `PanelHome::urlFor()` / `redirectAfterSignIn()` | zadanie 031, 049 R2, 065 R6, 066 |
| Język nowego konta | `PortalLocale::forNewAccount()` | zadanie 066 R4 |
| Profil konta (`/profile`) | `PanelHome::profileUrlFor()` | zadanie 066 R3 |
| Wejście do panelu łowiska | `User::canAccessPanel()`, `OwnerPanelAuthenticate` | ADR-030 „Aktualizacja", zadanie 065 |
| Zgody przy rejestracji | `RegisteredUserController`, `SocialAuthController::consents*()` (dla wędkarzy), `FisheryRegistrationController` (dla łowisk) | ADR-028, ADR-035, zadanie 049 R3 |
| Konto łowiska | `FisheryAccountRegistration`, `OrganizationProvisioner::forOwner()`, `UserResource\GrantFisheryAccessAction` | zadanie 065 |
| Konto z linku | `AnglerLinking::registerAndLink()` | ADR-024 akt. 2026-10-11 |
| Rejestr zgód | `ConsentRegistry`, `consent_events` | ADR-028 |

Konwencje: [`autoryzacja.md`](../conventions/autoryzacja.md) §6, [`strona-publiczna.md`](../conventions/strona-publiczna.md) §7, §10, §11.
