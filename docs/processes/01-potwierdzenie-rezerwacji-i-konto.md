# Potwierdzenie rezerwacji i połączenie z kontem

## W skrócie

Gdy obsługa łowiska zapisze rezerwację z adresem e-mail wędkarza, wędkarz dostaje mail z dwoma przyciskami:
**„Potwierdź rezerwację"** i **„Zrezygnuj / to nie ja"**.

- **Potwierdzenie nie wymaga konta.** Jedno kliknięcie wystarcza — kliknięcie dowodzi, że wędkarz ma dostęp do
  skrzynki, a tego potrzebuje łowisko.
- **Połączenie z kontem jest dobrowolne** i następuje dopiero po potwierdzeniu. Daje wędkarzowi historię
  rezerwacji w jednym miejscu, a łowisku — aktualne dane z konta wędkarza.
  - Wędkarz **ma już konto** na ten adres → musi się na nie **zalogować** (hasło albo Google, potem kod z maila).
  - Wędkarz **nie ma konta** → zakłada je (hasłem albo przez Google) **na adres z rezerwacji**.
  - Przy zakładaniu konta akceptuje dokumenty Fisherya i łowiska, przy łączeniu istniejącego konta — tylko
    dokumenty łowiska.
  - Wędkarz zalogowany na **inne konto** dostaje odmowę i propozycję wylogowania.
  - **„Nie teraz"** — rezerwacja zostaje potwierdzona, a link z maila pozwala połączyć konto przez 14 dni.
- **Łowisko** zawsze widzi ten sam komunikat „wysłano prośbę o potwierdzenie" — nie dowiaduje się, czy adres ma
  konto w portalu (jedyny wyjątek: „To nie moje” z konta wędkarza — niżej). W panelu widzi osobno **status rezerwacji** (np. potwierdzona) i **dane wędkarza**
  („wpisane ręcznie" albo „potwierdzone konto").
- **„To nie ja"** cofa prośbę, rezerwacja trafia do „Do kontaktu" (nie jest anulowana). **„Zrezygnuj"** anuluje
  rezerwację ze zwrotem według polityki zwrotu.

**Pozwolenia wędkarza** (zadanie 062) idą tą samą drogą. Obsługa wpisuje pozwolenie sprzedane poza systemem,
a wędkarz dostaje mail z prośbą o potwierdzenie albo samo powiadomienie, gdy łowisko nie wymaga potwierdzeń. To samo
ustawienie łowiska rządzi rezerwacjami i pozwoleniami. Strona „Potwierdź” potwierdza naraz wszystkie oczekujące
rezerwacje **i** pozwolenia wędkarza w łowisku. Każde pozwolenie ma też własny link **„Zrezygnuj / To nie ja”**:
- „Zrezygnuj” działa tylko przed początkiem ważności. Anuluje pozwolenie i kładzie je na liście „Do kontaktu”, żeby
  obsługa oddała wpłatę.
- „To nie ja” niczego nie anuluje, a jedynie kładzie pozwolenie na liście „Do kontaktu”.

**Wędkarz z innego łowiska tego samego właściciela** (zadanie 063) w nowym łowisku jest jak nowy wędkarz. Jego
pierwsza rezerwacja albo pozwolenie wysyła prośbę o potwierdzenie z dokumentami **tego** łowiska. Zgody i połączenie
z kontem są osobne dla każdego łowiska. Gdy wędkarz połączy konto, a w innym łowisku właściciela to konto już jest
połączone, system uznaje obie relacje za tę samą osobę. Liczy się to dla pozwoleń na kilka łowisk.

**Połączenie z poziomu konta** (zadanie 067). Wędkarz, który wybrał „Nie teraz”, przegapił link albo założył konto
sam, widzi w „Moich rezerwacjach” sekcję **„Do połączenia”** — łowiska, które mają rezerwacje lub pozwolenia na jego
**zweryfikowany** adres. Widzi wyłącznie nazwę łowiska i liczby, bez szczegółów. Konto nigdy nie łączy się samo:
- **„Przekaż dane do łowiska”** — wędkarz akceptuje dokumenty łowiska (i wybiera telefon, gdy różny) i konto łączy się
  tak samo jak z linku. Łowisko widzi „potwierdzone konto”, bez maila.
- **„To nie moje”** — propozycja znika na stałe, aktywne rezerwacje i pozwolenia trafiają do „Do kontaktu”, a łowisko
  dostaje mail z prośbą o sprawdzenie adresu i widzi stan **„odrzucone”**. Propozycja wraca dopiero, gdy łowisko
  poprawi adres albo wpisze kolejną rezerwację lub pozwolenie (wtedy idzie zwykła prośba o potwierdzenie).

Dlaczego tak: link z maila mógł trafić w niepowołane ręce (przekazany mail, podgląd w skrzynce). Dlatego link
potwierdza rezerwację, ale **nie daje dostępu do konta** — do tego trzeba się zalogować.

## Przebieg

```mermaid
flowchart TD
    A["Obsługa zapisuje rezerwację z adresem e-mail"] --> B{"Łowisko wymaga potwierdzeń?"}
    B -- "tak" --> C["Rezerwacja niepotwierdzona,<br/>z terminem wygaśnięcia"]
    B -- "nie" --> C2["Rezerwacja potwierdzona"]
    C --> M["Mail do wędkarza:<br/>Potwierdź rezerwację / Zrezygnuj, to nie ja"]
    C2 --> M
    M --> L{"Co klika wędkarz?"}
    L -- "To nie ja" --> NM["Prośba cofnięta,<br/>rezerwacja → Do kontaktu"]
    L -- "Zrezygnuj" --> RS["Rezerwacja anulowana,<br/>zwrot wg polityki"]
    L -- "Potwierdź rezerwację" --> V{"Link ważny?<br/>(14 dni, ten sam adres)"}
    V -- "nie" --> X["Komunikat: link wygasł / nieważny"]
    V -- "tak" --> OK["Rezerwacja potwierdzona<br/>(bez konta)"]
    OK --> INV{"Połączyć z kontem?"}
    INV -- "Nie teraz" --> LATER["Koniec. Link działa dalej do 14 dni"]
    INV -- "Połącz konto" --> S{"Kim jest wędkarz?"}
    S -- "ma konto na ten adres,<br/>niezalogowany" --> LOGIN["Logowanie: hasło albo Google<br/>+ kod z maila"]
    LOGIN --> BACK["Powrót na stronę łączenia"]
    S -- "nie ma konta" --> REG["Zakłada konto hasłem albo przez Google<br/>na adres z rezerwacji<br/>+ zgody Fisherya i łowiska"]
    S -- "zalogowany na właściwe konto" --> BACK
    S -- "zalogowany na inne konto" --> WRONG["Odmowa + Wyloguj się"]
    WRONG --> S
    BACK --> CONS["Zgody łowiska<br/>(+ wybór telefonu, gdy różny)"]
    REG --> LINKED
    CONS --> LINKED["Konto połączone z łowiskiem.<br/>Łowisko widzi: potwierdzone konto"]
```

### Z poziomu konta (zadanie 067)

```mermaid
flowchart TD
    K["Wędkarz zalogowany, „Moje rezerwacje”"] --> VER{"Adres konta zweryfikowany?"}
    VER -- "nie" --> VN["Zachęta: potwierdź adres e-mail"]
    VER -- "tak" --> P{"Łowiska z niepołączonymi rekordami<br/>na ten adres?"}
    P -- "nie" --> NONE["Brak sekcji „Do połączenia”"]
    P -- "tak" --> LIST["Do połączenia: nazwa łowiska<br/>+ liczba rezerwacji i pozwoleń"]
    LIST -- "Przekaż dane do łowiska" --> F["Zgody łowiska<br/>(+ wybór telefonu, gdy różny)"]
    F --> LINKED2["Konto połączone.<br/>Łowisko widzi: potwierdzone konto (bez maila)"]
    LIST -- "To nie moje" --> REJ["Stan „odrzucone”, aktywne rekordy → Do kontaktu,<br/>mail do łowiska: sprawdź adres"]
    REJ -. "łowisko poprawia adres<br/>albo wpisuje nowy rekord" .-> M2["Zwykła prośba o potwierdzenie,<br/>propozycja wraca"]
```

## Stan wędkarza w łowisku

```mermaid
stateDiagram-v2
    [*] --> DaneOdLowiska: rezerwacja bez adresu e-mail
    [*] --> ProsbaWyslana: rezerwacja z adresem e-mail
    ProsbaWyslana --> ProsbaWyslana: wędkarz potwierdził rezerwację (bez konta)
    ProsbaWyslana --> PotwierdzoneKonto: wędkarz połączył konto
    ProsbaWyslana --> DaneOdLowiska: „To nie ja” albo zmiana adresu przez obsługę
    ProsbaWyslana --> DaneOdLowiska: link wygasł (14 dni)
    DaneOdLowiska --> PotwierdzoneKonto: „Przekaż dane do łowiska” z konta
    ProsbaWyslana --> PotwierdzoneKonto: „Przekaż dane do łowiska” z konta
    DaneOdLowiska --> Odrzucone: „To nie moje” z konta
    ProsbaWyslana --> Odrzucone: „To nie moje” z konta
    Odrzucone --> ProsbaWyslana: nowa rezerwacja / pozwolenie z prośbą
    Odrzucone --> DaneOdLowiska: obsługa poprawia adres
    PotwierdzoneKonto --> [*]
```

W panelu „Prośba wysłana" i „Wpisane ręcznie" wyglądają tak samo — **„Wpisane ręcznie"**. Dopiero połączenie
konta zmienia to na **„Potwierdzone konto"**. Odrzucenie przez właściciela adresu panel pokazuje jako **„Odrzucone przez
właściciela adresu"** z podpowiedzią, jak wysłać nową prośbę.

## Dla zespołu

| Krok | Gdzie | Decyzja |
|---|---|---|
| Wysyłka prośby, limity | `ReservationConfirmation::afterBooking()` → `AnglerLinking::requestConfirmation()` | ADR-024 pkt 8 |
| Potwierdzenie bez konta | `ReservationLinkController::confirmSubmit()` → `AnglerLinking::confirmReservations()` | ADR-024 akt. 2026-10-11 |
| Znacznik łączenia i powrót po logowaniu | `AnglerLinkSession`, `PanelHome::redirectAfterSignIn()`, `TwoFactorController` | zadanie 049, R2 |
| Strona łączenia (tryby) | `ReservationLinkController::account()` / `accountSubmit()` | zadanie 049 |
| Połączenie / konto z linku | `AnglerLinking::link()` / `registerAndLink()` | ADR-024 akt., ADR-028 |
| Zgody | `ConsentRegistry` | ADR-028 |
| Rezygnacja, „to nie ja" | `AnglerLinking::resign()` / `notMe()` | zadanie 043, 047 |
| Połączenie konta znanego w organizacji (jedna osoba) | `OrganizationAnglers::joinAccount()` w `AnglerLinking::link()` | zadanie 063, ADR-034 |
| Propozycje „Do połączenia”, „To nie moje”, mail do łowiska | `AnglerLinkProposals::forUser()` / `find()` / `reject()`, `AccountLinkController` | zadanie 067, ADR-024 akt. 2026-12-08 |
| „Przekaż dane do łowiska” | `AccountLinkController::linkSubmit()` → `AnglerLinking::linkFromAccount()` (rdzeń wspólny z `link()`) | zadanie 067, R78 |
| Pozwolenie: prośba, potwierdzenie, rezygnacja | `PermitLinking::requestConfirmation()` / `resign()` / `notMe()`, potwierdzenie w `AnglerLinking::confirmReservations()` | zadanie 062, ADR-033 |

Konwencje: [`rezerwacje.md`](../conventions/rezerwacje.md) §3, [`strona-publiczna.md`](../conventions/strona-publiczna.md) §8,
[`autoryzacja.md`](../conventions/autoryzacja.md) §6, [`pozwolenia-wedkarzy.md`](../conventions/pozwolenia-wedkarzy.md) §4. Testy: `AnglerLinkingTest`, `AccountLinkingConsentsTest`, `AnglerLinkProposalsTest`.
