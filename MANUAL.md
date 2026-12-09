# Instrukcja obsługi

Portal składa się z dwóch paneli. **Panel właściciela** jest dla operatora łowiska: tutaj konfiguruje
się obiekt, stanowiska, sprzedaż i ograniczenia. **Panel administratora** jest dla prowadzących
portal: tutaj powstają słowniki, z których korzystają wszystkie łowiska, oraz konta i uprawnienia.

Część I opisuje panel właściciela, część II — panel administratora.

---

# Część I — Łowisko (panel właściciela)

## 1. Wprowadzenie

Ten rozdział opisuje panel właściciela łowiska: co robi się w każdej z zakładek widocznych po lewej
stronie, gdy wejdziesz w swoje łowisko. Jest przewodnikiem dla osoby, która loguje się pierwszy raz
i chce wiedzieć, od czego zacząć i gdzie czego szukać.

Każda zakładka odpowiada za jedną rzecz i można do niej wracać w dowolnym momencie — ustawienia
zapisują się osobno i nie trzeba wypełniać wszystkiego za jednym razem.

**Układ menu łowiska.** Na górze jest **Dane łowiska**, a pod nim trzy grupy z nagłówkami — ten sam układ widzi
administrator:

- **Obsługa** — codzienna praca: Kalendarz, Rezerwacje, Pozwolenia wędkarzy, Do kontaktu, Wędkarze, Blokady
  i ograniczenia;
- **Oferta** — co sprzedajesz: Stanowiska, Grupy stanowisk, Usługi dodatkowe, Pozwolenia długoterminowe;
- **Warunki sprzedaży** — na jakich zasadach: Sprzedaż i sezony, Reguły sprzedaży, Cennik, Polityka zwrotu, Dokumenty.

**Liczba przy pozycji menu** oznacza sprawy, które czekają na Twoją reakcję: przy **Rezerwacjach** — rezerwacje,
którym w ciągu 24 godzin mija termin potwierdzenia; przy **Pozwoleniach wędkarzy** — pozwolenia czekające na
potwierdzenie; przy **Do kontaktu** — rezerwacje i pozwolenia, w których trzeba skontaktować się z wędkarzem. Pozostałe pozycje liczby nie mają.
Rozdziały tej instrukcji idą w kolejności pierwszej konfiguracji (rozdział 2), nie w kolejności menu.

**Logowanie.** Do panelu logujesz się adresem e-mail i hasłem albo przez Google. Jeśli masz konto
założone hasłem, możesz wejść na nie także przez Google — wystarczy, że to ten sam adres, a Google
go potwierdza; hasło dalej działa. Po każdym logowaniu dostajesz na adres konta kod weryfikacyjny.
Po wpisaniu kodu trafiasz prosto do panelu łowiska (administrator — do panelu administratora).
Do panelu łowiska wchodzi tylko **konto łowiska**. Konto wędkarza po zalogowaniu trafia na **„Moje konto”**
w portalu, a próba wejścia do panelu kończy się komunikatem „To konto nie ma dostępu do panelu łowiska”
z odnośnikiem do strony „Dla łowisk”.

**Twój profil.** W prawym górnym rogu panelu, w menu konta, jest **Profil**: imię, nazwisko, telefon, **język
konta** i zmiana hasła. Adres e-mail jest tylko do odczytu — to Twój login. Język konta decyduje, w jakim języku
dostajesz maile (na przykład kod logowania); język samego panelu zmieniasz przełącznikiem języka w menu. Konto
założone przez Google, które nie ma hasła, może je tu ustawić bez podawania obecnego. Ten sam profil ma
administrator w swoim panelu. Stary adres `/profile` prowadzi teraz do właściwego profilu.

**Konto wędkarza w portalu.** Wędkarz, którego konto jest połączone z Twoim łowiskiem, ma w portalu **„Moje konto”**:
listę swoich rezerwacji z połączonych łowisk (nadchodzące i historia), szczegóły każdej z nich — termin, stanowisko,
cenę i politykę zwrotu z chwili rezerwacji, Twój aktualny telefon i e-mail — oraz profil (dane, język, hasło,
zgody marketingowe Fisherya, powiadomienia SMS, połączone łowiska). Wędkarz **nie widzi** Twoich notatek ani
informacji, kto utworzył rezerwację. Z konta może **potwierdzić** rezerwację czekającą na potwierdzenie i
**zrezygnować** przed rozpoczęciem pobytu — z takim samym skutkiem jak z maila. Zmiana telefonu w profilu wędkarza
nie zmienia numeru, który podał Twojemu łowisku. Zmiana albo ustawienie hasła w portalu wylogowuje wędkarza na
pozostałych urządzeniach i wysyła mu maila z informacją o zmianie.

W „Moim koncie” wędkarz ma też:

- **propozycje połączenia** — nad listą rezerwacji widzi łowiska, które wpisały go na adres jego konta, z samą nazwą
  łowiska i liczbą rezerwacji i pozwoleń (bez szczegółów). Może kliknąć **„Przekaż dane do łowiska”** — połączy wtedy
  konto bez maila z linkiem — albo **„To nie moje”**. Wtedy Ty dostajesz maila (na adres z sekcji „Kontakt” łowiska),
  a wędkarz trafia do „Do kontaktu”. Propozycje widzi tylko konto z potwierdzonym adresem e-mail;
- zakładkę **„Pozwolenia”** — jego pozwolenia z połączonych łowisk, z płatnością, limitami, pozwoleniami dzieci
  i historią. Przy nieopłaconym widzi „Nie daje uprawnień do czasu opłacenia w łowisku”.
  Pozwolenie czekające na potwierdzenie może tu potwierdzić albo kliknąć „To nie ja”. Zrezygnować może przed początkiem
  ważności, ale **nie wtedy, gdy na pozwoleniu są aktywne rezerwacje** (ta sama zasada obowiązuje w linku z maila);
- zakładkę **„Dane dodatkowe”** — numer karty wędkarskiej i zdjęcie, jeśli któreś łowisko ich wymaga (patrz
  [Dane łowiska](#3-dane-łowiska)), z listą łowisk, którym je udostępnia. Pola udostępnionego łowisku nie może usunąć.

Konto założone przez dostawcę logowania, który nie potwierdza adresu e-mail (inaczej niż Google), musi potwierdzić adres
linkiem z maila, zanim będzie mogło kupować online albo łączyć się z łowiskami.

**Rejestracja łowiska.** Konto łowiska zakładasz na stronie „Załóż konto łowiska”. Prowadzi do niej przycisk
na stronie **„Dla łowisk”** (odnośnik w stopce portalu). Przycisk „Załóż konto” w nagłówku portalu zakłada konto
**wędkarza**. Na stronie „Załóż konto łowiska” podajesz dane i hasło albo — jeśli masz już konto wędkarza —
logujesz się (także przez Google) i potwierdzasz, że to konto ma stać się kontem łowiska. Konto zachowuje wtedy
swoje rezerwacje. W obu przypadkach zaznaczasz akceptację **dokumentów Fisherya dla łowisk**; bez tego konto
łowiska nie powstanie. Potem przechodzisz od razu do kreatora łowiska. Dostęp do panelu łowiska może też nadać
administrator.

**Rejestracja wędkarza.** Zakładając konto w portalu — formularzem albo przez Google — wędkarz zaznacza
akceptację regulaminu i zapoznanie się z polityką prywatności Fisherya **dla wędkarzy**. Bez tego konto
nie powstanie; przy Google ekran zgód pojawia się po powrocie od Google, zanim konto zostanie założone. Pola
pojawiają się, gdy Fisherya ma obowiązującą wersję dokumentu.

## 2. Kolejność wprowadzania danych

Najwygodniej iść po kolei; każdy krok korzysta z tego, co ustawiłeś wcześniej. To kolejność **pierwszej
konfiguracji**, nie kolejność menu — w nawiasie grupa menu, w której znajdziesz zakładkę.

1. [Dane łowiska](#3-dane-łowiska) (na górze menu) — sprawdź i uzupełnij podstawowe informacje o obiekcie.
2. [Sprzedaż i sezony](#4-sprzedaż-i-sezony) (Warunki sprzedaży) — powiedz systemowi, czym handlujesz i kiedy.
3. [Reguły sprzedaży](#5-reguły-sprzedaży) (Warunki sprzedaży) — powiedz, jaki pobyt wolno kupić.
4. [Cennik](#6-cennik) (Warunki sprzedaży) — powiedz, ile to kosztuje.
5. [Kalendarz](#7-kalendarz) (Obsługa) — **sprawdź, co z tego wyszło.** Warstwa „Oferta" pokazuje skutek
   wszystkiego, co ustawiłeś wyżej; warstwa „Rezerwacje" jest Twoim codziennym ekranem pracy.
6. [Polityka zwrotu](#8-polityka-zwrotu) (Warunki sprzedaży) — ustal, ile wędkarz odzyska, gdy odwoła pobyt.
7. [Stanowiska](#9-stanowiska) (Oferta) — wprowadź miejsca, które sprzedajesz.
8. [Grupy stanowisk](#10-grupy-stanowisk) (Oferta) — pogrupuj stanowiska, jeśli to ułatwi Ci pracę.
9. [Usługi dodatkowe](#11-usługi-dodatkowe) (Oferta) — dodaj to, co wędkarz może dokupić.
10. [Pozwolenia długoterminowe](#12-pozwolenia-długoterminowe) (Oferta) — opisz rodzaje sezonówek, jeśli je
    sprzedajesz, i zdecyduj, które stanowiska i usługi są tylko dla ich posiadaczy.
11. [Blokady i ograniczenia](#13-blokady-i-ograniczenia) (Obsługa) — wracaj tutaj, ilekroć coś wypada z użytku.
12. [Dokumenty](#14-dokumenty) (Warunki sprzedaży) — wprowadź regulamin i politykę prywatności łowiska.
13. [Publikacja w portalu](#publikacja-w-portalu) (przycisk na stronie Dane łowiska) — pokaż łowisko wędkarzom,
    kiedy uznasz, że jest gotowe.

Od tej chwili codzienna praca toczy się w grupie **Obsługa**: [Rezerwacje](#15-rezerwacje) — przyjmowanie,
potwierdzanie i anulowanie pobytów — prowadzone głównie z [Kalendarza](#7-kalendarz), wpisywanie sprzedanych
sezonówek na zakładce [Pozwolenia wędkarzy](#pozwolenia-wędkarzy) i sprawy, w których system nie dotarł do
wędkarza, zebrane na zakładce [Do kontaktu](#do-kontaktu).

Usługi dodatkowe o zasięgu „wybrane stanowiska" przypina się do konkretnych stanowisk — na formularzu stanowiska
albo działaniem „Przypnij usługę" na liście stanowisk. Wymóg pozwolenia ustawia się na formularzu stanowiska albo
działaniem „Wymagaj pozwolenia" na liście. Dlatego po wprowadzeniu usług i pozwoleń warto wrócić na chwilę do zakładki
„Stanowiska". Usługę dostępną na całym łowisku wystarczy dodać.

## 3. Dane łowiska

Podgląd najważniejszych informacji o obiekcie: nazwa, firma, powierzchnia, liczba stanowisk
w sprzedaży, adres, kontakt i stan publikacji w portalu. Jest to również strona startowa łowiska —
stąd wchodzisz we wszystkie pozostałe zakładki.

Liczby stanowisk nie wpisujesz — to liczba stanowisk, które na zakładce „Stanowiska" są w sprzedaży.

Żeby zmienić którąkolwiek z tych informacji, użyj przycisku **Edytuj** w prawym górnym rogu.

Część pól na tym formularzu to **wybór ze słownika prowadzonego przez administratora**: rodzaj
łowiska, metody łowienia, udogodnienia, występujące ryby, waluta rozliczenia, kraj i województwo.
Nie dopisujesz do nich własnych pozycji — zaznaczasz te, które pasują do Twojego obiektu. Jeśli
któregoś z tych pól w ogóle nie widzisz, znaczy to, że odpowiedni słownik jest jeszcze pusty
(patrz [Słowniki](#18-słowniki--wspólne-dla-całego-portalu)).

**Wymagania wobec wędkarza** — czy potrzebna jest karta wędkarska, ile wędek jest w cenie, czy
obowiązuje zakaz zabierania ryb (no-kill) i czy obowiązuje zakaz ognisk. Po tych polach wędkarz będzie
wybierał łowisko. Każde możesz zostawić jako **„nie podano"** — to co innego niż „nie": niewypełnione
pole nie ogłasza, że karta jest niewymagana albo że można zabrać rybę. Pamiętaj, żeby te ustawienia
zgadzały się z treścią Twojego regulaminu — system tego nie sprawdza. Szczegółowe zasady (wymagany
sprzęt, limit zanęty, zdjęcia) opisujesz w samym regulaminie.

**Wymagania dla wędkarzy** (sekcja pod „Zanim przyjedziesz”) — dane, które wędkarz musi mieć w koncie i udostępnić
Twojemu łowisku, żeby kupić online rezerwację albo pozwolenie: **numer karty wędkarskiej** i **zdjęcie wędkarza**.
Włączenie numeru karty ustawia też „Karta wędkarska: wymagana”. Udostępnione dane widzisz w podglądzie wędkarza
(zakładka „Wędkarze”) i przy jego pozwoleniu. Wyłączenie wymagania niczego nie zabiera wędkarzom, którzy już dane
udostępnili; nowe wymaganie obowiązuje od następnego zakupu. System nie sprawdza poprawności numeru karty.

**Kontakt i adresy w sieci** — telefon, e-mail i godziny kontaktu **tego łowiska** (nie firmy: jedna
firma może prowadzić kilka łowisk z różnymi numerami) oraz adres strony WWW i strony na Facebooku.
Wędkarz zobaczy je na stronie łowiska; pole puste się nie pokazuje.

**Adres strony łowiska** w portalu powstaje sam, z nazwy, w chwili założenia łowiska — i potem się
nie zmienia, nawet gdy zmienisz nazwę. To zarazem **krótki adres**, który możesz podawać na banerze
i fanpage'u, np. `fisherya.com/klasztorne`. Nazwa łowiska musi mieć co najmniej 3 znaki. Widzisz go na stronie „Dane łowiska". Zmienić go może tylko
administrator portalu, bo zmiana unieważnia stary adres, także wydrukowany.

### Publikacja w portalu

Nowe łowisko **nie jest widoczne dla wędkarzy**, dopóki go nie opublikujesz. Przycisk **Opublikuj**
jest na stronie „Dane łowiska". Przed publikacją zobaczysz listę tego, czego jeszcze brakuje —
godzin doby, okresu sprzedaży, stanowiska w sprzedaży, ceny na każdą dobę, telefonu, opisu, zdjęcia,
mapy albo obowiązującego regulaminu — z odnośnikiem do zakładki, na której to uzupełnisz.

Braki **nie blokują** publikacji: możesz opublikować łowisko od razu i poprawiać je potem, tylko
wędkarze je zauważą. Jedyny wyjątek to **województwo** — bez niego strona łowiska nie ma adresu,
więc publikacja jest niemożliwa. Z tego samego powodu opublikowane łowisko nie zapisze się bez
województwa.

**Wycofaj z portalu** chowa łowisko przed wędkarzami; opublikujesz je ponownie w każdej chwili.

## 4. Sprzedaż i sezony

Tutaj ustawiasz, czym dokładnie handlujesz: o której godzinie zaczyna się i kończy doba wędkarska
oraz w jakiej strefie czasowej ją liczymy. Doba zawsze kończy się **dnia następnego**, więc przechodzi
przez północ — typowo od 15:00 do 15:00.

Na tej samej stronie wyznaczasz okresy, w których łowisko sprzedaje. Poza nimi nie da się kupić nic,
nawet gdy stanowisko jest wolne, a łowisko bez ani jednego okresu nie sprzedaje wcale. Okresy nie mogą
na siebie zachodzić — jeśli się pokryją, system nie pozwoli zapisać zmian.

Przy każdym okresie możesz włączyć **przedsprzedaż**: okno, w którym wolno kupować doby tego sezonu,
zanim wejdzie on w normalną sprzedaż. Podajesz, od kiedy do kiedy okno jest otwarte, i możesz wymagać,
żeby zakup w tym oknie obejmował co najmniej tyle dób. To wymaganie dotyczy **każdego** zakupu dób
tego sezonu w czasie otwartego okna — przedsprzedaż jest ofertą na dłuższy pobyt, a nie na pojedynczą
dobę. Osobny przełącznik decyduje, czy święta sprzedawane w całości są z tego wymagania wyjęte
(domyślnie tak — trzydobowa majówka przechodzi w oknie wymagającym pięciu dób). W tym samym bloku
podajesz **obniżkę ceny** w procentach: zdejmuje się ją od każdej doby osobno, od stawki wraz
z dopłatami, i wędkarz widzi ją przy każdej dobie.

Na końcu strony ustawiasz **horyzont sprzedaży**: jak daleko w przód wędkarz może kupować. Doba
rozpoczynająca się dokładnie tyle dni od dziś jeszcze się sprzedaje. Okno przedsprzedaży jest
wyjątkiem właśnie od horyzontu — pozwala kupić doby dalej, niż on sięga. Jeśli nie ustawisz
horyzontu, samo okno niczego nie otworzy (doby i tak są kupowalne), a jedynie ograniczy sprzedaż
swoim wymaganiem długości; system ostrzeże Cię o tym przy zapisie.

**Sprzedaż dzienna.** Oprócz dób możesz sprzedawać pojedyncze **dni**, bez noclegu. Sekcja ma dwa przełączniki:

- **Sprzedawaj dniówki** — dniówka to jeden dzień na wybranym stanowisku, w godzinach dnia łowiska;
- **Sprzedawaj wejściówki** — wejściówka to jeden dzień **bez stanowiska**: nie gwarantuje miejsca i nie ma limitu
  (wędkarz łowi na wolnym stanowisku).

Dzień ma własne godziny — **dzień zaczyna się o** i **kończy się o**, na przykład 5:00–22:00. W odróżnieniu od doby dzień
**nie przechodzi przez północ**: koniec musi wypadać po początku, tego samego dnia. Godziny są wymagane, gdy włączysz
dniówki albo wejściówki; zmiana godzin dotyczy dni sprzedawanych od teraz. ⚠️ Dniówki i wejściówki już zapisane
zostają przy godzinach z chwili zapisu, a system nie sprawdza, czy po zmianie godzin dniówka nie zachodzi na dobę
sprzedaną obok — przy zmianie godzin rzuć okiem na kalendarz. Dni sprzedają się w tych samych okresach
sprzedaży co doby. Dwa pola ograniczają zakup — puste znaczy „bez ograniczenia":

- **Sprzedawaj z wyprzedzeniem najwyżej tylu godzin** (od 1 do 8760) — dzień jest w sprzedaży, gdy zaczyna się
  najpóźniej za tyle godzin od teraz. Przy 48 godzinach i dniu 5:00–22:00 o 9:00 kupisz jutro i pojutrze, ale o 4:00
  rano pojutrze jeszcze nie.
- **Zakup na dziś do** — po tej godzinie nic nie sprzedaje się na bieżący dzień. To jedna godzina dla dniówek
  i wejściówek; nie może wypadać po końcu dnia.

Jeśli dniówki mają być tylko na części stanowisk, włącz **Dniówki tylko na wybranych stanowiskach** i zaznacz
stanowiska — to samo ustawisz na liście [Stanowisk](#9-stanowiska). Wyłączenie tego przełącznika niczego nie kasuje:
zaznaczone stanowiska wracają po ponownym włączeniu. Jeśli go włączysz, a żadne stanowisko w sprzedaży nie jest
zaznaczone, dniówki nie sprzedadzą się nigdzie — system ostrzeże Cię po zapisie. Opłatę rezerwacyjną za dniówkę
ustawiasz na [Cenniku](#6-cennik).

**Rezerwacje i pozwolenia.** Ostatnia sekcja strony ma trzy ustawienia:

- **Ręcznie wpisane rezerwacje i pozwolenia wymagają potwierdzenia** (domyślnie wyłączone) i **okno
  potwierdzenia rezerwacji** w godzinach (domyślnie 48, od 1 do 720). Rezerwacja, którą założysz w panelu, czeka
  wtedy na potwierdzenie i wygasa, jeśli nikt jej nie potwierdzi — najpóźniej w chwili rozpoczęcia pobytu, nigdy
  w jego trakcie. Rezerwacja wpisana na termin, który już się zaczął (np. dniówka na dziś o 9:00), nie ma kiedy
  czekać — jest potwierdzona od razu. Wygaśnięcie zwalnia termin. Pozwolenie też czeka na potwierdzenie, ale **nie wygasa** — zostaje
  oczekujące, dopóki go nie potwierdzisz albo nie anulujesz. Zmiana ustawienia dotyczy kolejnych wpisów, nie już
  założonych. Więcej w [Rezerwacjach](#15-rezerwacje) i [Pozwoleniach wędkarzy](#pozwolenia-wędkarzy).
- **Pokazuj zajęte doby w portalu** — wędkarz widzi w kalendarzu łowiska, które doby są zajęte (bez
  żadnych danych o tym, kto rezerwował). ⚠️ Włącz to dopiero wtedy, gdy **każda** rezerwacja, także
  telefoniczna, trafia do systemu — inaczej wędkarz zobaczy jako wolny termin, który już sprzedałeś.
  Bez tego ustawienia portal pokazuje tylko ceny i blokady.

  ⚠️ **To ustawienie nie wyłącza sprzedaży online.** Steruje wyłącznie tym, co wędkarz *widzi*. Opublikowane
  łowisko z przypisaną firmą sprzedaje rezerwacje i pozwolenia w portalu także przy wyłączonym przełączniku, a zamówienie
  sprawdza zajętość tylko wobec tego, co jest w systemie. Rezerwacja telefoniczna, której nie wpisałeś, **nie
  zablokuje terminu** — portal sprzeda go drugi raz. Wpisuj więc każdą rezerwację niezależnie od tego ustawienia;
  więcej w [Sprzedaży online](#sprzedaż-online).

## 5. Reguły sprzedaży

Tutaj mówisz, **jaki pobyt** wolno kupić. Poprzednia zakładka odpowiada, kiedy sprzedajesz; ta —
co dokładnie wolno wziąć z tego, co sprzedajesz. Łowisko bez żadnej z tych reguł sprzedaje pobyty
dowolnej długości, więc pusta strona też jest poprawnym ustawieniem.

**Długość pobytu** — najkrótszy i najdłuższy pobyt liczony w dobach. Puste pole znaczy „bez
granicy", a nie zero.

**Weekend sprzedawany wyłącznie w całości** — po włączeniu przełącznika zaznaczasz doby, które idą
razem. ⚠️ Zaznaczasz **doby, nie dni**: każdy z siedmiu przycisków to pobyt od godziny do godziny
(„pt → sob", a pod spodem „15:00 → 15:00"), więc weekend od piątku 15:00 do niedzieli 15:00 to
**dwie** doby — piątkowa i sobotnia — a nie trzy dni. Pod przyciskami widzisz podsumowanie („Od pt
15:00 do ndz 15:00 · 2 doby"), żeby to sprawdzić. Pobyt,
który dotyka takiego weekendu, musi objąć go w całości: samej soboty kupić się nie da, ale piątek
z sobotą i dwoma dniami dalej — owszem. Doba niedzielna (niedziela 15:00 → poniedziałek 15:00) leży
poza weekendem i sprzedaje się jak zwykły dzień.

**Święta sprzedawane w całości** — terminy z datą, na przykład majówka. Podajesz nazwę własną
(zobaczysz ją tylko Ty), **pierwszą dobę** i **ostatnią dobę** terminu. ⚠️ „Ostatnia doba" to doba
objęta terminem, a **nie** dzień wyjazdu — dlatego pod polami pokazujemy wyliczony pobyt („czw 30.04
15:00 → nd 3.05 15:00 · 3 doby"). Sprawdź tę linijkę: to ona mówi, co wędkarz faktycznie kupi.

Święto musi mieścić się w okresie sprzedaży, każdą swoją dobą — inaczej zapis nie przejdzie.
Święta mogą na siebie zachodzić i mogą zachodzić na weekend; wtedy zlewają się w jeden większy
pakiet, który też sprzedaje się w całości. Jeśli blokada wyłączy część dób pakietu, resztę nadal
można kupić — wyłączone doby po prostu z niego wypadają.

Pobyt obejmujący święto **nie podlega** najkrótszej długości pobytu: trzydobowa majówka sprzedaje
się także wtedy, gdy zwykle wymagasz pięciu dób. Weekend sam z siebie takiego wyjątku nie daje.

Obie sekcje — weekend i święta — są nieaktywne, dopóki nie ustawisz godzin doby w „Sprzedaż
i sezony". Bez nich nie da się pokazać, od której do której godziny trwa doba.

## 6. Cennik

Tutaj mówisz, **ile kosztuje doba** na stanowisku. Cennik nie jest tabelą cen, tylko **listą
reguł** — i te reguły są dwojakiego rodzaju, a różni je coś więcej niż nazwa:

- **Stawka** — *zastępuje* cenę doby. Dla jednej doby wygrywa dokładnie jedna.
- **Dopłata** — *dodaje się* do stawki. Wszystkie pasujące sumują się.

**Stawka ma sześć pól i żadnych warunków poza datami:** kwotę za osobę łowiącą, kwotę za osobę
towarzyszącą, nazwę, „obowiązuje od", „obowiązuje do" i zawieszenie. To wszystko.

**Nazwa stawki jest opcjonalna** (np. „Cennik 2026") i niczego nie zmienia w cenie — mówi tylko, jak
stawka nazywa się w nagłówku wiersza, w powiadomieniu o domknięciu, w rozbiciu ceny i na kalendarzu.
Bez nazwy w tych miejscach zobaczysz samą kwotę.

⚠️ **Chcesz policzyć więcej w weekend? Zrób to dopłatą, nie stawką.** Stawka nie umie rozróżniać
dni tygodnia i to jest zamierzone — dzięki temu zawsze wiadomo, ile wynosi cena bazowa, a różnica
jest widoczna jako różnica.

**Dopłata ma osiem pól** i to ona niesie wszystkie warunki: kwotę, opis dla wędkarza, **„dla
kogo"**, zakres dat, doby tygodnia, „tylko przy obsadzie N" i zawieszenie.

**Doby tygodnia przy dopłacie** wybierasz tymi samymi przyciskami co weekend na „Regułach sprzedaży"
— każdy to doba od godziny do godziny, a pod nimi jest podsumowanie. Doby nie muszą iść po kolei:
„pon + śr" to dwa osobne odcinki. Nic nie zaznaczone znaczy **każda doba**. Tutaj działa to także
bez ustawionych godzin doby — przyciski pokazują wtedy same dni.

**Która stawka wygrywa.** Gdy do doby pasuje kilka stawek, wygrywa **tańsza dla wędkarza**. Nie ma
priorytetów i nie ma błędu — nachodzenie jest dozwolone, a to, co naprawdę wychodzi w cenie każdej
doby, zobaczysz na kalendarzu podglądowym.

⚠️ **Stąd wynika rzecz, o której trzeba wiedzieć: stawką z datą końca możesz cenę tylko OBNIŻYĆ.**
Promocja „50 zł w maju" zadziała. „90 zł w lipcu" przegra z Twoimi bezterminowymi 70 zł i nie zrobi
nic. Podwyżkę robi się **nową stawką bez daty końca** albo **dopłatą**.

**Jak podnieść ceny od nowego roku.** Dodaj stawkę z datą „obowiązuje od" i **zostaw puste
„obowiązuje do"** — to znaczy „tak jest teraz". System sam domknie poprzednią stawkę na dzień
wcześniej i **powie Ci o tym** w powiadomieniu. Stawka z wypełnionymi obiema datami niczego nie
domyka: jest wstawką w istniejący cennik, nie nowym cennikiem.

**Pole „dla kogo" przy dopłacie.** Decyduje, przez ile osób mnożymy dopłatę:

- **dla łowiącego** — wartość domyślna, i taką mają oba znane nam cenniki;
- **dla każdego** — obciąży także osoby towarzyszące; wybierz to dla rzeczy, z których korzysta
  każdy: prąd, altana, parking;
- **dla osoby towarzyszącej** — gdy pobierasz za samą obecność osoby niełowiącej.

⚠️ **„Tylko przy obsadzie N" liczy samych łowiących.** Osoba towarzysząca obsady nie podnosi, więc
dopłata za wyłączność stanowiska nie zniknie przez to, że wędkarz przyjechał z kimś.

**Osoba towarzysząca** nie jest osobną regułą — to druga kwota na stawce. ⚠️ **Wpisz tam 0,00,
jeśli towarzysząca jest za darmo.** Puste pole znaczy coś innego: że doby **nie da się sprzedać**
nikomu, kto przyjeżdża z osobą towarzyszącą.

**Zawieszenie zamiast kasowania.** Reguły, której czasowo nie chcesz stosować, nie musisz usuwać —
wystarczy ją zawiesić. Zostaje w cenniku i włączysz ją jednym kliknięciem.

⚠️ **Doba bez pasującej stawki jest niesprzedawalna**, a nie darmowa. Po zapisie system ostrzeże
Cię, jeśli w otwartym sezonie znajdzie taką dobę — ale ostrzeżenie sprawdza **dzisiejszy** stan
cennika, więc wydłużenie sezonu może otworzyć dziurę później.

### Opłaty: opłata rezerwacyjna i cena dla posiadaczy pozwoleń

Pod listą reguł są dwa ustawienia całego łowiska:

- **Opłata rezerwacyjna** — kwota **za dobę**, niezależna od liczby osób. Płaci ją każdy rezerwujący, także
  posiadacz pozwolenia. Puste pole znaczy „bez opłaty". **Dniówka ma w tej sekcji własną kwotę** — pobieraną raz od
  dniówki na stanowisku (puste pole = bez opłaty); wejściówka opłaty rezerwacyjnej nie ma.
- **Cena dla posiadaczy pozwoleń** — co płaci za stanowisko (stawki i dopłaty) wędkarz z ważnym i **opłaconym**
  pozwoleniem długoterminowym obejmującym łowisko (patrz [Pozwolenia wędkarzy](#pozwolenia-wędkarzy)): **pełna**
  (płaci jak każdy), **zniesiona** (płaci tylko opłatę
  rezerwacyjną) albo **obniżona** o procent lub o kwotę za dobę.

W rozbiciu ceny opłata rezerwacyjna i zniżka posiadacza są osobnymi pozycjami. Nowa rezerwacja zapamiętuje opłatę
rezerwacyjną razem z resztą warunków, więc późniejsza zmiana tej kwoty jej nie rusza. Wędkarz widzi opłatę
w portalu osobną linią pod „ceną od” i w sekcji „Opłaty” zakładki „Cennik”.

### Stawki dzienne: dniówka i wejściówka

Sekcja **Stawki dzienne** (pod listami stawek i dopłat) ma cztery kwoty **za osobę za dzień**: dniówka i wejściówka,
każda dla **łowiącego** i dla **osoby towarzyszącej**. To jedna para stawek dla całego łowiska — bez okresów, dopłat
i przedsprzedaży. Ustawisz je także przed włączeniem sprzedaży dziennej w [Sprzedaży i sezonach](#4-sprzedaż-i-sezony).

- **Stawka łowiącego — puste pole znaczy „brak ceny"**: tej dniówki albo wejściówki nie da się sprzedać. **0,00** to
  produkt za darmo (np. bezpłatna wejściówka).
- **Stawka osoby towarzyszącej — puste pole znaczy 0 zł**: towarzysząca nic nie płaci. Inaczej niż przy dobie, tu nie
  trzeba wpisywać zera.

Wędkarz widzi stawki w zakładce „Cennik" portalu, w osobnej sekcji **Dniówki i wejściówki** — po stawkach za dobę,
przed usługami. Sekcja pokazuje tylko to, co łowisko sprzedaje i ma dla tego stawkę łowiącego; obok stawek widać
godziny dnia i opłatę rezerwacyjną dniówki.

Cenę dniówki dla jednego łowiącego widać też w komórkach kalendarza — w panelu i na stronie łowiska — jako „dzień
60 zł" pod ceną doby, w dniach, w których dniówkę da się sprzedać. Ulgę posiadacza pozwolenia w dniówce i wejściówce
ustawiasz przy rodzaju pozwolenia (patrz [Wpływ na dniówki](#12-pozwolenia-długoterminowe)); dostaje ją tylko jeden
łowiący — sam posiadacz.

## 7. Kalendarz

Kalendarz ma dwie warstwy, przełączane nad siatką: **Rezerwacje** (domyślna) — codzienny ekran pracy,
z którego przyjmujesz pobyty i zakładasz blokady — oraz **Oferta** — podgląd tego, co i za ile da się
kupić. Kalendarz pamięta, gdzie byłeś: po powrocie z innej zakładki otwiera tę samą warstwę i ten sam
tydzień.

### Warstwa „Rezerwacje"

Siatka ma **wiersz na stanowisko** i **kolumnę na dzień kalendarzowy**. Okno to **2 tygodnie**
(domyślnie) albo tydzień, zawsze od poniedziałku; strzałki ‹ › przesuwają je o tydzień, „Dziś" wraca do
bieżącego tygodnia.

**Jak czytać siatkę.** Każdy dzień ma dwie połowy: rano kończy się doba zaczęta dzień wcześniej,
po południu zaczyna się doba od tego dnia. Dlatego pasek rezerwacji zaczyna się **w połowie dnia
przyjazdu** i kończy **w połowie dnia wyjazdu**, z ukośnymi końcami. Dzień, w którym jeden gość
wyjeżdża, a drugi przyjeżdża, to jedna komórka z dwoma paskami. Pasek pokazuje nazwisko, liczbę osób,
status i kwotę; rezerwacja niepotwierdzona jest kreskowana i ma zegar z terminem wygaśnięcia
(„wygasa 14.05 12:00"). Trójkąt ostrzegawczy na pasku oznacza rezerwację zapisaną mimo blokady albo reguł sprzedaży
— na przykład zostawioną, gdy zablokowałeś stanowisko (najedź na trójkąt, żeby zobaczyć powód). Pusta doba pokazuje drobnym drukiem cenę pobytu od tego dnia albo „zacznij …",
jeśli leży w środku pakietu sprzedawanego w całości.

**Blokady** wyglądają tak samo jak rezerwacje — ukośny pasek od połowy pierwszego dnia do połowy dnia po
ostatniej zablokowanej dobie — tylko szary, kreskowany, z powodem. Kliknięcie w pasek pokazuje powód
i okres oraz przyciski „Edytuj blokadę" i „Usuń blokadę…".

**Zakup online w toku** to żółty, kreskowany pasek „Zakup online w toku · do gg:mm”: wędkarz jest właśnie na
podsumowaniu zamówienia albo płaci, a system trzyma dla niego te doby. Kliknięcie pokazuje numer zamówienia i godzinę
końca blokady, bez danych wędkarza. Takiej blokady **nie zwolnisz ani nie nadpiszesz** — rezerwacja na te doby
dostanie odmowę „zablokowane przez zakup online” z godziną końca. Blokada trwa 15 minut; rozpoczęta płatność przedłuża
ją najwyżej o kolejne 15. Gdy wędkarz zapłaci, pasek zmienia się w zwykłą rezerwację z ikoną 🛒; gdy nie — znika.
W portalu inni wędkarze widzą te doby po prostu jako zajęte. Dniówka w trakcie zakupu wygląda tak samo, tylko jako
prostokąt na cały dzień („dd.mm · Dniówka”); wejściówka w trakcie zakupu nie ma paska i nie wchodzi do liczby wejściówek.

**Zaznaczanie pobytu:**

- pierwsze kliknięcie w wolny dzień wskazuje **dzień przyjazdu** — to już pobyt na jedną dobę;
- kliknięcie w późniejszy dzień wskazuje **dzień wyjazdu**;
- kliknięcie w zaznaczony dzień wyjazdu **przedłuża pobyt o dobę** (każde kolejne — o następną);
- kliknięcie we wcześniejszy dzień przesuwa przyjazd, kliknięcie w dzień przyjazdu zamyka zaznaczenie;
- zaznaczenie nigdy nie przechodzi przez zajętą dobę — zatrzymuje się przed nią. Dzień, którego
  popołudnie jest zajęte, może być tylko dniem wyjazdu.

Nad zaznaczeniem otwiera się okienko z dwiema akcjami: **Zarezerwuj…** i **Zablokuj…**. Zamyka je
ponowne kliknięcie, Esc, ✕ albo kliknięcie poza kalendarzem.

**Zarezerwuj…** otwiera krótki formularz „Rezerwacja stanowiska: …": dane wędkarza, liczba dób (nie
więcej, niż jest wolnych — najwyżej 30), skład i cena. Obok liczby dób widzisz przyjazd i wyjazd
z godzinami. **„Zapisz i otwórz pełny formularz →"** zapisuje rezerwację i przechodzi do jej pełnej
edycji, gdzie dodasz usługi, cenę uzgodnioną i resztę szczegółów.

**Zablokuj…** zakłada blokadę sprzedaży zaznaczonego stanowiska na zaznaczone doby. Jeśli na tych dobach
jest rezerwacja, trafisz na ekran decyzji (patrz [Blokady i ograniczenia](#13-blokady-i-ograniczenia)).

**Dniówki i wejściówki w kalendarzu.** Gdy łowisko sprzedaje dni (patrz [Sprzedaż i sezony](#4-sprzedaż-i-sezony)),
kalendarz zmienia się tak:

- **Dniówka** to prostokąt na całą komórkę dnia, bez ukośnych końców — zajmuje stanowisko w godzinach dnia. Doba,
  która zaczyna się albo kończy w tym dniu, jest wtedy zajęta, ale dzień przed i dzień po zostają wolne.
- W łowisku sprzedającym dniówki **pierwsze kliknięcie zaznacza cały dzień**, a okienko proponuje **„+ Dniówka…”**
  (z godzinami dnia i ceną za łowiącego, a gdy dniówki nie da się sprzedać — z powodem) i **„+ Doba…”** (najkrótszy
  pobyt, jaki można sprzedać od tego dnia). Kliknięcie w późniejszy dzień przechodzi w zwykłe zaznaczanie pobytu.
  Dzień, w którym zajęta jest tylko doba (np. przez dniówkę nazajutrz), da się zaznaczyć po samą dniówkę — okienko
  mówi wtedy, że doba jest zajęta.
- **Wiersz „Wejściówki”** nad siatką pokazuje, ile osób ma wejściówkę w każdym dniu. Kliknięcie liczby otwiera listę
  wejściówek tego dnia z danymi wędkarzy. Lista wymaga uprawnienia do rezerwacji — bez niego widzisz samą liczbę.
  Wejściówka nie zajmuje stanowiska, więc nie ma paska w siatce.
- **„+ Wejściówka”** nad siatką otwiera krótki formularz wejściówki, domyślnie na dziś. Przycisk jest widoczny tylko
  przy włączonej sprzedaży wejściówek.

Dniówki i wejściówki wpisujesz w panelu bez ograniczenia wyprzedzeniem sprzedaży — to ustawienie dotyczy wyłącznie
wędkarzy. Pozostałych reguł (okres sprzedaży, godzina graniczna, blokada) nie przekroczysz bez podania powodu.

Kliknięcie w pasek rezerwacji otwiera okienko z jej akcjami: szybka i pełna edycja, potwierdzenie,
płatność, anulacja (patrz [Rezerwacje](#15-rezerwacje)).

**Liczniki nad siatką** — przyjazdy dziś, wyjazdy dziś, niepotwierdzone (w tym wygasające w ciągu
24 godzin), do kontaktu — działają jak filtry: kliknięcie przygasza pozostałe paski (nie chowa ich, żeby
zajęta doba nie wyglądała na wolną), drugie kliknięcie zdejmuje filtr.

**Na telefonie** zamiast siatki widzisz pasek dni i listę wybranego dnia: przyjazdy, wyjazdy, kto jest
na łowisku i wolne stanowiska („wolne do 18.05 · maks. 4 doby"). Wolne stanowisko otwiera od dołu
arkusz: najpierw liczba dób i cena, potem dane wędkarza i zapis.

### Warstwa „Oferta"

Tu **niczego nie wypełniasz**. Warstwa pokazuje, **co wynika** z ustawień sprzedaży, reguł i cennika:
kiedy da się kupić pobyt, po jakiej cenie, a jeśli się nie da — dlaczego.

Siatka ma **wiersz na stanowisko** i **kolumnę na dobę**. Nad nią wybierasz sezon, okno (miesiąc
albo tydzień) oraz **skład, dla którego liczymy**: ilu łowiących, ile osób towarzyszących i jak
długi pobyt. Domyślnie widzisz **„ceny od"** — jeden łowiący i najkrótszy pobyt, jaki wolno kupić.

**Jak czytać komórkę.** Są trzy możliwości:

- **kwota wraz z liczbą dób** — tyle kosztuje pobyt rozpoczynający się tą dobą. ⚠️ Liczba dób jest
  tu istotna: 130,00 zł za jedną dobę i 520,00 zł za czterodobowy pakiet to nie są ceny tego samego;
- **„zacznij 03.06"** — tej doby **nie można zacząć**, bo leży w środku pakietu sprzedawanego
  w całości (weekend albo święto). Zacznij tam, gdzie wskazuje komórka;
- **powód odmowy** — na przykład „blokada", „poza sezonem", „brak stawki". Najedź kursorem, żeby
  zobaczyć pełne zdanie wraz ze wskazaniem: który zakres trzeba objąć albo ile stanowisk objęła
  blokada.

⚠️ **Cena tutaj bywa inna niż kwota wpisana w cenniku — i to jest poprawne.** Składają się na nią
stawka, wszystkie pasujące dopłaty oraz obniżka przedsprzedażowa, jeśli okno przedsprzedaży jest
akurat otwarte. Właśnie po to ten ekran istnieje: żebyś zobaczył **wynik**, a nie składniki.

**Bez pozwolenia / Posiadacz pozwolenia.** Przełącznik nad siatką pokazuje ceny (z opłatą rezerwacyjną) dla
wybranej grupy. W widoku „Bez pozwolenia" stanowiska wymagające pozwolenia mają w komórkach „dla posiadaczy",
a w widoku „Posiadacz pozwolenia" widzisz cenę po zniżce posiadacza.

**Usługi przy stanowisku.** Obok nazwy stanowiska widzisz plakietkę z liczbą jego usług, na przykład
„3 usługi". Gdy któraś jest w pokazywanym okresie niedostępna, plakietka zmienia kolor i dostaje
dopisek „1 niedostępna". Najedź na nią kursorem, żeby zobaczyć listę: nazwę, cenę z jednostką (albo
„bezpłatna"), czy jest obowiązkowa, liczbę egzemplarzy i — przy niedostępnej — dlaczego i od kiedy, na
przykład „wjazd pojazdem — ograniczenie od 01.06 do 30.06". Ceny w komórkach usług **nie obejmują**.

**Kalendarz pokazuje też bałagan w cenniku.** Gdy do jednej doby pasuje więcej niż jedna stawka,
przy kolumnie pojawia się ostrzeżenie z ich liczbą — wygrywa wtedy tańsza. Osobno wypisujemy
**stawki, które nie wygrywają nigdzie** w swoim okresie: taka stawka jest martwym wpisem, a Ty
prawdopodobnie myślisz, że coś nią ustawiłeś. Każdą opisujemy nazwą (jeśli ją ma), kwotą z walutą
i zakresem dat — po tym trafisz do właściwego wiersza w „Cenniku".

⚠️ **Dołożenie jednej osoby towarzyszącej potrafi przestawić całą siatkę w „brak ceny dla
towarzyszącej".** To nie usterka, tylko najszybsza diagnoza, jaką ten ekran daje: znaczy, że
w cenniku nie wpisałeś kwoty za osobę towarzyszącą. Wpisz tam 0,00, jeśli ma być za darmo.

## 8. Polityka zwrotu

Tu ustalasz, **ile wędkarz odzyska, gdy sam odwoła pobyt**. Polityka to lista progów: „co najmniej
N dni przed pobytem → X% zwrotu". Na przykład: 100% do 7 dni, 50% do 3 dni, a bliżej — nic.

- **Dni liczymy po datach**, w strefie czasowej łowiska: od dnia odwołania do dnia rozpoczęcia pierwszej
  doby pobytu. Godzina nie ma znaczenia. Przy progu „7 dni" i pobycie od 10.07 odwołanie do 03.07
  włącznie daje ten próg.
- **Odwołanie bliżej niż najbliższy próg nie daje zwrotu.** Jeśli chcesz zwracać coś do ostatniej
  chwili, dodaj próg „0 dni".
- **Odwołać można tylko przed rozpoczęciem pierwszej doby** — na przykład przed 15:00 w dniu przyjazdu.
- **Procent liczy się od całej zapłaconej kwoty**, razem z usługami dodatkowymi.
- Procent **nie może rosnąć** w miarę zbliżania się pobytu, a dwa progi nie mogą mieć tej samej
  liczby dni.
- **Gdy to Ty odwołujesz pobyt** (na przykład blokadą na sprzedany termin), wędkarz zawsze dostaje
  pełny zwrot — tego nie da się zmienić progami.

⚠️ **Brak progów to „polityka nieustawiona"**, a nie „bez zwrotu" ani „pełny zwrot" — ekran mówi
o tym wprost. Możesz ustawić politykę, która nigdy niczego nie zwraca; zobaczysz wtedy ostrzeżenie, że
takie postanowienie może być wobec konsumenta bezskuteczne (brzmienie tego ostrzeżenia czeka jeszcze
na weryfikację prawną). Zmiana progów działa od razu i dotyczy kolejnych zakupów.

**Dniówki i wejściówki mają osobne progi** — sekcja „Dniówki i wejściówki” na tym samym ekranie, widoczna, gdy łowisko
sprzedaje dni. Działają tak samo jak progi dób, z trzema różnicami:

- dni liczymy do **daty dnia**, na który kupiono dniówkę albo wejściówkę;
- odwołać można przed **początkiem godzin dnia** — tych z chwili zakupu, więc późniejsza zmiana godzin łowiska nie
  przesuwa tej granicy;
- ⚠️ **brak progów znaczy „bez zwrotu”**, a nie „polityka nieustawiona” — ekran mówi to wprost, a wędkarz widzi to
  przed zapłatą.

Progi zamrażają się w chwili zakupu, tak samo jak przy dobach.

## 9. Stanowiska

Lista miejsc, które sprzedajesz. Przy każdym podajesz nazwę, stan („w sprzedaży" albo „wycofane"),
pojemność — ilu wędkarzy może na nim łowić i ile osób może na nim przebywać łącznie — oraz opis
i cechy, po których wędkarz wybiera miejsce (na przykład pomost, wjazd samochodem czy odległość do
parkingu).

Na tym samym formularzu przypisujesz stanowisko do grup i do usług dodatkowych oraz ustawiasz **„Rezerwacja wymaga
pozwolenia"**: wybierasz rodzaje pozwoleń, których posiadacz może to stanowisko zarezerwować (puste pole = każdy).
Ten sam wymóg ustawisz wielu stanowiskom naraz działaniami **Wymagaj pozwolenia** i **Zdejmij wymóg pozwolenia**
na liście stanowisk; kolumna listy pokazuje, które stanowiska go mają. ⚠️ Pozwolenia na nowy sezon to nowe rodzaje —
po ich dodaniu dopisz je do wymogu na stanowiskach. Jeśli tę samą cechę chcesz ustawić wielu miejscom naraz, zaznacz je na liście i użyj
działania **Ustaw cechę** — przed zapisem zobaczysz, ilu stanowisk dotyczy.

**Dniówki na wybranych stanowiskach.** Gdy łowisko sprzedaje dniówki tylko na części stanowisk
([Sprzedaż i sezony](#4-sprzedaż-i-sezony)), wyznaczasz je polem **Sprzedawaj tu dniówki** w formularzu stanowiska albo
wielu naraz działaniami **Sprzedawaj dniówki** i **Nie sprzedawaj dniówek** na liście; kolumna „Dniówki" pokazuje,
które stanowiska są wyznaczone. Wyznaczenie ma znaczenie tylko przy włączonym przełączniku „Dniówki tylko na wybranych
stanowiskach" — przy wyłączonym zostaje zapamiętane.

Sekcja z cechami pojawia się dopiero wtedy, gdy administrator dopisał do słownika choć jedną cechę
(patrz [Cechy stanowisk](#19-cechy-stanowisk)).

## 10. Grupy stanowisk

Grupa to nazwana etykieta, którą łączysz stanowiska mające ze sobą coś wspólnego — brzeg, dojazd,
część obiektu. W opisie grupy mieści się wszystko, czego nie da się zapisać pojedynczą cechą: jak się
dojeżdża, gdzie stoi szlaban, czym różni się ten fragment łowiska.

Stanowisko może należeć do kilku grup naraz, a grupy nie nadają stanowiskom żadnych właściwości —
służą do opisu i do szybkiego wskazywania większej liczby miejsc. Z poziomu grupy możesz też ustawić
cechę wszystkim jej stanowiskom naraz albo przypiąć czy odpiąć im usługę. Grupa niczego przy tym nie
zapamiętuje: stanowisko dodane do grupy później tej cechy ani usługi nie dostaje.

## 11. Usługi dodatkowe

Wszystko, co wędkarz **dokupuje** do pobytu: łódka, hamak, postawienie przyczepy, pellet, drewno. Przy
każdej usłudze podajesz nazwę, opis, cenę, **jednostkę rozliczenia**, liczbę egzemplarzy, **gdzie jest
dostępna** i to, czy jest aktywna.

**Jednostka rozliczenia** mówi, jak liczy się cena:

- **za dobę** — cena × liczba dób pobytu × liczba egzemplarzy. Tak rozliczasz wypożyczenia i to,
  co stoi przez cały pobyt: łódkę, hamak, postawienie przyczepy, wywózkę pontonem;
- **za pobyt** — cena × liczba egzemplarzy, bez względu na długość pobytu. Tak rozliczasz towar:
  pellet, lód, drewno.

Opłaty za każde użycie (na przykład prysznic płatny za wejście) nie da się sprzedać z góry, bo wędkarz
nie wie, ile razy skorzysta — pobierasz ją na miejscu i opisujesz w treści oferty łowiska.

**Usługa może być bezpłatna.** Wpisz cenę 0,00 — w tabeli zobaczysz „bezpłatna". Ma to sens, gdy usługa
niczego nie kosztuje, ale chcesz wiedzieć, kto z niej korzysta, albo ma ograniczoną liczbę miejsc
(na przykład postawienie przyczepy).

**Liczba egzemplarzy** to liczba sztuk dostępnych **w każdej dobie**. Łódka wzięta na pobyt jest zajęta
w każdej jego dobie. Zostaw pole puste, jeśli usługa nie ma limitu — tak zwykle jest z towarem.

**Gdzie usługa jest dostępna** ustawiasz w polu **„Dostępna na"**:

- **całe łowisko** — usługa jest na każdym stanowisku, także na tych, które dodasz później. Taka
  usługa nie może być obowiązkowa;
- **wybrane stanowiska** — usługa jest tylko tam, gdzie ją przypniesz: na formularzu stanowiska albo
  działaniem **Przypnij usługę** (niżej). ⚠️ Dopóki nie przypniesz jej nigdzie, **nie jest dostępna
  nigdzie** — formularz i lista usług Cię o tym ostrzegą.

⚠️ **Zmiana na „całe łowisko" odpina usługę od wszystkich stanowisk**, razem z oznaczeniem
„obowiązkowa". Formularz poprosi o potwierdzenie i poda, ilu stanowisk to dotyczy. Jeśli potem wrócisz
do „wybranych stanowisk", zaczynasz od pustej listy.

**Wymagane cechy stanowiska.** Usługę możesz powiązać z cechami typu „tak/nie" — na przykład przyczepę
z „wjazdem pojazdem". Usługa jest wtedy niedostępna na stanowisku, któremu tej cechy brakuje: jest
ustawiona na „nie", **nie jest w ogóle wypełniona** albo ograniczenie ją zawiesza. W tym ostatnim
przypadku usługa znika tylko na czas ograniczenia. Nieaktywna usługa nie jest dostępna nigdzie, ale
jej ustawienia i przypięcia zostają.

**Usługa wymagająca pozwolenia.** W formularzu usługi możesz wskazać pozwolenia — wtedy usługę wybierze
wyłącznie posiadacz jednego z nich. Wędkarz bez pozwolenia jej nie dostanie, a Ty możesz dodać ją do jego
rezerwacji jako wyjątek z powodem. Usługa wymagająca pozwolenia nie może być obowiązkowa na stanowisku. Gdy żadne
wskazane pozwolenie nie obejmuje już łowiska, formularz i lista usług ostrzegą o nieaktualnym wymogu.

**Przypnij usługę / Odepnij usługę.** Zaznacz stanowiska na liście i wybierz usługę — zostanie
przypięta do każdego z nich (możesz od razu oznaczyć ją jako obowiązkową) albo od nich odpięta. Inne
usługi tych stanowisk zostają bez zmian. To samo działanie znajdziesz przy każdej grupie stanowisk —
obejmuje wtedy stanowiska należące do grupy w chwili kliknięcia. Po przypięciu zobaczysz ostrzeżenie,
jeśli na części stanowisk brakuje wymaganej cechy.

## 12. Pozwolenia długoterminowe

Zakładka opisuje **rodzaje** pozwoleń, które sprzedajesz — na przykład „Sezon 2027". Przy rodzaju podajesz nazwę,
**sezon** (od–do, wymagany), cenę, limit sprzedaży (puste = bez limitu), opcjonalny opis i to, czy rodzaj jest
aktywny. Przełącznik **„Pozwolenie dla dziecka"** oznacza rodzaj dla dzieci — kupuje go opiekun, który sam musi mieć
własne ważne pozwolenie.

**Kilka łowisk na jednym pozwoleniu.** Jeśli prowadzisz więcej niż jedno łowisko, przełącznik **„Obejmuje wiele
łowisk"** pozwala wskazać, gdzie pozwolenie obowiązuje. Taki rodzaj widzisz i edytujesz z każdego z tych łowisk.

**Limity rezerwacji.** Opcjonalnie: najwyżej **N aktywnych rezerwacji naraz** i najwyżej **X dób w miesiącu
kalendarzowym** — liczone łącznie we wszystkich łowiskach pozwolenia. Lista rodzajów pokazuje sprzedane wobec
limitu, limity rezerwacji i liczbę stanowisk wymagających danego pozwolenia.

**Wpływ na dniówki.** Przy rodzaju wybierasz, jak pozwolenie zmienia cenę **dniówki i wejściówki** w każdym łowisku,
które obejmuje: **brak** (posiadacz płaci pełną cenę — wartość domyślna), **tylko opłata rezerwacyjna** albo **bez
opłat**. Przy wejściówce, która nie ma opłaty rezerwacyjnej, „tylko opłata rezerwacyjna" oznacza 0 zł za łowiącego.
Cena dla posiadaczy z [Cennika](#6-cennik) dotyczy tylko dób — dni liczą ulgę wyłącznie według tej opcji. Dniówki
i wejściówki **nie liczą się** do limitów rezerwacji pozwolenia.

Co daje pozwolenie: cenę posiadacza (patrz [Cennik](#6-cennik)), ulgę w dniówkach i wejściówkach oraz dostęp do
stanowisk i usług wymagających pozwolenia (patrz [Stanowiska](#9-stanowiska) i [Usługi dodatkowe](#11-usługi-dodatkowe)).
⚠️ Daje to wszystko **tylko pozwolenie aktywne i opłacone** — „płatne na miejscu” liczy się jak opłacone. Pozwolenie
nieopłacone albo czekające na potwierdzenie niczego nie daje, choć zajmuje miejsce w limicie sprzedaży.

### Pozwolenia wędkarzy

Zakładka **Pozwolenia wędkarzy** (grupa „Obsługa” w menu łowiska) to lista pozwoleń **sprzedanych** konkretnym osobom: tych, które
wpisujesz sam (sprzedane poza systemem), i tych, które wędkarz kupił online w portalu (patrz
[Sprzedaż online](#sprzedaż-online)).

- **Dodaj pozwolenie** — wybierasz rodzaj, wędkarza (istniejącego albo nowego), przy pozwoleniu dla dziecka jego imię
  i nazwisko, a opcjonalnie numer z papierowego pozwolenia i cenę uzgodnioną z powodem. Bez numeru system nada go
  sam, jako „rok/kolejny". System pilnuje limitu sprzedaży, sezonu i zasady **jedno pozwolenie danego rodzaju na
  osobę** (każde dziecko liczy się osobno).
- **Mail do wędkarza.** Wędkarz z adresem e-mail dostaje wiadomość: prośbę o potwierdzenie (gdy łowisko wymaga
  potwierdzeń) albo samo powiadomienie. W mailu ma też link **„Zrezygnuj / to nie ja"** — zrezygnować może tylko
  przed początkiem ważności pozwolenia. Jedno kliknięcie „Potwierdź" potwierdza naraz jego oczekujące rezerwacje
  i pozwolenia w Twoim łowisku. ⚠️ Z pozwolenia, na którym są aktywne rezerwacje, wędkarz **nie zrezygnuje** — ani
  z maila, ani z konta; dostaje wyjaśnienie i prośbę o kontakt z łowiskiem.
- **Numer karty i zdjęcie.** Jeśli łowisko wymaga numeru karty wędkarskiej, formularz podpowiada numer z konta wędkarza;
  brak numeru nie blokuje wpisu. Przy pozwoleniu zapisuje się **kopia** numeru (i zdjęcia, jeśli wędkarz je udostępnił) —
  akcja **„Dane posiadacza”** w wierszu ją pokazuje, a **„Popraw numer karty”** poprawia numer w kopii (z wpisem
  w historii). Zmiana zdjęcia w koncie wędkarza nie zmienia kopii.
- **Limit sprzedaży** w formularzu pokazuje „N sprzedanych + M w zakupie online” — pozwolenia w czyimś koszyku też
  zajmują limit, dopóki trwa blokada.
- **Płatność.** Każde pozwolenie ma status płatności: **nieopłacone**, **opłacone**, **płatne na miejscu** albo
  **do zwrotu**. Przy wpisie ustawiasz go polem **„Płatność”** (domyślnie „nieopłacone”), a później akcjami
  **„Oznacz jako opłacone”** (także dla wielu pozwoleń naraz z listy) i **„Płatność…”**. Na liście płatność widać pod
  statusem, a filtr płatności pokazuje wybrane. ⚠️ **Uprawnienia daje dopiero pozwolenie opłacone** albo płatne na
  miejscu — wędkarz z nieopłaconym dostaje przy stanowiskach, usługach i w zakupie online komunikat „Pozwolenie nie
  jest opłacone — opłać je w łowisku, żeby korzystać z uprawnień”, a formularz rezerwacji pokazuje pozwolenie jako
  nieopłacone. Opłacenie pozwolenia czekającego na potwierdzenie od razu je potwierdza. Pozwolenie kupione online
  jest opłacone i jego płatności nie zmienisz.
- **Potwierdź, Anuluj.** Pozwolenie możesz potwierdzić ręcznie. **Anuluj…** to jedna akcja dla obu sytuacji: anulacja
  nieopłaconego po prostu je anuluje, a anulacja opłaconego (albo płatnego na miejscu) ustawia płatność **„Do zwrotu”**
  i dodaje pozwolenie do [Do kontaktu](#do-kontaktu) — okno akcji mówi z góry, który przypadek zachodzi. Pieniądze
  oddajesz poza systemem i zamykasz sprawę przyciskiem „Oznacz jako załatwione”. Anulować można tylko przed
  początkiem ważności; później pozwolenie jest tylko do odczytu. Rezygnacja wędkarza działa jak anulacja i zawsze
  trafia do „Do kontaktu”.
- ⚠️ **Anulowanie pozwolenia opiekuna anuluje też pozwolenia jego dzieci**, chyba że opiekun ma inne własne
  pozwolenie. Okno akcji wypisuje dzieci, których to dotyczy; wędkarz widzi to samo na stronie rezygnacji.
- **Rezerwacje na pozwoleniu** zostają po jego anulowaniu ze swoimi warunkami — okno akcji je wymienia, a jeśli trzeba,
  anulujesz je ręcznie.

Pozwolenie obejmujące kilka łowisk widać przy wędkarzu w każdym z nich, razem z płatnością.

## 13. Blokady i ograniczenia

Tutaj wyłączasz coś na określony czas: zawody, zarybianie, remont, decyzja urzędu. Wpis ma dwa możliwe
skutki — albo **blokuje sprzedaż** wskazanych stanowisk, albo **zawiesza jedną cechę** (na przykład
wjazd samochodem), nie zmieniając jej na stałe. Po upływie terminu wszystko wraca samo.

Wybierasz daty, wpisujesz powód i decydujesz, czy wędkarz go zobaczy. ⚠️ Daty to **pierwsza
i ostatnia doba** blokady — tak jak w rezerwacji, a nie dni od północy do północy. Blokada „od 20.05 do
21.05" przy dobie 15:00–15:00 trwa od 20.05 15:00 do 22.05 15:00; pod polami widzisz ten wyliczony okres.
Dzięki temu gość, który wyjeżdża 20.05 o 15:00, nie koliduje z blokadą od 20.05. Data końcowa może zostać
pusta, czyli „do odwołania". Zbiór stanowisk wskazujesz dowolnie — całe łowisko, grupa, stanowiska z daną
cechą albo ręczne zaznaczenie — a po przeliczeniu listy możesz ją jeszcze poprawić. Zapisana lista już
się nie zmienia: stanowisko założone później nie wejdzie do istniejącego wpisu, o czym system ostrzeże
przy jego zakładaniu.

Skutek „zawieszenie cechy" i kryterium „stanowiska z cechą" widać tylko wtedy, gdy w słowniku jest
choć jedna cecha typu **tak/nie** — tylko taka da się zawiesić. Przy pustym słowniku obie opcje są
ukryte, bo nie miałyby czego dotyczyć.

**Blokada na termin z rezerwacjami.** Jeśli blokada (albo wycofanie stanowiska ze sprzedaży) obejmuje
rezerwacje, które jeszcze się nie zaczęły, zmiana **nie zapisuje się od razu**. Trafiasz na ekran decyzji
z listą tych rezerwacji i przy każdej wybierasz: **anuluj** (wędkarz dostaje pełny zwrot i maila z Twoim
komunikatem — wspólnym albo osobnym dla każdego) albo **zostaw** (rezerwacja zostaje i jest widoczna
w kalendarzu na zablokowanej dobie). Blokada i wszystkie decyzje zapisują się razem. Pobyty, które już
trwają, nie trafiają na listę i blokada ich nie rusza. Przy zawieszeniu cechy ekran tylko informuje,
których rezerwacji to dotyczy. Stanowiska z przyszłymi rezerwacjami nie da się usunąć — najpierw je
wycofaj (przejdziesz przez ekran decyzji) albo anuluj rezerwacje.

**Jak blokadę widać.** W kalendarzu panelu blokada jest szarym, kreskowanym paskiem z powodem, w tym
samym ukośnym kształcie co rezerwacja. W portalu wędkarz widzi ją zawsze tym samym kształtem — jako
kreskowany pasek z powodem, jeśli zdecydowałeś, że powód ma być widoczny, a inaczej z napisem
„niedostępne".

## 14. Dokumenty

Tu prowadzisz **regulamin** i **politykę prywatności** łowiska — każdy w osobnej zakładce. Stroną
umowy z wędkarzem jest łowisko, więc **za treść obu dokumentów odpowiadasz Ty**; system niczego do
nich nie dopisuje i nie sprawdza, czy zgadzają się z ustawieniami łowiska.

Każdy dokument ma **wersje**. Wersja to tytuł, treść i **data wejścia w życie**. Obowiązuje ta, która
weszła w życie najpóźniej — od północy w dniu wejścia w życie. Wędkarza wiąże wersja obowiązująca
**w chwili zakupu**, a nie w dniu pobytu. Na liście przy każdej wersji widać, czy jest
**obowiązująca**, **zaplanowana** czy **archiwalna**. Jeśli łowisko nie ma obowiązującego regulaminu,
zobaczysz nad listą samą informację o tym.

**Nowa wersja.** Kliknij **Nowa wersja** i wybierz, od czego zaczynasz: od kopii istniejącej wersji
(domyślnie obowiązującej) albo od dowolnego szablonu przygotowanego przez zespół Fisherya. Kopię możesz też
zrobić z listy, z dowolnej wersji — także archiwalnej. Data wejścia w życie podpowiada się na dziś
plus 14 dni; może być najwcześniej **jutrzejsza**, a dwie wersje jednego dokumentu nie mogą wchodzić
w życie tego samego dnia.

⚠️ **Od dnia wejścia w życie wersji nie da się już zmienić ani usunąć** — ani tytułu, ani treści,
ani daty. Poprawiasz ją, tworząc nową wersję. Wersję zaplanowaną możesz swobodnie edytować i usunąć
aż do dnia jej wejścia w życie. Przy każdej wersji — także obowiązującej — zmienisz natomiast zawsze
dwa przełączniki: **„wymagany przy zakupie"** i **„wymagany przy połączeniu konta"**. Ten drugi znaczy,
że wędkarz akceptuje dokument, kiedy łączy swoje konto Fisherya z Twoim łowiskiem (patrz
[Rezerwacje](#15-rezerwacje)).

Wersja ma też **rodzaj zmiany** (redakcyjna, do wiadomości albo wymagająca ponownej akceptacji)
i **datę ogłoszenia** — obie zamrażają się razem z treścią. Powiadomienia i ponowna akceptacja
na ich podstawie powstaną w kolejnych etapach.

**Podgląd szablonu** otwiera się w nowej karcie — możesz tam zaznaczyć fragment dowolnego szablonu
i skopiować go do swojej wersji (Ctrl+C, Ctrl+V). Szablon regulaminu jest roboczy i czeka na
weryfikację prawną; szablonu polityki prywatności jeszcze nie ma.

## 15. Rezerwacje

Rezerwację zakładasz najczęściej z [Kalendarza](#7-kalendarz) (zaznaczenie → **Zarezerwuj…**) albo
przyciskiem **Nowa rezerwacja**, który otwiera pełny formularz. Zakładka **Rezerwacje** (grupa „Obsługa” w menu
łowiska) zbiera wszystkie pobyty w dwóch zakładkach: **Bieżące i nadchodzące**
(domyślna) i **Wszystkie**. Plakietka przy pozycji menu liczy rezerwacje, którym termin potwierdzenia mija
w ciągu 24 godzin. Rezerwacje do kontaktu są na osobnej zakładce [Do kontaktu](#do-kontaktu).

**Pełny formularz** zbiera stanowisko, termin, skład (łowiący i osoby towarzyszące), dane wędkarza,
usługi dodatkowe i notatkę. Na bieżąco pokazuje cenę z rozbiciem — tę samą, którą zapłaciłby wędkarz
w portalu.

**Typ rezerwacji.** W łowisku sprzedającym dni formularz zaczyna się od pola **„Typ rezerwacji”**: **doba** (pobyt),
**dniówka** albo **wejściówka** — widzisz tylko typy, które łowisko sprzedaje. Dniówka i wejściówka to jeden dzień
w godzinach dnia łowiska: zamiast przyjazdu i liczby dób wybierasz dzień, a usług dodatkowych nie ma. Wejściówka nie
wymaga stanowiska. „Pełny formularz” otwarty z kalendarza ma już wybrany typ.

- **Wyjątek od reguł.** Gdy termin łamie regułę sprzedaży, leży na blokadzie albo stanowisko jest
  wycofane, formularz pokaże, co jest naruszone, i poprosi o **powód** — z nim rezerwacja przejdzie.
  Powód zapisuje się razem z Twoim nazwiskiem i godziną. Zajętego terminu nie da się zarezerwować
  w żaden sposób.
- **Cena uzgodniona** zastępuje cenę z cennika, na przykład gdy cennik nie ma stawki na tę dobę.
- **Usługa niedostępna** na tym stanowisku albo w tym terminie jest oznaczona ostrzeżeniem; możesz ją
  dodać jako wyjątek z powodem. Gdy brakuje wolnych egzemplarzy (np. wszystkie łódki zajęte), zapis
  się nie uda.
- **Pozwolenie wędkarza.** Formularz sam rozpoznaje, czy wędkarz ma ważne i opłacone pozwolenie obejmujące łowisko
  i cały pobyt. Jeśli tak, pokazuje je razem z limitem, który zostanie po tej rezerwacji, a cena liczy się jak dla
  posiadacza. Pozwolenie nieopłacone formularz pokazuje jako nieopłacone — nie daje ono ceny posiadacza. Stanowisko
  albo usługa wymagające pozwolenia przyjmą wędkarza bez pozwolenia (albo po wyczerpaniu limitu) tylko jako wyjątek
  z powodem. Zmiana samej ceny uzgodnionej zostawia pozwolenie i cenę z chwili zapisu; zmiana terminu, stanowiska
  albo składu dobiera pozwolenie od nowa. Przy dniówce i wejściówce formularz wybiera pozwolenie najkorzystniejsze
  dla wędkarza, a dni nie zużywają limitów rezerwacji pozwolenia.
- **Warunki są zamrożone.** Rezerwacja pamięta cenę, opłatę rezerwacyjną, użyte pozwolenie, politykę zwrotu, wersje
  dokumentów i dane kontaktowe z chwili zapisu. Późniejsza zmiana cennika czy regulaminu jej nie zmienia.

**Wędkarz z innego łowiska.** Jeśli prowadzisz kilka łowisk, przy rezerwacji (i przy wpisie pozwolenia) możesz
wybrać wędkarza znanego innemu Twojemu łowisku. Widzisz jego dane kontaktowe i nazwę tamtego łowiska, ale bez
notatek, rezerwacji i pozwoleń stamtąd. Pierwszy zapis dodaje go jako wędkarza tego łowiska, z prośbą
o potwierdzenie i Twoimi dokumentami.

**Lista rezerwacji** jest zwarta: pod nazwiskiem widzisz telefon i to, czy dane są wpisane ręcznie, czy pochodzą z potwierdzonego
konta, pod statusem — płatność. Kolumna **„Typ”** (z filtrem) mówi, czy to doba, dniówka czy wejściówka; wejściówka
ma w kolumnie stanowiska „—”. Filtr **posiadaczy pozwoleń** pokazuje rezerwacje zapisane na pozwolenie, a pasek takiej
rezerwacji w kalendarzu jest oznaczony. Akcje (podgląd, edycja, potwierdzenie, płatność, anulacja) są w menu **⋮** na początku
wiersza (we wszystkich tabelach panelu przyciski akcji stoją po lewej stronie), a kliknięcie wiersza otwiera szczegóły.

**Szczegóły rezerwacji** pokazują zamrożone warunki i historię zmian. Edytujesz ją na dwa sposoby:
**Szybka edycja** (okienko z krótkim formularzem) albo **Pełna edycja** (strona z pełnym formularzem).
Zmiana samego kontaktu czy notatki niczego innego nie rusza; zmiana terminu, stanowiska, składu, usług
albo ceny wymaga podania powodu i przelicza cenę. ⚠️ **Dniówki i wejściówki nie edytujesz** — „Szybka edycja” zmienia
w nich tylko uwagi wewnętrzne, a „Pełnej edycji” nie ma. Żeby zmienić termin, anuluj rezerwację i wpisz nową.

**Potwierdzenie.** Jeśli łowisko wymaga potwierdzania (patrz [Sprzedaż i sezony](#4-sprzedaż-i-sezony)),
nowa rezerwacja jest **niepotwierdzona** do czasu, aż:

- wędkarz kliknie **„Potwierdź rezerwację"** w mailu, który dostaje po zapisie rezerwacji z adresem
  e-mail — do tego nie potrzebuje konta; wędkarz z kontem połączonym z łowiskiem może też kliknąć **„Potwierdź”**
  w „Moich rezerwacjach” w portalu (w historii widzisz wtedy „Konto wędkarza” jako źródło potwierdzenia);
- Ty klikniesz **Potwierdź** (na przykład po rozmowie telefonicznej);
- oznaczysz ją jako opłaconą — **opłacona rezerwacja jest zawsze potwierdzona**, tak samo jak rezerwacja
  opłacona przez wędkarza online.

Niepotwierdzona rezerwacja wygasa po upływie okna, najpóźniej w chwili rozpoczęcia pobytu, a wędkarz
z adresem e-mail dostaje o tym maila. Rezerwacja wpisana na termin, który już się zaczął — na przykład dniówka na dziś
wpisana o 9:00 — jest potwierdzona od razu, bo nie miałaby kiedy czekać. Dniówki i wejściówki potwierdza się tak samo
jak doby, w tym samym oknie. Maile o dniówce i wejściówce podają typ rezerwacji i termin z godzinami dnia.

**Wędkarz i jego konto.** Po zapisie rezerwacji z adresem e-mail zawsze widzisz ten sam komunikat
o wysłaniu prośby o potwierdzenie — panel nie zdradza, czy ten adres ma konto w portalu. Kliknięcie
„Potwierdź rezerwację" potwierdza oczekujące rezerwacje wędkarza w Twoim łowisku i niczego więcej nie
zmienia. Potem wędkarz może — ale nie musi — **połączyć konto** z łowiskiem: jeśli ma konto Fisherya
na ten adres, musi się na nie zalogować; jeśli nie ma, zakłada je (hasłem albo przez Google) na adres
z rezerwacji. Przy połączeniu akceptuje Twoje dokumenty oznaczone jako „wymagany przy połączeniu
konta". Link z maila działa do połączenia przez 14 dni.

Pod nazwiskiem wędkarza (na liście — ikona i podpis), w szczegółach i w okienku w kalendarzu widzisz, czy dane są
**wpisane ręcznie** (to, co wpisałeś), czy **potwierdzone konto** — wtedy widzisz dane z konta wędkarza. To
informacja niezależna od statusu rezerwacji: rezerwacja może być potwierdzona, a wędkarz bez konta.
W tym samym mailu wędkarz może
**zrezygnować** (anuluje rezerwację ze zwrotem według polityki zwrotu; tak samo działa „Zrezygnuj” w „Moich
rezerwacjach” w portalu) albo kliknąć **„To nie ja"** —
rezerwacja zostaje, ale trafia do kontaktu, żebyś sprawdził adres. Ty nigdy nie zmieniasz danych konta
wędkarza; zmieniasz tylko dane, które podałeś łowisku.

Wędkarz, który ma już konto na ten adres, może też połączyć się z łowiskiem **z poziomu swojego konta** (propozycja
w „Moich rezerwacjach”, patrz [Wprowadzenie](#1-wprowadzenie)) — skutek jest taki sam jak po linku z maila, tylko
numer telefonu, który wpisałeś, nie przechodzi do jego profilu. Jeśli kliknie **„To nie moje”**, dostajesz maila,
jego aktywne rezerwacje i pozwolenia trafiają do „Do kontaktu”, a na zakładce „Wędkarze” ma stan **„Odrzucone przez
właściciela adresu”** (osobna opcja filtra). Stan znika, gdy poprawisz adres e-mail albo wpiszesz mu kolejną
rezerwację lub pozwolenie — wtedy wędkarz dostaje zwykłą prośbę o potwierdzenie.

**Wędkarze łowiska.** Zakładka **Wędkarze** (grupa „Obsługa” w menu łowiska) pokazuje wszystkich
wędkarzy, dla których założono rezerwację w Twoim łowisku: imię i nazwisko, e-mail i telefon, informację, czy to
**wpisane ręcznie** (to, co podałeś łowisku), czy **potwierdzone konto**, liczbę aktywnych rezerwacji i najbliższy pobyt. Lista jest
domyślnie posortowana od tych, którzy przyjadą najwcześniej. Szukasz po imieniu i nazwisku, e-mailu albo telefonie
(dla wędkarza z kontem szukasz po danych z konta, bo te widzisz) i filtrujesz po stanie danych, po tym, czy ma
nadchodzącą rezerwację, oraz po „Do kontaktu". Akcja **Podgląd** otwiera panel z danymi wędkarza i pełną historią
jego rezerwacji w tym łowisku, także anulowanych i wygasłych; numer rezerwacji prowadzi do jej szczegółów.
Podgląd pokazuje też pozwolenia wędkarza oraz jego **dane dodatkowe** (numer karty, zdjęcie) — tylko te, których
wymaga łowisko i które wędkarz udostępnił; pole wymagane, a nieudostępnione, ma napis „nie udostępniono”. Zakładka
służy tylko do oglądania — danych wędkarza nie zmieniasz tutaj.

Druga zakładka, **Z innych łowisk właściciela**, pokazuje wędkarzy Twoich pozostałych łowisk, których to łowisko
jeszcze nie zna. Akcja **Dodaj do łowiska** dopisuje wędkarza z danymi kontaktowymi z listy; notatki i historia
zostają w tamtym łowisku.

**Płatność** ustawiasz akcją **Oznacz jako opłaconą** albo zmianą statusu płatności — także dla wielu
rezerwacji naraz z listy.

**Anulacja.** Przy anulacji wybierasz zwrot według polityki zwrotu albo inny, z powodem. Dniówka i wejściówka liczą
zwrot z [osobnych progów dla dni](#8-polityka-zwrotu). Anulacja
pobytu, który już trwa, wymaga dodatkowego potwierdzenia, a akcja zbiorcza takie pobyty pomija.
Anulacja i wygaśnięcie zwalniają termin, a rezerwacja zostaje w historii. Wędkarz z adresem dostaje
maila.

### Sprzedaż online

Wędkarz z kontem w portalu może sam kupić **rezerwację stanowiska**, **dniówkę**, **wejściówkę** i **pozwolenie**
(zakładka **„Pozwolenia”** na stronie łowiska; w „Cenniku” jest do niej odsyłacz).

**Jak wędkarz rezerwuje stanowisko.** W kalendarzu strony łowiska zaznacza pobyt tak samo, jak Ty w swoim
kalendarzu: klika dzień przyjazdu, potem dzień wyjazdu w tym samym wierszu — także w kolejnym tygodniu. Pierwsze
kliknięcie zaznacza od razu najkrótszy pobyt, jaki sprzedajesz od tego dnia (np. cały pakiet weekendowy); kliknięcie
dnia wyjazdu dokłada dobę, a zaznaczenie nie przejdzie przez termin zajęty, zablokowany ani poza sezonem. Przy
zaznaczeniu wędkarz widzi **przyjazd i wyjazd z godzinami Twojej doby**, cenę całego pobytu z rozbiciem i przycisk
**„Rezerwuj”** (na telefonie — w pasku u dołu ekranu). Po najechaniu na pojedynczy dzień nie ma już osobnej
podpowiedzi z ceną. Na następnej stronie może jeszcze zmienić daty przyjazdu i wyjazdu, liczbę osób i usługi — cena
przelicza się od razu.

**Jak wędkarz kupuje dniówkę i wejściówkę.** W łowisku sprzedającym dniówki pierwsze kliknięcie w kalendarzu strony
łowiska zaznacza cały dzień, a okienko proponuje **„Kup dniówkę”** i **„Zarezerwuj dobę”**, każde z ceną; gdy dniówki
nie da się kupić, przycisk jest wyłączony i podaje powód. Wejściówkę kupuje się przyciskiem **„Kup wejściówkę”** nad
kalendarzem (na telefonie — nad listą stanowisk): wędkarz wybiera dzień z tych, w których wejściówki są w sprzedaży,
liczbę osób i widzi cenę. Na stronie zakupu wybiera jeszcze pozwolenie, a cena przelicza się na żywo. Wędkarza wiąże
wyprzedzenie sprzedaży i godzina graniczna zakupu na dziś. Dniówka w trakcie zakupu blokuje stanowisko na godziny dnia.
⚠️ Wejściówka **nie gwarantuje miejsca** — strona mówi to wędkarzowi wprost — i wchodzi do liczby wejściówek dopiero po
zapłacie. Przed zapłatą wędkarz widzi progi zwrotu dla dni, a przy ich braku informację, że zwrotu nie będzie.

Na podsumowaniu, w potwierdzeniu, w obu mailach i w „Moich rezerwacjach” pobyt jest opisany z godzinami, np.
„śr 13.05.2026 od 15:00 → pt 15.05.2026 do 15:00 · 2 doby”. To godziny **z chwili zakupu** — jeśli później zmienisz
godziny doby, kupione pobyty zostają przy swoich.

W jednym zamówieniu jest najwyżej jedna rezerwacja i dowolne pozwolenia — własne i dzieci. Wędkarz bez
pozwolenia może je kupić razem z rezerwacją i od razu dostaje cenę posiadacza. Zakup online działa w łowisku, które
jest **opublikowane** i ma przypisaną firmę; osobnego przełącznika nie ma. Rodzaj pozwolenia bez ceny nie jest
sprzedawany online — wpisujesz go tylko sam.

⚠️ Ustawienie **„Pokazuj zajęte doby w portalu”** nie jest warunkiem sprzedaży — decyduje tylko o tym, czy wędkarz
widzi zajęte doby. Gdy jest wyłączone, kalendarz i ekran rezerwacji nie zdradzają zajętości, a zajęty termin odrzuca
dopiero przejście do podsumowania, komunikatem „Ten termin nie jest dostępny”. To samo dotyczy usług z limitem
egzemplarzy: wędkarz widzi wtedy limit, a nie to, ile zostało w wybranych dobach. Portal zna wyłącznie rezerwacje
wpisane do systemu: termin sprzedany telefonicznie i niewpisany zostanie sprzedany online drugi raz.

Jak to przebiega: wędkarz wybiera pobyt albo pozwolenie, loguje się, na **podsumowaniu** uzupełnia brakujące dane
(telefon, dane wymagane przez łowisko), akceptuje Twoje dokumenty i płaci. Od wejścia na podsumowanie system trzyma
dla niego doby i usługi (pasek „Zakup online w toku” w kalendarzu). Po opłaceniu:

- rezerwacja i pozwolenie powstają od razu jako **potwierdzone i opłacone**, z ceną z chwili zamówienia;
- wędkarz staje się wędkarzem Twojego łowiska z połączonym kontem; jeśli miałeś go już wpisanego na ten adres, system
  łączy go z istniejącym wpisem (bez dublowania);
- wędkarz dostaje jednego maila z całym zamówieniem, a Ty maila „opłacone zamówienie” na adres z sekcji „Kontakt”.

**Jak rozpoznać sprzedaż online.** Na listach rezerwacji i pozwoleń stoi **„🛒 online · numer zamówienia”**, pasek
w kalendarzu ma ikonę 🛒, a filtr **„Źródło”** (łowisko / admin / online) pokazuje tylko wybrane. Szczegóły rezerwacji
mają sekcję **„Zakup online”** z numerem zamówienia i płatnością.

⚠️ **Czego nie zrobisz z zakupem online (wersja demonstracyjna):** nie anulujesz go i nie zwrócisz pieniędzy — także
pośrednio, anulując pozwolenie opiekuna, od którego zależy opłacone online pozwolenie dziecka. Nie zmienisz terminu,
stanowiska, obsady ani usług — zamiast „Szybkiej edycji” jest **„Notatka wewnętrzna”**. Statusu płatności nie
zmieniasz ręcznie (akcja zbiorcza takie rezerwacje pomija). Wędkarz też nie zrezygnuje sam — konto odsyła go do
łowiska. Gdy blokujesz termin z rezerwacją online, na ekranie decyzji możesz ją tylko zostawić.

W wersji demonstracyjnej płatność jest **symulowana**: na koszyku i stronie płatności widać oznaczenie trybu demo,
a przycisk „Zapłać” od razu opłaca zamówienie. Pieniądze nie przechodzą.

### Do kontaktu

Osobna zakładka **Do kontaktu** (grupa „Obsługa” w menu łowiska) zbiera **rezerwacje i pozwolenia**, przy
których system nie mógł skontaktować się z wędkarzem za Ciebie: nie wyszedł mail (brak adresu, błąd wysyłki, limit
wiadomości na adres) albo wędkarz kliknął „To nie ja" lub zrezygnował z pozwolenia. Kolumna „Typ" mówi, czego wpis
dotyczy. Trafia tu też każde pozwolenie anulowane z płatnością „Do zwrotu” — przypomina, że trzeba oddać pieniądze.
Zadzwoń (albo oddaj wpłatę) i kliknij **Oznacz jako załatwione**.

⚠️ Po **poprawieniu adresu e-mail** wędkarza linki z maili wysłanych na stary adres przestają działać — także
„Zrezygnuj / to nie ja". Jeden adres dostaje z portalu najwyżej 20 wiadomości na dobę; po przekroczeniu wpis trafia
tutaj.

---

# Część II — Admin (panel administratora)

## 16. Do czego służy panel administratora

Panel administratora jest narzędziem **prowadzących portal**, nie operatorów łowisk. Odpowiada za
trzy rzeczy:

- **słowniki** — wspólne listy, z których wybierają wszystkie łowiska;
- **rejestr podmiotów i obiektów** — firmy i łowiska założone w portalu;
- **dostępy** — konta użytkowników i ich uprawnienia.

Właściciel łowiska nie ma tu wstępu i nie edytuje niczego z tej listy. Odwrotnie też: administrator
nie ustawia za niego cen, sezonów ani stanowisk — to należy do panelu właściciela.

## 17. Firmy i łowiska

**Firmy** to podmioty gospodarcze prowadzące łowiska. Dane adresowe da się pobrać automatycznie
z rejestru GUS po numerze NIP albo REGON, zamiast przepisywać je ręcznie. Numer rachunku bankowego
jest sprawdzany jako IBAN — błędny nie przejdzie zapisu.

**Właściciel.** Przy firmie wybierasz **właściciela** — lista obejmuje wyłącznie konta właścicieli łowisk,
z wyszukiwaniem po nazwie i adresie e-mail. Łowisko należy do właściciela swojej firmy: zmiana firmy łowiska albo
właściciela firmy przenosi łowiska do nowego właściciela. ⚠️ Jeśli z łowiskiem są związane aktywne albo oczekujące
pozwolenia wędkarzy, formularz ostrzeże przed zapisem — przeniesienie nie przypisuje ich nowemu właścicielowi.

**Łowiska** to widok wszystkich obiektów w portalu, niezależnie od tego, kto je założył. Służy do
przeglądu i do interwencji; codzienna konfiguracja obiektu odbywa się po stronie właściciela.
Kolumna „W portalu od" pokazuje, które łowiska są opublikowane. Administrator może założyć łowisko dla dowolnej
firmy; pojawi się ono w panelu właściciela tej firmy. Administrator może opublikować albo
wycofać z portalu każde łowisko tymi samymi przyciskami co właściciel (strona „Dane łowiska"), z tą
samą listą braków i tą samą blokadą bez województwa.

**Zamówienia** (pozycja menu za „Łowiskami”) to lista wszystkich zakupów online w portalu, tylko do odczytu: numer
zamówienia (np. `2027/K7Q2XM`), łowisko, stan (oczekuje na płatność, opłacone, wygasłe, porzucone, nieudane),
kwota i płatność, z filtrem stanu. Szczegóły zamówienia pokazują pozycje, płatność i dziennik jej zdarzeń. Zamówienia
wygasłe i porzucone (wędkarz nie zapłacił albo kliknął „Zmień wybór”) widzisz tylko tutaj — wędkarz i łowisko ich nie
widzą. „Nieudane” to zamówienie opłacone, którego nie dało się zrealizować (np. płatność przyszła po końcu blokady,
a termin był już zajęty) — wymaga wyjaśnienia z wędkarzem.

**Adres strony łowiska (slug)** zmienia wyłącznie administrator, w formularzu edycji łowiska. Robi się
to rzadko i świadomie: zmiana **unieważnia stary adres**, także krótki link, który łowisko mogło
wydrukować na banerze — przekierowania ze starego adresu nie ma. Ten sam zapis ma słownik
**województw**: segment adresu (np. „wielkopolskie") powstaje z polskiej nazwy i nie zmienia się
razem z nią.

## 18. Słowniki — wspólne dla całego portalu

Grupa **Słowniki** w menu zbiera listy, z których korzystają formularze właścicieli. Zasada jest
jedna i ważna: **słownik jest wspólny dla całego portalu, a właściciel tylko z niego wybiera**.
To warunek, pod którym wyszukiwanie i porównywanie łowisk między sobą ma sens — gdyby każdy operator
dopisywał własne pozycje, ta sama rzecz nazywałaby się w portalu na kilkanaście sposobów.

| Słownik | Czego dotyczy | Gdzie widzi to właściciel |
|---|---|---|
| **Udogodnienia** | całego obiektu | formularz łowiska |
| **Rodzaje łowisk** | całego obiektu | formularz łowiska |
| **Metody łowienia** | całego obiektu | formularz łowiska |
| **Ryby** | całego obiektu | formularz łowiska (występujące ryby, ryba dominująca) |
| **Cechy stanowisk** | pojedynczego stanowiska | formularz stanowiska |
| **Kraje**, **Województwa** | adresów | formularze firmy i łowiska |
| **Waluty** | rozliczeń | formularz łowiska |

⚠️ **Pusty słownik znika z formularza właściciela.** Pole nie pokazuje się jako puste — nie ma go
wcale. Właściciel nie dostaje żadnego komunikatu i nie ma jak się domyślić, że dana możliwość
w ogóle istnieje. Dlatego każdy słownik, który ma być używany, wymaga zestawu startowego wpisanego
przez administratora.

**Szablony dokumentów.** W grupie „Słowniki" prowadzisz szablony regulaminów i polityk prywatności —
dowolnie wiele, każdy z typem, nazwą i treścią (na przykład „Regulamin — łowisko karpiowe"). Łowiska
widzą je wyłącznie do odczytu: wybierają szablon jako punkt wyjścia nowej wersji i oglądają go
w podglądzie. Typ porządkuje listę i podpowiada, ale nie ogranicza wyboru. Wersja dokumentu dostaje
**kopię** treści, więc zmiana albo usunięcie szablonu nie rusza dokumentów łowisk. Roboczy szablon
regulaminu jest oznaczony jako wymagający weryfikacji prawnej.

**Dokumenty Fisherya.** Tu prowadzisz wersje **regulaminu** i **polityki prywatności portalu** — tych,
które akceptuje każdy zakładający konto. Każda wersja ma pole **„Dla kogo”**: **dla wędkarzy** (akceptuje je
każdy zakładający konto w portalu) albo **dla łowisk** (akceptuje je zakładający konto łowiska). Ustawiasz je przy
tworzeniu wersji i potem już go nie zmienisz. Wersje obowiązują osobno dla każdego adresata, a lista grupuje je
według adresata. Zasady wersji są takie jak u łowisk: data wejścia w życie
najwcześniej jutro, od północy (czasu polskiego) wersja obowiązuje i nie da się jej zmienić ani usunąć.
Każda wersja ma **język wiążący**, a obok niego możesz dodać **wersje językowe** (tłumaczenia tej samej
treści) — odwiedzający widzi wersję w swoim języku, a system zapisuje, którą zaakceptował. Ustawiasz
też **rodzaj zmiany** i **datę ogłoszenia**. Przełącznik **„wymagany przy zakładaniu konta"** zmienisz
zawsze. Obowiązująca wersja pokazuje się na stronach „Regulamin" i „Polityka prywatności" portalu, a wersje dla
łowisk — na stronach „Regulamin dla łowisk" i „Polityka prywatności dla łowisk".

## 19. Cechy stanowisk

Najmłodsza i najbogatsza pozycja słownikowa. Cecha opisuje **pojedyncze stanowisko**, a nie cały
obiekt: pomost, zadaszenie, wjazd samochodem, odległość do parkingu, rodzaj dna.

Każda cecha ma **typ**, który przesądza o tym, jak wygląda pole na formularzu stanowiska:

| Typ | Co wpisuje właściciel | Uwagi |
|---|---|---|
| **Tak / nie** | jedną z dwóch wartości | jedyny typ, który da się czasowo **zawiesić** blokadą |
| **Liczba** | liczbę w zadanej jednostce | jednostkę (m, min) podaje się przy definicji cechy |
| **Wybór z listy** | jedną z opcji | opcje definiuje administrator przy cesze |

Dodatkowo:

- **Do filtrowania** — znacznik dla przyszłej wyszukiwarki portalu. Sama wyszukiwarka jeszcze nie
  istnieje; znacznik mówi, które cechy mają się w niej znaleźć.
- **Puste pole na stanowisku znaczy „nie wiadomo", a nie „nie ma".** To trzeci stan i jest zamierzony
  — nowa cecha dopisana do słownika pojawia się na wszystkich stanowiskach jako niewypełniona,
  zamiast kłamać, że żadne stanowisko jej nie ma.
- Dopisanie cechy do słownika udostępnia ją **we wszystkich łowiskach naraz**, bez żadnej dodatkowej
  czynności po stronie właścicieli.
- Tylko cecha typu **tak/nie** da się zawiesić wpisem w „Blokadach i ograniczeniach". Zawieszenie
  liczby albo wyboru z listy byłoby nadpisaniem wartości, czyli czymś innym niż czasowe wyłączenie.

## 20. Udogodnienia a cechy stanowisk — gdzie przebiega granica

Oba słowniki opisują „co tu jest", więc łatwo je pomylić. Różni je **przedmiot opisu**:

- **udogodnienie** dotyczy **całego łowiska** — parking, toaleta, sklep, restauracja, całodobowy
  dozór;
- **cecha** dotyczy **jednego stanowiska** — pomost, zadaszenie, wjazd samochodem, odległość do
  parkingu.

**Test rozstrzygający:** czy to samo zdanie może być prawdziwe dla jednego stanowiska i fałszywe dla
sąsiedniego w tym samym łowisku? Jeśli tak — to cecha. Jeśli dotyczy obiektu jako całości — to
udogodnienie.

Przy tak postawionej granicy **oba słowniki zostają i się nie pokrywają**. Warto jednak wiedzieć, że
nie są równoważne technicznie: udogodnienie to **sama nazwa**, którą łowisko ma albo nie ma. Cecha
niesie typ, jednostkę, listę opcji, trzeci stan „nie wiadomo", znacznik do wyszukiwarki, ustawianie
hurtem i możliwość czasowego zawieszenia. Cecha jest więc nadzbiorem udogodnienia.

⚠️ **Realne ryzyko to nie duplikat modeli, tylko duplikat NAZW.** „Prąd", „parking" czy „zadaszenie"
da się w dobrej wierze wpisać do obu słowników i dopiero wtedy portal zaczyna się rozjeżdżać. Przed
dopisaniem pozycji zadaj pytanie z testu wyżej.

Gdyby kiedyś przyszła decyzja o połączeniu obu słowników w jeden, kierunek jest tylko jeden:
udogodnienia stają się cechami na poziomie łowiska, nie odwrotnie. Jest to jednak osobna decyzja
wymagająca migracji danych, a nie porządek do zrobienia przy okazji.

## 21. Dostępy: użytkownicy i role

Grupa **Dostępy** zbiera konta i uprawnienia.

- **Użytkownicy** — konta w portalu. Konto oznaczone jako administracyjne dostaje wstęp do panelu
  administratora i komplet jego uprawnień. Do panelu łowiska wchodzą wyłącznie konta łowisk. Kontu wędkarza
  dostęp nadajesz akcją **„Nadaj dostęp do panelu łowiska”** na liście albo na ekranie konta. Konto dostaje
  wtedy własną organizację i rolę właściciela; przy koncie, które już jest kontem łowiska, akcji nie ma.
  Samo zaznaczenie roli właściciela dostępu do panelu nie daje. Kolumna
  **Logowanie** mówi, jak konto się loguje: **„Hasło"**, **„Google"** (bez hasła znanego
  użytkownikowi) albo **„Google + hasło"** — po tej kolumnie można też filtrować listę.
- **Role** — zestawy uprawnień dla kont nieadministracyjnych (na przykład rola właściciela łowiska).

Uprawnienia administratorów **zgrywają się same przy każdym wdrożeniu**: każde konto oznaczone jako
administracyjne dostaje komplet uprawnień, także do nowych elementów panelu, a konto, któremu ten
znacznik zdjęto, traci je. ⚠️ Nie ograniczaj więc administratora, zmieniając jego rolę w panelu ról —
najbliższe wdrożenie przywróci komplet.
