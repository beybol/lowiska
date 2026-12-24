# Log zmian

Wszystkie istotne zmiany w projekcie dokumentowane są w tym pliku.

Format bazuje na [keepachangelog 1.0.0 (PL)](https://keepachangelog.com/pl/1.0.0/),
a projekt stosuje [wersjonowanie semantyczne](https://semver.org/lang/pl/).

Wpisy opisują zmianę **z perspektywy użytkownika, w czasie przeszłym** — bez nazw klas, numerów
zadań i szczegółów implementacji. Utrzymuje ten plik skill `changelog`, wołany na końcu
`/implement-task`.

## [unreleased]

<!-- Kolejne wpisy trafiają tutaj, pogrupowane w sekcje:
     ### Dodane / ### Zmienione / ### Poprawione / ### Usunięte / ### Wycofane / ### Bezpieczeństwo
     Przy wydaniu sekcja `[unreleased]` zamienia się w `## [X.Y.Z] - RRRR-MM-DD`. -->

### Dodane
- Weryfikacja firmy łowiska w Tpay — po dodaniu firmy system zgłaszał ją do operatora płatności, wysyłał łowisku
  instrukcję, przypomnienia po 3 i 7 dniach oraz wiadomość o gotowości do sprzedaży.
- Stan weryfikacji firmy widoczny w obu panelach; administrator mógł go sprawdzić od razu, ponowić zgłoszenie albo
  przypiąć istniejące konto Tpay.

### Zmienione
- Publikacja łowiska i sprzedaż online wymagały firmy potwierdzonej przez Tpay; konfigurować łowisko można było od razu.
  Wersja demonstracyjna bez połączenia z Tpay działała jak dotąd.
- Po cofnięciu potwierdzenia przez Tpay łowiska firmy znikały z portalu, a istniejące rezerwacje i pozwolenia zostawały.
- NIP firmy stał się wymagany i sprawdzany, a po zgłoszeniu do Tpay mógł go zmienić tylko administrator.
- Firmy zgłoszonej do Tpay albo mającej opublikowane łowisko nie dało się usunąć.
- Zamówienie nie zostawało opłacone, gdy operator płatności zgłosił inną kwotę albo walutę niż w zamówieniu —
  administrator zobaczył zgłoszoną kwotę w szczegółach zamówienia.
- Lista i szczegóły zamówień administratora pokazywały nazwę łowiska także po jego usunięciu.
- Historia zamówień i płatności została zabezpieczona przed skasowaniem razem z łowiskiem.

### Usunięte
- Krok „Przelew weryfikacyjny” w kreatorze łowiska i ręczny przełącznik „Zweryfikowana” przy firmie.

### Bezpieczeństwo
- Historia zdarzeń płatności zapisywała tylko dane potrzebne do rozliczenia — bez adresu e-mail i nazwy płacącego.
- PHP zaktualizowany do wersji 8.4.29, a serwer aplikacji do wydania z poprawkami bezpieczeństwa z 17.12.2026
  (m.in. CVE-2026-150185, CVE-2026-150739).
- Zaktualizowane biblioteki aplikacji (framework, obsługa żądań, tras i poczty, oczyszczanie treści HTML, połączenia
  z usługami zewnętrznymi, kryptografia) do wersji z poprawkami zgłoszonych podatności.

## [0.0.6] - 2026-12-09

### Dodane
- Sekcja „Sprzedaż dzienna” na ekranie „Sprzedaż i sezony”: operator ustawił, czy łowisko sprzedaje dniówki (dzień
  na stanowisku) i wejściówki (dzień bez stanowiska), godziny dnia (np. 5:00–22:00, bez przechodzenia przez północ),
  wyprzedzenie sprzedaży w godzinach i godzinę, do której można kupić na dzień bieżący. Godziny są wymagane przy
  włączonej sprzedaży dziennej, a godzina graniczna nie może wypadać po końcu dnia. Same ustawienia nie zmieniają
  jeszcze sprzedaży — dniówki i wejściówki wchodzą do oferty w kolejnych krokach.
- Wyznaczanie stanowisk z dniówkami: przełącznik „Dniówki tylko na wybranych stanowiskach” z wyborem stanowisk na
  „Sprzedaży i sezonach”, pole „Sprzedawaj tu dniówki” w formularzu stanowiska oraz działania zbiorcze „Sprzedawaj
  dniówki” i „Nie sprzedawaj dniówek” na liście stanowisk, z nową kolumną „Dniówki”. Wyłączenie przełącznika nie kasuje
  wyboru, a włączenie go bez żadnego stanowiska w sprzedaży kończyło się ostrzeżeniem po zapisie.
- Na ekranie „Cennik” w sekcji „Opłata rezerwacyjna” pojawiła się osobna kwota opłaty rezerwacyjnej za dniówkę
  (puste pole = bez opłaty); wejściówka opłaty rezerwacyjnej nie ma.
- Sekcja „Stawki dzienne” na ekranie „Cennik”: operator ustawił cztery kwoty za osobę za dzień — dniówka i wejściówka,
  każda dla łowiącego i dla osoby towarzyszącej. Puste pole łowiącego znaczy „brak ceny” (produktu nie da się
  sprzedać), 0,00 — produkt za darmo, a puste pole osoby towarzyszącej — 0 zł. Stawki można ustawić jeszcze przed
  włączeniem sprzedaży dziennej.
- Opcja „Wpływ na dniówki” w rodzaju pozwolenia długoterminowego: brak (domyślnie), tylko opłata rezerwacyjna albo bez
  opłat — dla dniówki i wejściówki w każdym łowisku, które pozwolenie obejmuje. Istniejące rodzaje pozwoleń zostały
  ustawione na „brak”, więc ich ceny się nie zmieniły.
- Sekcja „Dniówki i wejściówki” w zakładce „Cennik” na stronie łowiska: stawki za osobę (łowiący i osoba
  towarzysząca), godziny dnia i opłata rezerwacyjna dniówki, pokazywane tylko dla produktów, które łowisko sprzedaje
  i ma dla nich stawkę łowiącego. Łowisko z samymi stawkami dziennymi nie ma już w zakładce napisu „Cennik
  w przygotowaniu”.
- Dniówki i wejściówki w kalendarzu panelu łowiska: dniówka jest prostokątem na całą komórkę dnia, a nad siatką
  wiersz „Wejściówki” pokazuje liczbę osób w każdym dniu; kliknięcie liczby otwiera listę wejściówek tego dnia.
  Przycisk „+ Wejściówka” zapisuje wejściówkę na wybrany dzień (domyślnie dziś).
- W łowisku sprzedającym dniówki pierwsze kliknięcie w kalendarzu zaznaczało cały dzień, a okienko proponowało
  „+ Dniówka…” (z godzinami i ceną za łowiącego) i „+ Doba…” (najkrótszy pobyt, który można sprzedać od tego dnia);
  kliknięcie w późniejszy dzień przechodziło w zwykłe zaznaczanie pobytu. Dzień, w którym zajęta jest tylko doba (np.
  przez dniówkę nazajutrz), dało się zaznaczyć po dniówkę.
- Pole „Typ rezerwacji” (doba, dniówka, wejściówka) w formularzu nowej rezerwacji, pokazujące tylko typy sprzedawane
  przez łowisko; wejściówka nie wymagała stanowiska, a „Pełny formularz” z kalendarza otwierał się z wybranym typem.
- Kolumna „Typ” z filtrem na liście rezerwacji; wejściówka miała w kolumnie stanowiska „—”.
- Wiadomości e-mail o dniówce i wejściówce podawały typ rezerwacji i termin z godzinami dnia.
- Operator i administrator wpisywali dniówki i wejściówki bez ograniczenia wyprzedzeniem sprzedaży dnia — bez
  komunikatu i bez podawania powodu; wyprzedzenie obowiązywało wyłącznie wędkarzy.
- Dniówce i wejściówce operator mógł zmienić tylko uwagi wewnętrzne; pełna edycja terminu była dla nich niedostępna.
- Dniówki w kalendarzu na stronie łowiska: pierwsze kliknięcie zaznaczało cały dzień, a okienko proponowało „Kup
  dniówkę” i „Zarezerwuj dobę”, każde z ceną; niedostępna dniówka miała wyłączony przycisk z powodem. Komórka pokazywała
  obok ceny doby cenę dnia („dzień 60 zł”), sprzedana dniówka była prostokątem na cały dzień (bez danych wędkarza),
  a kliknięcie w kolejny dzień przechodziło w zwykłe zaznaczanie pobytu.
- Przycisk „Kup wejściówkę” nad kalendarzem strony łowiska (na telefonie — nad listą stanowisk) z małym kalendarzem dni,
  w których wejściówki są w sprzedaży, polami osób i ceną; w nagłówku dni pokazywała się liczba osób na wejściówkach.
- Zakup dniówki i wejściówki online: strona wyboru dnia, liczby osób i pozwolenia z ceną na żywo, podsumowanie,
  płatność i rezerwacja w „Moich rezerwacjach” z typem i godzinami dnia. Dniówka w trakcie zakupu blokowała
  stanowisko na godziny dnia; wejściówka nie gwarantowała miejsca, o czym strona mówiła wprost, i trafiała do liczby
  wejściówek dopiero po zapłacie.
- Osobna polityka zwrotu dla dniówek i wejściówek na ekranie „Polityka zwrotu” — progi w dniach przed dniem; bez
  progów dniówka i wejściówka nie podlegały zwrotowi, co wędkarz widział przed zapłatą. Progi zamrażały się w chwili
  zakupu.
- W kalendarzu panelu łowiska komórka pokazywała pod ceną doby także cenę dniówki („dzień 60 zł”) — w dniach, w których
  dniówkę można sprzedać, tak samo jak w kalendarzu na stronie łowiska.
- Status płatności pozwolenia wędkarza (nieopłacone, opłacone, płatne na miejscu, do zwrotu): pole „Płatność” przy
  wpisie pozwolenia, płatność pod statusem na liście „Pozwolenia wędkarzy” z filtrem, akcje „Płatność…” i „Oznacz jako
  opłacone” (także zbiorczo), płatność na karcie wędkarza i w „Moich pozwoleniach”. Opłacenie pozwolenia czekającego
  na potwierdzenie potwierdzało je. Pozwolenie kupione online było opłacone i jego płatności nie dało się zmienić.
- Osobny komunikat „Pozwolenie nie jest opłacone — opłać je w łowisku, żeby korzystać z uprawnień” przy stanowiskach
  i usługach dla posiadaczy, w formularzu rezerwacji i w zakupie online; karta pozwolenia na stronie łowiska mówiła
  „Masz to pozwolenie — nieopłacone”, a „Moje pozwolenia” — „Nie daje uprawnień do czasu opłacenia w łowisku”.

### Zmienione
- Pozwolenie wędkarza dawało uprawnienia (cenę posiadacza, stanowiska i usługi dla posiadaczy, ulgę w dniówkach
  i wejściówkach) dopiero po opłaceniu — „płatne na miejscu” liczyło się jak opłacone. Pozwolenia wpisane wcześniej
  przez łowisko stały się nieopłacone. Zmiana terminu, stanowiska albo obsady rezerwacji dobierała pozwolenie od nowa,
  a rezerwacje już zapisane zachowywały swoje warunki.
- Akcje „Anuluj…” i „Zwrot…” pozwolenia połączyły się w jedno „Anuluj…”: anulacja opłaconego pozwolenia oznaczała
  płatność „Do zwrotu” i dodawała pozwolenie do listy „Do kontaktu”. Rezygnacja wędkarza zawsze trafiała na tę listę.

### Poprawione
- Zapis „Cennika” ze stawką albo dopłatą bez kwoty kończył się błędem serwera — pole kwoty stało się wymagane,
  a formularz pokazywał komunikat przy nim.
- Dniówka, wejściówka albo doba wpisana przez łowisko na termin, który już się zaczął (np. dniówka na dziś o 9:00),
  w łowisku wymagającym potwierdzenia wygasała po kilku minutach — była potwierdzana od razu.
- Anulacja dniówki liczyła chwilę rozpoczęcia dnia z bieżących godzin łowiska zamiast z godzin z chwili zakupu,
  więc zmiana godzin łowiska zmieniała zwrot.
- Lista wejściówek dnia w kalendarzu panelu wymagała uprawnienia do rezerwacji, nie tylko wglądu w łowisko.

### Usunięte
- Stan pozwolenia „Zwrócone” — dotychczasowe zwrócone pozwolenia stały się anulowanymi z płatnością „Do zwrotu”.

## [0.0.5] - 2026-12-08

### Dodane
- Zaznaczanie pobytu w kalendarzu na stronie łowiska: wędkarz klikał dzień przyjazdu, potem dzień wyjazdu — także
  w kolejnym tygodniu — i przy zaznaczeniu widział przyjazd i wyjazd z godzinami doby łowiska, cenę całego pobytu
  z rozbiciem oraz przycisk „Rezerwuj”. Pierwsze kliknięcie zaznaczało od razu najkrótszy sprzedawany pobyt (np. cały
  pakiet), kliknięcie dnia wyjazdu dokładało dobę, a zaznaczenie nie przechodziło przez termin zajęty, zablokowany,
  poza sezonem, dalszy niż okres, na który łowisko sprzedaje terminy, ani przez dobę bez ceny.
- Na telefonie dotknięcie stanowiska w kalendarzu portalu otwierało kartę z wierszem tygodnia tego stanowiska,
  w którym dało się wydłużyć i skrócić pobyt; cena i „Rezerwuj” stały w pasku u dołu ekranu.
- Pod kalendarzem portalu pojawiło się wyjaśnienie doby łowiska: kolumna to dzień kalendarzowy, a pobyt trwa od
  połowy dnia przyjazdu do połowy dnia wyjazdu, w godzinach ustawionych przez łowisko.

### Zmienione
- Strona rezerwacji stanowiska: zamiast liczby dób wędkarz podawał daty przyjazdu i wyjazdu (z godzinami doby) albo
  zmieniał termin kliknięciem w wierszu kalendarza stanowiska. Cena przeliczała się od razu po każdej zmianie terminu,
  liczby osób, usług i pozwolenia — bez przycisku „Przelicz cenę”. „Zmień termin” wracał do kalendarza z zaznaczonym
  pobytem. Strona przyjmowała najwyżej 60 dób: dalszy dzień wyjazdu przesuwała na ostatni możliwy i mówiła o tym
  komunikatem.
- Podsumowanie zamówienia, potwierdzenie zakupu, maile do wędkarza i do łowiska oraz „Moje rezerwacje” pokazywały
  pobyt z godzinami przyjazdu i wyjazdu, np. „śr 13.05.2026 od 15:00 → pt 15.05.2026 do 15:00 · 2 doby” — z chwili
  zakupu, także po późniejszej zmianie godzin doby łowiska.
- Składniki ceny pobytu nazywały się tak samo w kalendarzu, na stronie rezerwacji, w podsumowaniu i w „Moich
  rezerwacjach”: „Łowiący”, „Osoba towarzysząca”, nazwa dopłaty, „Opłata rezerwacyjna”, zniżka posiadacza pozwolenia
  i „Obniżka przedsprzedażowa”.
- Strona łowiska: opis „O łowisku” stał pod mapą i boksem z ceną, na całą szerokość, przed kalendarzem — zamiast
  w wąskiej kolumnie pod boksem.

### Poprawione
- Przełącznik „Pokazuj zajęte doby w portalu” sterował już wyłącznie pokazywaniem zajętości: zakładka „Pozwolenia”,
  zakup pozwoleń (na sezon bieżący i przyszły) oraz przycisk „Rezerwuj” w kalendarzu i strona rezerwacji działały
  także przy wyłączonym przełączniku. Przy wyłączonym strona rezerwacji nie zdradzała zajętych dób ani tego, ile
  egzemplarzy usługi dodatkowej zostało w wybranym terminie — zajęty termin i brak egzemplarzy odrzucało dopiero
  złożenie zamówienia, a termin komunikatem „Ten termin nie jest dostępny” (zamiast „został właśnie zajęty”, które
  zostało dla łowisk pokazujących zajętość).
- Komunikaty walidacji formularzy portalu i logowania (rejestracja, hasło, profil, łączenie konta) w polskiej wersji
  były po angielsku albo mieszane — zostały przetłumaczone w całości, z polskimi nazwami pól (imię, nazwisko, adres
  e-mail, hasło, telefon).

### Usunięte
- Podpowiedź z ceną po najechaniu na dzień w kalendarzu portalu — rozbicie ceny było widoczne po zaznaczeniu pobytu.

## [0.0.4] - 2026-12-08

### Dodane
- Rezerwacja przez wędkarza (wersja demonstracyjna): w kalendarzu na stronie łowiska przy cenie terminu pojawił się
  przycisk „Rezerwuj”. Prowadził do strony, na której wędkarz ustawiał liczbę dób, liczbę osób i usługi dodatkowe
  i widział cenę rozbitą na doby. Wybór dało się obejrzeć bez logowania, a po zalogowaniu albo założeniu konta wędkarz
  wracał do niego; „Dalej — podsumowanie” blokowało stanowisko na czas płatności.
- Stanowisko tylko dla posiadaczy pozwolenia dało się zarezerwować razem z pozwoleniem: wędkarz bez pozwolenia wybierał
  je z listy pasujących do stanowiska i terminu, kupował w tym samym zamówieniu i od razu płacił za pobyt cenę
  posiadacza. Posiadaczowi pozwolenie dobierał system i pokazywał które. Usługa dostępna tylko z pozwoleniem była
  widoczna, ale zablokowana do czasu wyboru pozwolenia; wyczerpany limit rezerwacji pozwolenia kończył się odmową.
- Rezerwacja opłacona online była od razu potwierdzona i opłacona, pojawiała się w „Moich rezerwacjach” oraz na liście
  rezerwacji i w kalendarzu łowiska ze źródłem „online”, na warunkach i w cenie z chwili zamówienia; konto wędkarza
  łączyło się przy tym z łowiskiem.
- Zakup pozwolenia przez wędkarza (wersja demonstracyjna): strona łowiska dostała zakładkę „Pozwolenia” z rodzajami
  w sprzedaży — ceną, sezonem, łowiskami objętymi pozwoleniem oraz oznaczeniami „Ostatnie sztuki”, „Wyprzedane”
  i „Masz to pozwolenie”; „Cennik” odsyłał do niej jedną linią. Wybór dało się obejrzeć bez logowania, a po zalogowaniu
  albo założeniu konta wędkarz wracał do wyboru. Pozwolenie dla dziecka kupował opiekun z własnym pozwoleniem albo
  dokładał je do tego samego zamówienia.
- Wspólne podsumowanie zamówienia w portalu (PL i EN): pozycje z ceną, dane przekazywane łowisku, informacje przed
  płatnością (strona umowy, zasady zwrotu, brak prawa odstąpienia), dokumenty łowiska do akceptacji, godzina końca
  blokady, „Przejdź do płatności” i „Zmień wybór”, z oznaczeniem trybu demonstracyjnego. Brak telefonu albo danych
  wymaganych przez łowisko (numer karty wędkarskiej, zdjęcie) wędkarz uzupełniał na miejscu — zapisywały się w koncie.
  Bez kompletu danych i akceptacji dokumentów płatność się nie zaczynała.
- Pozwolenie opłacone online było od razu aktywne, dostawało numer i pojawiało się w „Moich pozwoleniach” oraz na
  liście pozwoleń łowiska ze źródłem „online”; konto wędkarza łączyło się przy tym z łowiskiem, także z jego
  wcześniejszym zapisem tego wędkarza pod tym samym adresem e-mail.
- Płatność za zamówienie zakupu online w wersji demonstracyjnej: „Przejdź do płatności” prowadziło na stronę „Tryb
  demonstracyjny — płatność symulowana” z kwotą, odbiorcą (firmą łowiska) i numerem zamówienia; „Zapłać” oznaczało
  zamówienie jako opłacone bez pobierania pieniędzy i wracało na stronę zamówienia ze stanem zakupu. Po upływie czasu
  blokady strona pokazywała komunikat zamiast przycisku.
- Strona stanu zamówienia w portalu (PL i EN) — „płatność w toku”, „opłacone”, „minął czas na płatność” — widoczna
  tylko dla konta, które złożyło zamówienie.
- Szczegóły rezerwacji z zakupu online pokazywały sekcję „Zakup online”: zamówienie, płatność ze znacznikiem
  „symulowana” i status płatności; lista pozwoleń pokazywała to samo w kolumnie „Zakup online”.
- Administrator widział płatność na liście zamówień, a w szczegółach zamówienia — pozycje, płatności z operatorem,
  odbiorcą i stanem oraz dziennik zdarzeń płatności z ich surową treścią.
- Zamówienie zakupu online: wybrany pobyt i pozwolenia trafiały do jednego zamówienia z numerem, a system na czas
  płatności (15 minut, po rozpoczęciu płatności jednorazowo o 15 minut dłużej) blokował stanowisko, usługi dodatkowe
  i miejsce w limicie sprzedaży pozwoleń. Nieopłacone zamówienie wygasało samo i zwalniało termin. (Ekrany zakupu
  w portalu i płatność dochodzą w kolejnych krokach.)
- Kalendarz łowiska pokazywał termin trzymany przez zakup online jako osobny pasek „Zakup online w toku · do gg:mm”
  z numerem zamówienia, bez danych wędkarza; obsługa nie mogła zarezerwować takiego terminu i widziała, do kiedy jest
  zajęty. W portalu taki termin wyglądał jak „Zajęte”.
- Formularz pozwolenia wędkarza pokazywał obok liczby sprzedanych pozwoleń miejsca trzymane przez zakupy online w toku.
- Administrator miał listę „Zamówienia” (tylko do odczytu) — także zamówień wygasłych, porzuconych i nieudanych.
- Strona „Załóż konto łowiska” — nowe konto albo, po zalogowaniu, istniejące konto wędkarza (z zachowaniem jego
  rezerwacji i połączeń z łowiskami) stawało się kontem łowiska i przechodziło do kreatora łowiska. Prowadził do niej
  wyłącznie przycisk na stronie „Dla łowisk”, która dostała opis przebiegu rejestracji (wersja robocza).
- Administrator nadawał dostęp do panelu łowiska wskazanemu kontu akcją „Nadaj dostęp do panelu łowiska”.
- Dokumenty Fisherya miały adresata — „Dla wędkarzy” albo „Dla łowisk”; rejestracja łowiska wymagała akceptacji
  dokumentów dla łowisk, a portal pokazywał „Regulamin dla łowisk” i „Politykę prywatności dla łowisk”.
- Nagłówek portalu pokazywał niezalogowanym „Zaloguj się” i „Załóż konto”.
- Łowisko miało współrzędne geograficzne — operator wklejał link do miejsca z Google Maps albo wpisywał szerokość
  i długość (z przecinkiem lub kropką); podgląd mapy i „Dane łowiska” pokazywały miejsce ze współrzędnych,
  a nie środek miejscowości.
- „Moje konto” wędkarza w portalu (PL i EN): „Moje rezerwacje” z łowisk połączonych z kontem — nadchodzące
  i historia, szczegóły z warunkami z chwili rezerwacji (cena, stanowisko, polityka zwrotu, dokumenty) i aktualnym
  kontaktem łowiska, „Potwierdź” dla rezerwacji czekającej na potwierdzenie oraz „Zrezygnuj” z podglądem kwoty
  zwrotu przed potwierdzeniem.
- Profil wędkarza w portalu: dane, język konta, zmiana albo ustawienie hasła (także dla konta z Google), zgody
  marketingowe Fisherya (e-mail, SMS) zapisywane z datą każdej zmiany, powiadomienia SMS i lista połączonych łowisk.
- Profil konta w panelu łowiska i w panelu administratora: imię, nazwisko, telefon, język konta i hasło; adres
  e-mail tylko do odczytu.
- Konto miało język — maile do wędkarza z kontem połączonym z łowiskiem, kody logowania i weryfikacja adresu
  przychodziły w języku konta, niezależnie od języka, w którym pracuje operator.
- Nagłówek portalu pokazywał zalogowanym menu „Moje konto” — z „Panelem łowiska” dla kont łowisk i „Panelem
  administratora” dla administratorów.
- „Moje rezerwacje” pokazywały wędkarzowi ze zweryfikowanym adresem sekcję „Do połączenia” — łowiska, które zapisały
  na jego adres rezerwacje lub pozwolenia, wyłącznie z nazwą łowiska i ich liczbą. „Przekaż dane do łowiska” łączyło
  konto z łowiskiem bez linku z maila, po akceptacji dokumentów łowiska i wyborze telefonu, gdy łowisko miało inny numer.
- „To nie moje” odrzucało propozycję na stałe — łowisko dostawało mail z prośbą o sprawdzenie adresu, a aktywne
  rezerwacje i pozwolenia trafiały do „Do kontaktu”. Propozycja wracała dopiero po poprawce adresu albo nowej prośbie
  łowiska o potwierdzenie.
- Panel łowiska pokazywał przy wędkarzu stan „Odrzucone przez właściciela adresu” z podpowiedzią, jak wysłać nową
  prośbę, a lista wędkarzy dawała się po nim filtrować.
- Zakładka „Pozwolenia” w „Moim koncie” (i „Moje pozwolenia” w menu konta): pozwolenia długookresowe z łowisk
  połączonych z kontem — aktywne z pozostałym limitem rezerwacji (rezerwacje naraz i doby w bieżącym miesiącu albo
  „bez limitu rezerwacji”), czekające na potwierdzenie z „Potwierdź” i „To nie ja”, pozwolenia kupione dla dzieci
  i historia. Szczegóły pokazywały zakres łowisk, cenę, rezerwacje w ramach pozwolenia i kontakt łowiska, a łowisko
  zakresu niepołączone z kontem — z przejściem do „Przekaż dane do łowiska”.
- Wędkarz rezygnował z pozwolenia z konta przed rozpoczęciem jego ważności, tak jak linkiem z maila.
- Zakładka „Dane dodatkowe” w „Moim koncie” (i w menu konta): numer karty wędkarskiej i zdjęcie (JPG, PNG albo WebP,
  do 5 MB, zapisywane bez metadanych) oraz lista łowisk, którym wędkarz je udostępnia, z datą udostępnienia. Pola
  udostępnianego połączonemu łowisku nie dało się usunąć — tylko zmienić na nowe.
- „Dane łowiska” miały sekcję „Wymagania dla wędkarzy” — numer karty wędkarskiej i zdjęcie wymagane przy zakupie online;
  wymaganie numeru karty ustawiało „Karta wędkarska: wymagana”. Strona łowiska w portalu pokazywała w „Szczegółach”
  ramkę „Wymagania dla wędkarzy”.
- Połączenie konta z łowiskiem (z linku w mailu i z konta) udostępniało łowisku wymagane i uzupełnione dane dodatkowe,
  a ekran połączenia je wymieniał. Łowisko widziało je przy wędkarzu z połączonym kontem — także po rezygnacji
  z wymagania; zdjęcie otwierało się wyłącznie dla uprawnionych.
- Formularz „Dodaj pozwolenie” miał pole numeru karty wędkarskiej z podpowiedzią z konta wędkarza; numer i zdjęcie
  z konta zapisywały się przy pozwoleniu jako kopia z chwili wpisu, którą operator mógł przejrzeć („Dane posiadacza”)
  i poprawić numer z wpisem w historii pozwolenia.
- Potwierdzenie zakupu online: po opłaceniu wędkarz widział ekran z tym, co kupił (rezerwacja i pozwolenie z numerem
  i stanem), zapłaconą kwotą i adresem, na który poszło potwierdzenie, oraz linkami do „Moich rezerwacji” i „Moich
  pozwoleń”; do czasu potwierdzenia płatności strona pokazywała „płatność w toku” i odświeżała się sama.
- Wędkarz dostawał jeden mail na zamówienie, w języku swojego konta — z pozycjami i kwotami, zasadami zwrotu
  z chwili zakupu, zaakceptowanymi wersjami dokumentów jako linkami i danymi łowiska. Łowisko dostawało mail „Nowa
  sprzedaż online” na adres z sekcji „Kontakt”. Oba maile wychodziły raz, dopiero po potwierdzeniu płatności.
- Panel łowiska wyróżniał sprzedaż online: znacznik „🛒 online” z numerem zamówienia na listach rezerwacji i pozwoleń,
  filtr „Źródło” i koszyk na pasku rezerwacji w kalendarzu.

### Zmienione
- Menu łowiska w panelu właściciela i administratora zostało uporządkowane w grupy: pod „Danymi łowiska” stała
  najpierw „Obsługa” (Kalendarz, Rezerwacje, Pozwolenia wędkarzy, Do kontaktu, Wędkarze, Blokady i ograniczenia), potem
  „Oferta” (Stanowiska, Grupy stanowisk, Usługi dodatkowe, Pozwolenia długoterminowe) i „Warunki sprzedaży” (Sprzedaż
  i sezony, Reguły sprzedaży, Cennik, Polityka zwrotu, Dokumenty).
- Liczby przy pozycjach menu łowiska zostały tylko tam, gdzie coś czekało na reakcję (Rezerwacje, Pozwolenia wędkarzy,
  Do kontaktu); zniknęły liczniki stanowisk, grup, usług, rodzajów pozwoleń i blokad.
- Rezerwacji i pozwolenia opłaconych online łowisko nie mogło anulować ani zwrócić, a w rezerwacji online mogło zmienić
  tylko notatkę wewnętrzną — bez zmiany terminu, stanowiska, obsady i usług; panel wyjaśniał dlaczego. Na ekranie
  decyzji o kolizji ze zmianą konfiguracji taka rezerwacja zostawała jako wyjątek.
- Z rezerwacji opłaconej online wędkarz nie mógł zrezygnować sam — w koncie zamiast przycisku „Zrezygnuj” widział
  informację, żeby skontaktować się z łowiskiem.
- „Zmień wybór” na podsumowaniu zamówienia z rezerwacją wracało na stronę wyboru pobytu z zachowanymi ustawieniami.
- Status płatności rezerwacji kupionej online ustawiała płatność — obsługa łowiska nie mogła go już zmienić ręcznie
  (akcje „Płatność” i „Oznacz jako opłaconą” znikały dla takich rezerwacji).
- Zakup online był dostępny w środowisku, w którym działają płatności, zamiast osobnego przełącznika: poza produkcją
  bez konfiguracji działał tryb demonstracyjny, a na produkcji bez umowy z operatorem zakup online pozostawał wyłączony.
- Rezygnacja wędkarza z pozwolenia, na którym są oczekujące albo potwierdzone rezerwacje, była zablokowana — z konta
  i z linku w mailu — z wyjaśnieniem, że najpierw trzeba odwołać rezerwacje; z pozwolenia opłaconego online wędkarz
  rezygnował wyłącznie przez łowisko. Anulacja przez operatora działała bez zmian.
- Rejestracja w portalu i przez Google zakładała konto wędkarza — bez dostępu do panelu łowiska; po zalogowaniu
  wędkarz trafiał na „Moje konto”, w języku konta.
- Do panelu łowiska wchodziły wyłącznie konta łowisk; konto wędkarza wracało do portalu z informacją, jak założyć
  konto łowiska. Konta zarejestrowane wcześniej bez firmy i łowiska stały się kontami wędkarzy.
- Odnośnik „Dla łowisk” przeniósł się z nagłówka portalu do stopki.
- Ulica i kod pocztowy łowiska przestały być wymagane — łowisko w lesie albo we wsi bez ulic („Łopuchówko 1”)
  dawało się zapisać z samym województwem i miejscowością.
- Łowiska bez współrzędnych i bez ulicy lub numeru budynku nie dało się opublikować — wędkarz nie trafiłby na nie.
- Wskazówki dojazdu mieściły dłuższy opis (np. kilka punktów listy z pogrubieniami).
- Lista stanowisk w panelu łowiska i administratora była domyślnie posortowana po nazwie, w porządku liczbowym
  (1, 2, 10, a nie 1, 10, 2); kolejność dało się odwrócić kliknięciem nagłówka kolumny.
- Brak w ostrzeżeniu przed publikacją nazywał się „Brakuje grafiki z planem łowiska”, żeby nie mylił się z położeniem
  łowiska.

### Poprawione
- „Utwórz i utwórz kolejne” przy stanowiskach, grupach stanowisk, usługach dodatkowych i blokadach zachowywało
  łowisko — kolejny rekord dawał się zapisać, a okruszki prowadziły do właściwego łowiska.
- Okruszki w formularzach nowej rezerwacji i nowego pozwolenia nie gubiły łowiska po zmianie pola formularza.
- Zakup online: rezerwacja nie powstawała bez kompletu dób, gdy blokada terminu wygasła tuż przed płatnością albo
  realizacją — wędkarz dostawał informację o wygaśnięciu zamiast niepełnej rezerwacji.
- Zakup online: ponowne „Przejdź do płatności” po zapłaceniu nie zaczynało drugiej płatności — prowadziło do
  potwierdzenia zakupu.
- Konfigurator rezerwacji: pobyt dłuższy niż limit jedynego pasującego pozwolenia pokazywał powód odmowy z nazwą
  pozwolenia zamiast prośby o wybór pozwolenia, które było już wybrane.
- Limity rezerwacji na pozwoleniu uwzględniały pobyty z zakupów online w toku — dwa równoległe zakupy nie
  przekraczały limitu.
- Potwierdzenie zakupu wymieniało wyłącznie dokumenty łowiska faktycznie zaakceptowane przy zakupie.
- Strona zakupu pozwolenia pokazywała po polsku informację o czasie trzymania pozwolenia.
- Błąd przy przygotowaniu maila o zakupie nie przerywał potwierdzenia płatności ani drugiego maila.
- Numer telefonu w profilu, na podsumowaniu zamówienia i przy zakładaniu konta łowiska był sprawdzany tak samo —
  tekst niebędący numerem nie dawał się zapisać.
- Plik, którego nie dało się odczytać jako zdjęcia, dawał czytelny komunikat przy polu zdjęcia zamiast błędu strony.
- Połączenie konta z łowiskiem z poziomu konta nie wpisywało do profilu numeru telefonu podanego przez łowisko.
- Dwukrotne kliknięcie „Załóż konto łowiska” nie zapisywało zgód drugi raz.

### Usunięte
- Rejestracja w panelu administratora i w panelu łowiska oraz odnośnik „Zarejestruj łowisko” na ekranach logowania
  i rejestracji.
- Dawna strona profilu (`/profile`) — adres prowadził do profilu właściwego dla konta (w panelu albo w portalu);
  zmiana adresu e-mail i usunięcie konta tymczasowo nie były dostępne.

### Bezpieczeństwo
- Płatności symulowanej nie dało się włączyć na produkcji — aplikacja z taką konfiguracją odmawiała startu, a bez
  konfiguracji płatności zakup online pozostawał tam niedostępny.
- Płatność symulowana działała wyłącznie w środowiskach lokalnym, testowym i demonstracyjnym (staging) — w każdym innym,
  także przy literówce w nazwie środowiska, płatności były wyłączone.
- Konto założone przez dostawcę logowania, który nie potwierdzał adresu e-mail, musiało potwierdzić adres linkiem
  z maila, tak jak przy rejestracji hasłem; logowanie przez Google działało bez zmian.
- Zmiana albo ustawienie hasła w profilu wylogowywały konto na pozostałych urządzeniach, a na adres konta przychodził
  mail o zmianie hasła (w języku konta) z drogą do jego resetu.
- Jedno konto mogło rozpocząć najwyżej 10, a jeden adres IP najwyżej 30 zamówień na godzinę — ponad limitem portal
  odmawiał z komunikatem, co chroniło terminy przed blokowaniem bez płacenia.
- Połączenie konta z łowiskiem przy zakupie online nie przepisywało do profilu numeru telefonu wpisanego wcześniej
  przez łowisko.

## [0.0.3] - 2026-12-07

### Dodane
- Administrator wybierał właściciela firmy przy jej zakładaniu i edycji; lista obejmowała wyłącznie konta
  właścicieli łowisk, z wyszukiwaniem po nazwie i adresie e-mail.
- Pozwolenia długoterminowe dostały nazwę i flagę „Pozwolenie dla dziecka”; jedno pozwolenie mogło obejmować kilka
  łowisk tego samego właściciela (przełącznik „Obejmuje wiele łowisk”, niewidoczny, gdy właściciel ma jedno łowisko)
  i było widoczne oraz edytowalne z każdego z nich — w obu panelach wyłącznie z poziomu łowiska.
- Stanowisko mogło wymagać pozwolenia — w formularzu stanowiska operator wybierał pozwolenia, których posiadacz może
  je zarezerwować (lista obejmowała pozwolenia bieżące i przyszłe, z dopiskiem sezonu dla przyszłych), a akcje zbiorcze
  „Wymagaj pozwolenia” i „Zdejmij wymóg pozwolenia” ustawiały wymóg na wielu stanowiskach naraz, także na wszystkich.
  Wymóg był widoczny na liście stanowisk i w kalendarzu „Oferta”.
- Pozwolenie długoterminowe dostało opcjonalne limity rezerwacji — najwyżej N aktywnych rezerwacji naraz (1–99)
  i najwyżej X dób w miesiącu kalendarzowym (1–31), liczone łącznie dla wszystkich łowisk pozwolenia; lista pozwoleń
  pokazywała limity oraz liczbę stanowisk wymagających danego pozwolenia.
- Usługa dodatkowa mogła wymagać pozwolenia — w formularzu usługi operator wybierał pozwolenia (lista jak przy
  stanowiskach), a usługa z wymogiem była niedostępna dla osób bez takiego pozwolenia: wędkarz nie mógł jej wybrać,
  a obsługa łowiska dodawała ją do rezerwacji wyjątkiem z podanym powodem. Wymóg był widoczny na liście usług
  i w kalendarzu „Oferta”; gdy żadne wskazane pozwolenie nie obejmowało już łowiska, formularz i lista ostrzegały
  o nieaktualnym wymogu. Usługi wymagającej pozwolenia nie dało się ustawić jako obowiązkowej na stanowisku.
- Na ekranie „Cennik” łowisko ustawiało opłatę rezerwacyjną — kwotę za dobę, niezależną od liczby osób, płaconą
  przez każdego rezerwującego — oraz cenę dla posiadaczy pozwoleń długoterminowych: opłata stanowiskowa (stawki
  i dopłaty) pełna, zniesiona albo obniżona o procent lub o kwotę za dobę. Rozbicie ceny pokazywało opłatę
  rezerwacyjną i zniżkę posiadacza osobnymi pozycjami, a nowe rezerwacje zapisywały opłatę rezerwacyjną
  w zamrożonych warunkach.
- Kalendarz „Oferta” dostał przełącznik „Bez pozwolenia / Posiadacz pozwolenia”, pokazujący ceny z opłatą
  rezerwacyjną dla wybranej grupy; w widoku bez pozwolenia stanowiska wymagające pozwolenia miały komórki
  „dla posiadaczy”.
- Portal pokazywał opłatę rezerwacyjną osobną linią pod „ceną od”, a zakładka „Cennik” — sekcję „Opłaty” z opłatą
  rezerwacyjną i ceną dla posiadaczy pozwoleń długoterminowych.
- Obsługa łowiska wpisywała pozwolenie sprzedane wędkarzowi poza systemem (ekran „Pozwolenia” łowiska) — z danymi
  wędkarza, imieniem dziecka dla pozwolenia dziecięcego, numerem nadawanym automatycznie jako „rok/kolejny” albo
  wpisanym z papierowego pozwolenia oraz opcjonalną ceną uzgodnioną z powodem. System pilnował limitu sprzedaży,
  sezonu i jednego pozwolenia danego rodzaju na osobę.
- Wędkarz dostawał mail z prośbą o potwierdzenie pozwolenia (albo powiadomienie, gdy łowisko nie wymagało
  potwierdzeń); strona „Potwierdź” potwierdzała naraz oczekujące rezerwacje i pozwolenia, a link „Zrezygnuj / To nie
  ja” pozwalał zrezygnować z pozwolenia przed początkiem jego ważności albo zgłosić pomyłkę.
- Obsługa mogła potwierdzić, anulować (bez wpłaty) albo oznaczyć jako zwrócone (wpłatę oddano) pozwolenie przed
  początkiem jego ważności; lista rodzajów pozwoleń pokazywała liczbę sprzedanych wobec limitu, a podgląd wędkarza —
  jego pozwolenia.
- Wędkarze stali się wspólni dla łowisk tego samego właściciela. Przy rezerwacji i wpisie pozwolenia obsługa
  wybierała także wędkarza z innego łowiska właściciela: podpowiedź pokazywała jego dane kontaktowe i nazwę łowiska,
  bez notatek, rezerwacji i pozwoleń tamtego łowiska. Pierwszy zapis w nowym łowisku dodawał go jako nowego wędkarza
  tego łowiska, z prośbą o potwierdzenie i dokumentami tego łowiska.
- Strona „Wędkarze” dostała zakładkę „Z innych łowisk właściciela” z akcją „Dodaj do łowiska”.
- Pozwolenie kupione w jednym łowisku na kilka jezior było widoczne przy wędkarzu w każdym łowisku, które obejmowało.
  Reguła „jedno pozwolenie danego rodzaju na osobę” i wymóg własnego pozwolenia opiekuna liczyły pozwolenia ze
  wszystkich łowisk właściciela.
- Rezerwacja zakładana przez obsługę łowiska rozpoznawała pozwolenie wędkarza: wędkarz z aktywnym pozwoleniem
  obejmującym łowisko i cały pobyt dostawał cenę posiadacza i usługi odblokowane pozwoleniem, a stanowisko
  wymagające pozwolenia przyjmowało go w granicach limitów rezerwacji pozwolenia. Bez pasującego pozwolenia albo
  po wyczerpaniu limitu obsługa mogła zarezerwować stanowisko wyjątkiem z podanym powodem. Formularz pokazywał
  rozpoznane pozwolenie i pozostały limit, kalendarz oznaczał rezerwacje posiadaczy, a lista rezerwacji dostała
  filtr posiadaczy pozwoleń; pozwolenie zapisywało się w zamrożonych warunkach rezerwacji.

### Zmienione
- Anulowanie i zwrot pozwolenia ostrzegały o aktywnych rezerwacjach zawartych na to pozwolenie (rezerwacje
  zostawały bez zmian), a lista „Do kontaktu” pokazywała je przy pozwoleniu.
- Anulowanie albo zwrot własnego pozwolenia opiekuna anulowało (zwracało) także jego pozwolenia dla dzieci, chyba że
  opiekun miał inne własne pozwolenie; okno akcji operatora i strona rezygnacji wędkarza wymieniały pozwolenia dzieci,
  które pójdą za opiekunem.
- Zmiana firmy łowiska albo właściciela firmy ostrzegała przed zapisem o aktywnych i oczekujących pozwoleniach związanych
  z łowiskiem — przeniesienie nie przypisywało ich nowemu właścicielowi.
- Strona potwierdzenia z maila mówiła o pozwoleniu, rezerwacji albo obu — zależnie od tego, co czekało na potwierdzenie;
  ponowne kliknięcie, gdy nic już nie czekało, dawało neutralne „Potwierdzenie przyjęte”.
- Lista „Do kontaktu” stała się osobnym ekranem łowiska, wspólnym dla rezerwacji i pozwoleń, z kolumną rodzaju;
  licznik przy „Rezerwacjach” pokazywał już tylko rezerwacje wygasające w ciągu doby.
- Sekcja ustawień sprzedaży „Rezerwacje” nazywała się „Rezerwacje i pozwolenia” — wymóg potwierdzenia przez wędkarza
  obejmował także pozwolenia.
- Numer budynku w adresie łowiska stał się opcjonalny — łowisko bez numeru dało się zapisać, a adres
  i podgląd mapy wyświetlały się bez niego, także po wyczyszczeniu numeru w trakcie edycji.
- Właściciel łowiska wynikał z jego firmy — zmiana firmy łowiska albo właściciela firmy przenosiła łowiska
  do nowego właściciela, a pola „Łowisko wprowadzone przez” i „Firma wprowadzona przez” zastąpiło pole
  „Właściciel”.
- Łowiska, których właściciel różnił się od właściciela ich firmy, przeszły po aktualizacji do właściciela
  firmy — operator widział je w panelu razem z tą firmą.
- Formularz pozwolenia długoterminowego: sezon (od–do) stał się wymagany, opis opcjonalny, a puste pole limitu
  sprzedaży oznaczało brak limitu (wartość 0 przestała być przyjmowana).
- Lista pozwoleń długoterminowych pokazywała zakres łowisk, sezon, cenę w formacie kwoty, limit i flagę „dla dziecka”;
  aktywne pozwolenia były na początku listy.
- Pozwolenie, którego wszystkie łowiska usunięto, znikało z list i liczników, a po przywróceniu łowiska wracało
  w niezmienionym stanie.

### Usunięte
- Pole „Pozwolenia długoterminowe” w formularzu stanowiska razem z dotychczasowymi przypisaniami stanowisk do pozwoleń.

### Bezpieczeństwo
- Limity prób logowania w portalu i panelach, limit stron otwieranych z linków o rezerwacji oraz adres IP
  zapisywany przy zgodach przestały polegać na adresie, który przeglądarka mogła sama podać — dotąd dało się
  je obejść, podając za każdym razem inny adres.
- Logowanie dostało limit nieudanych prób na konto: po 10 nieudanych próbach w 15 minut, z dowolnych adresów,
  konto było chwilowo blokowane — także wtedy, gdy adres e-mail wpisano z akcentami albo znakami pełnej szerokości.
- Rejestracja w portalu dostała limit liczby prób.
- biblioteka składania wiadomości e-mail zaktualizowana do wersji z poprawką podatności, przez którą do wysyłanej
  wiadomości dało się wstrzyknąć dodatkowe nagłówki (CVE-2026-45070)
- PHP zaktualizowany do wersji 8.4.28 z poprawkami krytycznych podatności (m.in. zdalnego wykonania kodu
  przez obsługę sesji i stref czasowych — CVE-2026-115560, CVE-2026-129496).
- Zaktualizowane biblioteki aplikacji (framework, panele administracyjne, komponenty obsługi żądań, tras, poczty
  i oczyszczania treści HTML) do wersji z poprawkami zgłoszonych podatności.
- Po poprawieniu adresu e-mail wędkarza linki „Zrezygnuj / to nie ja” wysłane na stary adres przestawały działać —
  obca osoba z pomylonym adresem nie mogła już anulować cudzej rezerwacji ani pozwolenia.
- Jeden adres e-mail dostawał z portalu najwyżej 20 wiadomości o rezerwacjach i pozwoleniach na dobę, także gdy
  łowisko nie wymagało potwierdzenia.
- Kliknięcie „To nie ja” albo poprawka adresu w trakcie potwierdzania linkiem nie przegrywały już z potwierdzeniem.
- Strony otwierane z linków w mailach nie były zapisywane w pamięci podręcznej przeglądarki.
- Lista „Do kontaktu” pokazywała rezerwacje i pozwolenia wyłącznie osobom z dostępem do ich list.

### Poprawione
- Administrator mógł utworzyć łowisko w panelu administratora dla dowolnej firmy — wcześniej zapis kończył
  się błędem, a łowisko utworzone przez administratora nie pojawiało się w panelu właściciela firmy.
- Dwie rezerwacje zapisywane jednocześnie na różnych stanowiskach nie przekraczały już limitu rezerwacji pozwolenia
  ani liczby egzemplarzy usługi.
- Zmiana samej ceny uzgodnionej w rezerwacji posiadacza nie żądała powodu wyjątku i zachowywała pozwolenie z ceną
  posiadacza, także gdy pozwolenie anulowano po rezerwacji.
- Zakładka „Z innych łowisk właściciela” na stronie „Wędkarze” nie pokazywała już, czy wędkarz połączył konto
  w innym łowisku.
- Po dodaniu pozwolenia komunikat mówił, że mail nie wyszedł i pozwolenie trafiło na listę „Do kontaktu”, zamiast
  zawsze zapewniać o wysłaniu.
- Filtr rodzaju na liście pozwoleń łowiska pokazywał tylko rodzaje sprzedane w tym łowisku, każdy raz.
- Formularz rezerwacji wymagał powodu wyjątku dokładnie wtedy, gdy wymagał go zapis; przy zmianie samej ceny
  uzgodnionej pokazywał pozwolenie zapisane w rezerwacji i nie zgłaszał naruszenia wymogu pozwolenia.
- Pozwolenie dziecka sprzedawane w chwili anulowania pozwolenia opiekuna nie zostawało już aktywne bez opiekuna.
- Jednoczesne wpisanie pozwolenia dziecka i rezerwacji tego samego wędkarza nie kończyło się już błędem.
- Adnotacja o anulowaniu pozwolenia dziecka razem z pozwoleniem opiekuna była zawsze w języku portalu, niezależnie od
  języka panelu operatora.

## [0.0.2] - 2026-10-21

### Bezpieczeństwo
- PHP zaktualizowane do 8.4.27 z poprawkami krytycznych podatności php2shell (CVE-2026-109618,
  CVE-2026-109619); obraz produkcyjny nie zbuduje się już na wersji PHP bez tej łatki
- biblioteka odczytu plików YAML zaktualizowana do wersji z poprawką podatności, przez którą jeden
  spreparowany dokument mógł zawiesić proces aplikacji (CVE-2026-109413)

### Dodane
- podpowiedź istniejącego wędkarza przy zakładaniu rezerwacji — gdy wpisane imię i nazwisko albo telefon pasują do
  wędkarza łowiska, formularz (także krótki formularz w kalendarzu) pokazuje go z przyciskiem „Użyj tego wędkarza",
  dzięki czemu jego rezerwacje nie rozpraszają się na kilka rekordów

### Poprawione
- kalendarz rezerwacji reagował na kliknięcie z opóźnieniem — kliknięty dzień od razu pokazuje kształt
  zaznaczenia, pasek rezerwacji albo blokady przyciemnia się od razu, a zaznaczenie wraca z serwera szybciej
- kalendarz rezerwacji przy wielu stanowiskach miał własny pasek przewijania — teraz przewija się cała strona
- w panelach na serwerze nie ładował się dodatkowy arkusz stylów i ikona karty (przeglądarka blokowała je
  jako treść niezabezpieczoną)
- kalendarze (rezerwacje, oferta, kalendarz portalu) zwalniały wraz z liczbą stanowisk — odpowiadają szybciej,
  a czas reakcji nie rośnie już z każdym kolejnym stanowiskiem
- kalendarz rezerwacji liczy cenę tylko dla wolnych, nadchodzących dób, kliknięcie w pasek rezerwacji albo blokady
  odświeża tylko okienko z akcjami, a widok telefonu ładuje się wyłącznie na telefonie — kliknięcia są szybsze
- formularz rezerwacji wyceniał pobyt kilka razy przy każdym odświeżeniu — teraz raz, więc podgląd ceny i zapis
  z kalendarza są szybsze

## [0.0.1] - 2026-10-12

### Dodane

- Łowisko ma nową zakładkę **„Wędkarze"** zaraz za „Rezerwacjami": lista wędkarzy, dla których założono rezerwację,
  z kontaktem, informacją, czy dane są wpisane ręcznie, czy pochodzą z potwierdzonego konta, liczbą aktywnych rezerwacji i najbliższym
  pobytem. Listę można przeszukać (imię i nazwisko, e-mail, telefon) i przefiltrować (stan danych, nadchodząca
  rezerwacja, „Do kontaktu"), a podgląd wędkarza pokazuje jego rezerwacje w tym łowisku z przejściem do szczegółów.
- Właściciel łowiska może teraz opisać, czym handluje: na nowym ekranie „Sprzedaż i sezony"
  ustawia godzinę rozpoczęcia i zakończenia doby wędkarskiej oraz strefę czasową, w której ta
  doba jest liczona. Doba trwa od godziny do godziny dnia następnego, więc przechodzi przez
  północ — a w weekend zmiany czasu jest wciąż jedną dobą, choć trwa o godzinę krócej
  albo dłużej.
- Na tym samym ekranie właściciel wyznacza okresy, w których łowisko sprzedaje. Poza nimi nie
  da się kupić nic, nawet gdy stanowisko jest wolne, a łowisko bez ani jednego okresu nie
  sprzedaje wcale. Okresy nie mogą na siebie zachodzić ani kończyć się przed swoim początkiem —
  sprzeczność wychodzi przy zapisie, a nie dopiero u wędkarza.
- Odmowa sprzedaży mówi teraz, dlaczego termin jest niedostępny: czy wypada przed sezonem,
  po nim, czy łowisko nie ma jeszcze ustawionej sprzedaży. Ostatnie pozwolenie na jedną dobę
  kupuje się na przedostatni dzień okresu, bo doba rozpoczęta ostatniego dnia kończyłaby się
  już po jego zamknięciu.
- Stanowisko ma teraz pojemność: maksymalną liczbę wędkujących i maksymalną liczbę osób
  łącznie z niełowiącymi. Liczba wędkujących jest wymagana przy zapisie, a liczba osób nie może
  być od niej mniejsza.
- Administrator prowadzi wspólny dla całego portalu słownik cech stanowisk — tak/nie, liczba
  z jednostką albo wybór z listy. Właściciel wypełnia te cechy na swoich stanowiskach, a formularz
  sam pokazuje każdą cechę dopisaną do słownika. Cecha pozostawiona pusta znaczy „nie wiadomo",
  a nie „nie ma".
- Właściciel może zakładać grupy stanowisk i przypisywać do nich stanowiska — jedno stanowisko
  może należeć do wielu grup naraz. Grupa nosi własny opis: dojazd, charakterystykę brzegu
  i wszystko, czego nie da się zapisać jedną cechą.
- Cechę da się ustawić wielu stanowiskom naraz: zaznacza się je na liście albo wywołuje działanie
  z poziomu grupy. Przed zapisem widać, ilu stanowisk dotyczy.
- Właściciel łowiska może zablokować sprzedaż na wybranych stanowiskach w zadanym terminie —
  na całym łowisku, w grupie, na stanowiskach z daną cechą albo wskazanych ręcznie — z powodem
  i decyzją, czy wędkarz ten powód zobaczy. Termin może być otwarty, „do odwołania". Doba, która
  wchodzi w blokadę choćby częścią, jest niesprzedawalna.
- Osobno od blokady da się na czas określony zawiesić jedną cechę tak/nie stanowiska (np. pomost
  albo wjazd) bez zmiany jej wartości — po upływie terminu wszystko wraca samo. Stanowisko
  z zawieszoną cechą nadal się sprzedaje, tylko bez niej.
- Lista stanowisk objętych wpisem jest przeliczana z wybranego kryterium i można ją poprawić
  ręcznie przed zapisem. Zapisana lista nie zmienia się sama: stanowisko dodane później nie
  wchodzi do istniejącej blokady, a panel ostrzega o tym przy jego zakładaniu, wskazując wpisy,
  które go nie obejmują.
- Właściciel łowiska może ograniczyć, **jaki pobyt** wolno u niego kupić. Na nowym ekranie
  „Reguły sprzedaży" ustawia najkrótszy i najdłuższy pobyt liczony w dobach; puste pole znaczy
  „bez granicy". Łowisko bez żadnej z tych reguł sprzedaje pobyty dowolnej długości.
- Weekend można sprzedawać wyłącznie w całości. Właściciel zaznacza doby, które idą razem — każda
  pokazana jako pobyt od godziny do godziny („pt 15:00 → sob 15:00"), więc widać, że weekend od
  piątku do niedzieli to dwie doby, a nie trzy dni. Wędkarz nie kupi samej soboty: musi wziąć cały
  weekend, sam albo z dobami przed nim i po nim. Doba niedzielna sprzedaje się jak zwykły dzień.
- Terminy świąteczne z konkretnymi datami też można sprzedawać wyłącznie w całości. Przy każdym
  widać wyliczony pobyt („czw 30.04 15:00 → nd 3.05 15:00 · 3 doby"), żeby nie pomylić ostatniej
  doby z dniem wyjazdu. Święta mogą na siebie zachodzić i zachodzić na weekend — zlewają się wtedy
  w jeden większy pakiet, który również sprzedaje się w całości.
- Pobyt obejmujący święto nie podlega najkrótszej długości pobytu: trzydobowa majówka sprzedaje się
  także tam, gdzie zwykle wymagane jest pięć dób. Sam weekend takiego wyjątku nie daje.
- Gdy blokada wyłączy część dób pakietu, resztę nadal można kupić — wyłączone doby po prostu z niego
  wypadają, zamiast unieważniać cały weekend czy całe święto.
- Każdy okres sprzedaży może mieć własną przedsprzedaż: okno, w którym wolno kupować doby tego
  sezonu, zanim wejdzie on w normalną sprzedaż. Właściciel może wymagać, żeby zakup w oknie obejmował
  co najmniej zadaną liczbę dób — wymaganie dotyczy każdego zakupu dób tego sezonu w czasie otwartego
  okna, więc pojedynczej doby wtedy nie kupi. Osobny przełącznik decyduje, czy święta sprzedawane
  w całości są z tego wymagania wyjęte; domyślnie są.
- Właściciel ustawia horyzont sprzedaży — jak daleko w przód wędkarz może kupować. Doba
  rozpoczynająca się dokładnie tyle dni od dziś jeszcze się sprzedaje. Okno przedsprzedaży jest
  wyjątkiem właśnie od horyzontu: pozwala kupić doby dalej, niż on sięga.
- Odmowa sprzedaży pobytu mówi wprost, co jest nie tak: pobyt za krótki, za długi, przerwany
  weekend, przerwane święto, data poza horyzontem albo zakup poniżej minimum przedsprzedaży.
  Przy przerwanym pakiecie wędkarz widzi pełny zakres dób, które musi objąć.
- Panel ostrzega przy zapisie o konfiguracji, której nie da się kupić albo która prawie na pewno
  jest pomyłką: najkrótszy pobyt dłuższy niż weekend, najdłuższy pobyt krótszy niż pakiet
  sprzedawany w całości, okno przedsprzedaży otwierające się po starcie sezonu, przedsprzedaż
  na łowisku bez horyzontu oraz święto, które po skróceniu sezonu wypadło poza sprzedaż. Zapis
  przechodzi — porządkowanie sezonu w dowolnej kolejności zostaje możliwe.
- Właściciel łowiska ustala **ceny**: na nowym ekranie „Cennik" prowadzi dwie listy — stawki
  i dopłaty. Stawka zastępuje cenę doby, dopłata się do niej dodaje, a wszystkie pasujące dopłaty
  sumują się.
- Stawka ma tylko kwoty i daty: kwotę za osobę łowiącą, kwotę za osobę towarzyszącą oraz okres,
  od kiedy i do kiedy obowiązuje. Większości łowisk wystarczy jedna taka stawka i jedna dopłata.
- Wszystkie warunki niesie dopłata: zakres dat, wybrane doby tygodnia, „tylko przy obsadzie N"
  oraz **dla kogo** ma się naliczyć. To dopłatą liczy się więcej za weekend — cena bazowa zostaje
  wtedy widoczna jako cena bazowa, a różnica jako różnica.
- Warunek liczy się osobno dla każdej doby, więc dopłata „czwartek–niedziela" przy pobycie od środy
  do piątku nalicza się za czwartek i piątek, a nie za cały pobyt ani za nic.
- Dopłata może obciążać samych łowiących (domyślnie), wszystkich uczestników albo same osoby
  towarzyszące. „Tylko przy obsadzie N" liczy przy tym samych łowiących, więc dopłata za wyłączność
  stanowiska nie znika przez to, że wędkarz przyjechał z kimś.
- Gdy do doby pasuje kilka stawek, wygrywa **tańsza dla wędkarza**. Zapis przechodzi bez błędu —
  to, co naprawdę wychodzi w cenie każdej doby, pokaże kalendarz podglądowy.
- Nowy cennik wprowadza się stawką z datą „obowiązuje od" i pustym „obowiązuje do". Poprzednia
  stawka **domyka się sama** na dzień wcześniej, a właściciel dostaje o tym powiadomienie.
  Stawka z obiema datami niczego nie domyka — jest wstawką w istniejący cennik.
- Regułę można **zawiesić** zamiast usuwać — zostaje w cenniku i wraca jednym kliknięciem.
- Osoba towarzysząca wycenia się drugą kwotą na tej samej stawce: 0,00 zł znaczy „za darmo",
  a puste pole znaczy, że doby nie da się sprzedać nikomu, kto przyjeżdża z osobą towarzyszącą.
- Zakup w otwartym oknie przedsprzedaży może być tańszy: przy okresie sprzedaży ustawia się
  procentową **obniżkę ceny**. Zdejmuje się ją od każdej doby osobno, od stawki wraz z dopłatami,
  i wędkarz widzi ją przy każdej dobie.
- Doba w otwartym sezonie, do której nie pasuje żadna stawka, jest **niesprzedawalna** — nie
  darmowa. Wędkarz dostaje wtedy czytelną odmowę, a operator ostrzeżenie już przy zapisie cennika,
  ze wskazaniem doby, dla której stawki zabrakło. Osobny komunikat mówi, gdy stawka istnieje,
  ale nie ma kwoty za osobę towarzyszącą — bo wtedy poprawia się jedno pole, a nie dopisuje regułę.
- Odpowiedź „czy tę ofertę da się kupić i ile kosztuje" powstaje w jednym miejscu, razem
  z rozbiciem ceny na doby i osoby. To ono zasili kalendarz podglądowy i przyszły koszyk, więc
  wędkarz i operator zobaczą tę samą kwotę i to samo uzasadnienie.
- Właściciel ma **kalendarz podglądowy**: nowy ekran „Kalendarz" pokazuje siatkę stanowisk i dób,
  a w każdej komórce — czy pobyt da się kupić, po jakiej cenie i za ile dób. To jedyny ekran
  konfiguracji, na którym niczego się nie wypełnia: pokazuje skutek wszystkich pozostałych.
- Widok otwiera się na **właściwym sezonie**, a nie na „najbliższych 30 dniach": gdy dziś jest poza
  sezonem, kalendarz przeskakuje na początek najbliższego przyszłego. Okno przesuwa się o miesiąc
  albo tydzień, w granicach wybranego sezonu.
- Kontrolki nad siatką pozwalają policzyć ofertę dla **dowolnego składu**: liczby łowiących, liczby
  osób towarzyszących i zadanej długości pobytu. Domyślnie pokazujemy „ceny od" — jeden łowiący
  i najkrótszy pobyt, jaki wolno kupić.
- W kalendarzu widać wreszcie rzeczy, których nie pokazywał żaden formularz: **zlewanie
  i przycinanie pakietów** (doba w środku pakietu mówi, od której doby zacząć), złożenie ceny ze
  stawki i dopłat oraz dziury w cenniku.
- Stanowisko wycofane ze sprzedaży zajmuje wiersz **jednym komunikatem**, zamiast trzydziestu razy
  powtarzać tę samą przyczynę.
- Podpowiedź przy zablokowanej dobie podaje **zasięg blokady** — ile stanowisk objęła i po czym je
  wybrano. To najłatwiejszy do przeoczenia błąd konfiguracji: blokada na piętnaście miejsc zamiast
  pięciu.
- Kalendarz pokazuje też **bałagan w cenniku**: licznik przy dobie, do której pasuje więcej niż
  jedna stawka (także gdy mają identyczne kwoty), oraz listę stawek, które nie wygrywają nigdzie
  w swoim okresie.
- Łowisko bez godzin doby, bez okresu sprzedaży albo bez stanowisk dostaje **komunikat, czego
  brakuje i dokąd pójść**, zamiast siatki samych odmów.
- Stawka w cenniku może mieć **nazwę**, np. „Cennik 2026". Nazwa jest opcjonalna i nie zmienia
  ceny — pokazuje się w nagłówku wiersza, w powiadomieniu o domknięciu poprzedniej stawki,
  w rozbiciu ceny i na kalendarzu. Stawka bez nazwy nadal pokazuje się kwotą.
- Usługa dodatkowa ma **jednostkę rozliczenia**: „za dobę" (cena razy liczba dób pobytu i liczba
  egzemplarzy — łódka, hamak, postawienie przyczepy) albo „za pobyt" (cena razy liczba egzemplarzy —
  pellet, drewno). Lista usług pokazuje cenę z jednostką, np. „20,00 zł / doba".
- Usługa może być **bezpłatna**: cena 0,00 pokazuje się jako „bezpłatna", a usługa nadal ma limit
  egzemplarzy.
- Usługa ma pole **„Dostępna na"**: całe łowisko (każde stanowisko, także dodane później) albo
  wybrane stanowiska. Usługa „wybrane stanowiska", której nie przypięto nigdzie, jest niedostępna
  i formularz oraz lista o tym ostrzegają. Zmiana na „całe łowisko" odpina usługę od stanowisk —
  po potwierdzeniu z podaną liczbą przypięć.
- Usługę można powiązać z **wymaganymi cechami stanowiska** typu tak/nie, np. przyczepę z wjazdem
  pojazdem. Na stanowisku, które takiej cechy nie ma, nie ma jej wypełnionej albo ma ją zawieszoną
  ograniczeniem, usługa jest niedostępna — w przypadku ograniczenia tylko na jego czas.
- Działania **„Przypnij usługę"** i **„Odepnij usługę"** na liście stanowisk i przy każdej grupie
  stanowisk: usługa trafia na wszystkie zaznaczone stanowiska naraz (od razu z oznaczeniem
  „obowiązkowa" albo bez), a pozostałe usługi tych stanowisk zostają bez zmian. Po przypięciu widać,
  na ilu stanowiskach usługa jest martwa z powodu brakującej cechy.
- Kalendarz pokazuje przy każdym stanowisku **plakietkę z liczbą jego usług**; gdy któraś jest
  w pokazywanym okresie niedostępna, plakietka zmienia kolor i dostaje dopisek „1 niedostępna".
  Po najechaniu widać listę usług z ceną, oznaczeniem „obowiązkowa", liczbą egzemplarzy i — przy
  niedostępnej — przyczyną wraz z datami ograniczenia. Ceny w komórkach kalendarza się nie zmieniły.
- Łowisko ma ekran **„Dokumenty"** z regulaminem i polityką prywatności. Każdy dokument ma wersje
  z tytułem, treścią i datą wejścia w życie; obowiązuje wersja, która weszła w życie najpóźniej, od
  północy tego dnia. Lista pokazuje, która wersja jest obowiązująca, zaplanowana, a która archiwalna,
  a gdy łowisko nie ma obowiązującego regulaminu — informuje o tym.
- Nową wersję dokumentu zaczyna się od kopii dowolnej wersji albo od szablonu. Data wejścia w życie
  podpowiada się na dziś plus 14 dni i musi być co najmniej jutrzejsza; dwie wersje jednego dokumentu
  nie mogą wejść w życie tego samego dnia. Od dnia wejścia w życie wersji nie da się zmienić ani
  usunąć — poza przełącznikami „wymagany przy zakupie" i „wymagany przy rejestracji na łowisku".
  Wersję zaplanowaną można edytować i usunąć.
- Podgląd szablonu dokumentu otwiera się w nowej karcie, tylko do odczytu, żeby móc skopiować z niego
  fragment do edytowanej wersji.
- Administrator prowadzi w panelu **szablony dokumentów** (regulaminy i polityki prywatności, dowolnie
  wiele). Łowiska widzą je tylko do odczytu. Zmiana albo usunięcie szablonu nie zmienia dokumentów
  łowisk. W systemie jest roboczy szablon regulaminu, oznaczony jako wymagający weryfikacji prawnej.
- Łowisko ma ekran **„Polityka zwrotu"**: dowolna liczba progów „co najmniej N dni przed pobytem →
  procent zwrotu". Brak progów pokazuje się jako „polityka nieustawiona", a polityka, która nigdy
  niczego nie zwraca, zapisuje się z ostrzeżeniem. Progi nie mogą się powtarzać, a zwrot nie może
  rosnąć w miarę zbliżania się pobytu.
- Dane łowiska mają cztery nowe pola: **karta wędkarska wymagana, liczba wędek w cenie, no-kill
  i zakaz ognisk** — w formularzu i w kreatorze zakładania łowiska. Każde można zostawić jako
  „nie podano", co nie oznacza „nie".
- Łowisko ma **kontakt dla wędkarzy** — telefon, e-mail i godziny kontaktu — oraz adresy strony WWW
  i strony na Facebooku, w formularzu i w kreatorze zakładania łowiska. Kontakt należy do łowiska,
  nie do firmy, więc każde łowisko jednej firmy może mieć własny numer. Błędny numer telefonu, adres
  e-mail albo link, który nie prowadzi na Facebooka, nie przejdzie zapisu.
- Każde łowisko dostało **stały adres strony w portalu**, tworzony z nazwy przy zakładaniu
  (np. „klasztorne") — zmiana nazwy łowiska go nie zmienia, a dwa łowiska o tej samej nazwie dostają
  różne adresy. Właściciel widzi go na stronie „Dane łowiska"; zmienić go może wyłącznie administrator,
  świadomie unieważniając stary adres. Województwa dostały stały segment adresu po polsku
  (np. „wielkopolskie").
- Właściciel **publikuje łowisko w portalu** przyciskiem „Opublikuj" na stronie „Dane łowiska"
  i może je z niego wycofać. Przed publikacją widzi listę braków — godziny doby, okres sprzedaży,
  stanowisko w sprzedaży, dziura w cenniku, telefon, opis, zdjęcie, mapa, obowiązujący regulamin —
  z odnośnikami do zakładek, na których je uzupełni. Braki nie blokują publikacji, z wyjątkiem
  województwa, bez którego łowisko nie ma adresu. Administrator widzi na liście łowisk, które są
  opublikowane, i może opublikować albo wycofać z portalu każde łowisko w panelu administratora.
- Powstał **publiczny portal wędkarza** w dwóch językach (PL i EN): strona główna z listą wszystkich
  opublikowanych łowisk ułożoną alfabetycznie (karta z akwenem, województwem, liczbą stanowisk
  w sprzedaży i oznaczeniem no-kill), strona „Dla łowisk" z kontaktem do portalu Fisherya, „Jak układamy listę",
  „Pliki cookie" oraz strony „Jak to działa", „Kontakt" i dokumentów prawnych z treścią w przygotowaniu.
  Każda strona ma własny adres w każdym języku, a przełącznik PL · EN prowadzi na tę samą stronę
  w drugim języku. Portal działa także na telefonie.
- Łowisko ma w portalu **stronę pod stałym adresem** (np. `/pl/wielkopolskie/klasztorne`)
  i **krótki adres wprost pod domeną** (np. `fisherya.com/klasztorne`), który prowadzi na stronę
  łowiska w języku odwiedzającego. Nieznany adres pokazuje stronę z listą łowisk.
- Strona łowiska ma dwie zakładki: **„Mapa i terminy"** (mapa łowiska, kalendarz, opis)
  i **„Szczegóły"** (akwen, „Zanim przyjedziesz", dojazd i udogodnienia, lista stanowisk w sprzedaży
  z grupami, pojemnością i cechami, łowisko w sieci). Obok obu zakładek stoi box z **„ceną od"**,
  telefonem do rezerwacji z przyciskiem „Zadzwoń", godzinami kontaktu i linkami do strony WWW
  i Facebooka łowiska; bez telefonu box pokazuje e-mail łowiska. Na telefonie przycisk „Zadzwoń"
  jest przyklejony do dołu ekranu. Pola, których łowisko nie wypełniło, się nie pokazują.
- **„Cena od"** — najniższa stawka za łowiącego za dobę od dziś do końca trwającego albo najbliższego
  sezonu, bez dopłat i usług — na stronie łowiska i na karcie listy łowisk; bez stawki widać „cennik
  w przygotowaniu".
- Strona łowiska ma **kalendarz terminów i cen**: siatkę stanowisk w sprzedaży na jeden tydzień
  z przewijaniem ‹ ›, w której każda doba pokazuje cenę najkrótszego pobytu i jego długość („130 zł ·
  1 doba", „520 zł · 4 doby", „z dopłatą"), „zacznij pt 12.06" w środku pakietu albo powód
  niedostępności. Nad siatką są przełączniki liczby łowiących, grup stanowisk i cech (np. pomost),
  pas pakietów sprzedawanych w całości i wyciąg zasad łowiska (doba, weekend i święta w całości,
  sezon, karta wędkarska, no-kill). Najechanie albo dotknięcie ceny pokazuje jej rozbicie z dopłatami
  i usługami obowiązkowymi. Na telefonie kalendarz ma pasek dób i listę stanowisk dla wybranej doby.
  Wybrany widok ma własny adres, który można komuś wysłać.
- Karta łowiska na stronie głównej pokazuje **linijkę najważniejszych zasad** (doba, weekend i święta
  w całości, karta wędkarska, no-kill).
- Portal, oba panele i ekrany logowania mają **ikonę Fisherya** na karcie przeglądarki i na ekranie
  głównym telefonu.
- Strona łowiska w portalu ma dwie nowe zakładki. **„Cennik"** pokazuje stawki za łowiącego z okresami
  obowiązywania (także przyszłymi sezonami), dopłaty pod nazwami łowiska z warunkiem („przy jednym
  łowiącym, doby czw→pon"), przedsprzedaż oraz usługi dodatkowe z jednostką, zasięgiem, wymaganą cechą
  stanowiska i oznaczeniem usług obowiązkowych; stawki zakończone, zawieszone i takie, które nigdy nie
  wygrywają, się nie pokazują. **„Dokumenty"** pokazuje dla każdego rodzaju dokumentu wersję obowiązującą
  dziś — regulamin, politykę prywatności i inne — z datą obowiązywania i treścią do rozwinięcia; rodzaj
  bez obowiązującej wersji nie ma sekcji.
- Łowisko może opublikować dokument rodzaju **„Inne"** z własnym tytułem (np. zasady biwakowania). Działa
  jak regulamin i polityka prywatności: ma wersje z datą wejścia w życie, a jedna z nich obowiązuje.
- Strona łowiska w portalu pokazuje **prawdziwe zdjęcia**: przy trzech i więcej — jedno duże i dwa małe
  z etykietą „Wszystkie zdjęcia · N", przy dwóch — po połowie, przy jednym — na całą szerokość; łowisko bez
  zdjęć nie ma nagłówka ze zdjęciami. Na telefonie zdjęcia są na końcu strony, w dwóch kafelkach z „+N".
- Kliknięcie zdjęcia albo mapy łowiska otwiera **podgląd na cały ekran** ze strzałkami, obsługą klawiatury,
  przesuwaniem palcem, licznikiem „3 / 12" i powiększaniem mapy na telefonie.
- Karta łowiska na stronie głównej ma **okładkę** — pierwsze zdjęcie galerii.
- Właściciel ustawia **kolejność zdjęć** przeciąganiem w panelu; pierwsze zdjęcie jest okładką.
- System przechowuje **rezerwacje stanowisk** razem z warunkami z chwili rezerwacji: ceną z rozbiciem na
  doby, usługami dodatkowymi, polityką zwrotu, cechami stanowiska, obowiązującymi dokumentami i danymi
  kontaktowymi wędkarza. Późniejsza zmiana cennika, polityki zwrotu czy stanowiska nie zmienia już
  zawartych rezerwacji.
- Tego samego terminu na tym samym stanowisku nie da się zarezerwować dwa razy, także gdy dwie osoby
  zapisują go w tej samej chwili. Zarezerwowana doba jest niedostępna do sprzedaży z komunikatem
  „Stanowisko jest w tym dniu już zarezerwowane".
- Obsługa łowiska może świadomie zarezerwować termin wbrew regułom sprzedaży, na zablokowanym stanowisku
  albo po cenie uzgodnionej z wędkarzem — zawsze z podanym powodem, który zostaje zapisany razem z osobą
  i chwilą decyzji. Wędkarz kupujący samodzielnie takich wyjątków nie dostaje.
- Usługi dodatkowe są wyceniane do rezerwacji według swojej jednostki (za dobę albo za pobyt), a usługa
  z ograniczoną liczbą egzemplarzy nie sprzeda się ponad stan w żadnej dobie pobytu.
- Anulowana albo wygasła rezerwacja zwalnia termin i egzemplarze usług, ale zostaje w historii. Zmiany
  rezerwacji trafiają do trwałego dziennika zmian, którego automatyczne sprzątanie nie usuwa.
- Łowisko ma nowy ekran **„Rezerwacje"** zaraz za kalendarzem: lista rezerwacji z wędkarzem, stanowiskiem,
  terminem, statusem, płatnością i kwotą, z zakładkami „Bieżące i nadchodzące", „Do kontaktu"
  i „Wszystkie" oraz wyszukiwaniem po wędkarzach tego łowiska. Plakietka przy pozycji pokazuje,
  ile rezerwacji czeka na potwierdzenie w ciągu doby albo na kontakt.
- Obsługa łowiska zakłada rezerwację na formularzu z danymi wędkarza (e-mail jest opcjonalny), wyborem
  stanowiska, terminu, liczby osób i usług dodatkowych oraz podglądem ceny. Gdy termin narusza reguły
  sprzedaży, formularz ostrzega i pozwala zarezerwować po podaniu powodu; cenę uzgodnioną też trzeba
  uzasadnić.
- Rezerwację można obejrzeć ze wszystkimi warunkami z chwili zawarcia i historią zmian, zmienić (termin,
  stanowisko, osoby, cena — zawsze z powodem), potwierdzić, oznaczyć płatność albo anulować z komunikatem
  do wędkarza. Anulacja trwającego pobytu wymaga dodatkowego potwierdzenia. Wędkarz dostaje mail
  o anulacji; rezerwacja bez adresu e-mail trafia na listę „Do kontaktu", z której obsługa odhacza
  załatwione sprawy. Kilka rezerwacji naraz da się potwierdzić, oznaczyć płatność albo anulować.
- Kalendarz łowiska ma dwie warstwy: **„Rezerwacje"** (domyślną) i **„Oferta"** (dotychczasowy podgląd
  cen i reguł). W warstwie rezerwacji widać paski rezerwacji na stanowiskach w kolorze statusu
  (potwierdzona, opłacona, do potwierdzenia z terminem, w toku), zablokowane doby, weekendy, dzisiejszy
  dzień oraz liczniki przyjazdów i wyjazdów dziś, niepotwierdzonych i „do kontaktu". Okno to tydzień
  albo dwa tygodnie, z filtrem grupy stanowisk i statusu.
- Kliknięcie dnia w kalendarzu wskazuje przyjazd, kliknięcie późniejszego dnia — wyjazd (nigdy przez dobę
  zajętą). W okienku nad kalendarzem widać przyjazd, wyjazd, liczbę dób i cenę, a z niego krótki formularz
  rezerwacji, przejście do pełnego formularza albo blokada terminu.
  Kliknięcie paska rezerwacji daje podgląd, edycję, potwierdzenie, oznaczenie płatności i anulację bez
  wychodzenia z kalendarza.
- Na telefonie kalendarz pokazuje pasek dni i listę stanowisk na wybrany dzień: wolne stanowisko podaje,
  do kiedy jest wolne i na ile dób maksymalnie, a krótki formularz nie pozwala zarezerwować dłużej.
- W podglądzie oferty zarezerwowana doba ma oznaczenie „zajęte".
- Wędkarz, dla którego łowisko założyło rezerwację z adresem e-mail, dostaje wiadomość z danymi
  rezerwacji, zasadami zwrotu i dwoma przyciskami: **„Potwierdź i połącz z kontem"** oraz **„Zrezygnuj /
  to nie ja"**. Potwierdzenie zakłada konto w Fisherya (albo łączy z istniejącym o tym adresie) i od razu
  potwierdza rezerwację; przy innym numerze telefonu niż w koncie wędkarz wybiera, którego numeru ma używać
  łowisko — także tylko dla tego łowiska. Rezygnacja anuluje rezerwację, a „to nie ja" wycofuje prośbę
  i przekazuje rezerwację obsłudze do sprawdzenia. Linki są jednorazowe, wygasają i mają limit prób.
- Obsługa łowiska po zapisie rezerwacji widzi zawsze ten sam komunikat o wysłanej prośbie — niezależnie
  od tego, czy wędkarz ma już konto. Prośby mają limit na adres i na łowisko; po przekroczeniu rezerwacja
  trafia na listę „Do kontaktu".
- Blokada sprzedaży albo wycofanie stanowiska, które trafiają na termin z rezerwacją, nie zapisują się po
  cichu: obsługa przechodzi do ekranu decyzji z listą objętych rezerwacji (wędkarz, termin, stanowisko,
  płatność) i dla każdej wybiera **„anuluj z pełnym zwrotem"** albo **„zostaw"** — pojedynczo albo dla
  wszystkich naraz, z opcjonalnym komunikatem do wędkarzy. Zmiana zapisuje się dopiero razem z decyzjami.
  Pobyty, które już trwają, nigdy nie trafiają na tę listę. Anulowani wędkarze dostają mail z komunikatem,
  a ci bez adresu e-mail trafiają na listę „Do kontaktu". Zostawiona rezerwacja jest widoczna w kalendarzu
  na zablokowanej dobie.
- Zawieszenie cechy stanowiska informuje, ilu rezerwacji dotyczy, bez wymuszania decyzji.
- Na ekranie „Sprzedaż i sezony" doszła sekcja **„Rezerwacje"**: łowisko może wymagać potwierdzenia
  rezerwacji ręcznej (domyślnie wyłączone) z oknem w godzinach (domyślnie 48) oraz włączyć pokazywanie
  zajętych dób w portalu. Przy włączonym potwierdzaniu rezerwacja czeka na potwierdzenie wędkarza albo
  obsługi, a niepotwierdzona w terminie sama wygasa, zwalnia stanowisko i wędkarz dostaje o tym mail.
  Zmiana ustawienia nie zmienia terminów rezerwacji już założonych.
- Kalendarz łowiska w portalu pokazuje **„Zajęte"** na zarezerwowanych dobach, jeśli łowisko włączyło
  pokazywanie zajętości — neutralnie, bez żadnych danych o rezerwującym, także w widoku na telefonie
  i w legendzie, gdy taka doba jest w tygodniu. Nad kalendarzem znika wtedy informacja o potwierdzaniu
  terminów telefonicznie. Przy wyłączonym ustawieniu portal wygląda jak dotąd.
- Administrator prowadzi w panelu **dokumenty Fisherya** — wersje regulaminu i polityki prywatności portalu,
  z językiem wiążącym, wersjami językowymi, rodzajem zmiany i datą ogłoszenia. Od dnia wejścia w życie wersji
  nie da się zmienić ani usunąć. Obowiązująca wersja pokazuje się na stronach „Regulamin" i „Polityka
  prywatności" portalu w języku odwiedzającego.
- Zakładanie konta — formularzem, w panelu i przez Google — wymaga zaakceptowania regulaminu i zapoznania się
  z polityką prywatności Fisherya. Przy Google zgody zaznacza się na osobnym ekranie, zanim konto powstanie.
  System zapisuje, kto, kiedy, w jakim miejscu i którą wersję (w którym języku) zaakceptował.
- Po potwierdzeniu rezerwacji wędkarz może połączyć konto Fisherya z łowiskiem: zalogować się na istniejące
  konto albo założyć nowe (hasłem albo przez Google) na adres z rezerwacji. Przy połączeniu akceptuje
  dokumenty łowiska oznaczone jako „wymagany przy połączeniu konta". Link z maila pozwala połączyć konto
  przez 14 dni; po zalogowaniu wędkarz wraca na tę samą stronę.
- Dokumenty łowiska mają rodzaj zmiany (redakcyjna, do wiadomości, wymagająca ponownej akceptacji) i datę
  ogłoszenia.

### Zmienione

- Rezerwacja zostawiona przy blokadzie albo zapisana wbrew regułom sprzedaży ma na pasku w kalendarzu trójkąt
  ostrzegawczy z opisem wyjątku.
- Panele mają teraz pełną szerokość, a lista rezerwacji jest bardziej zwarta: telefon i stan danych wędkarza stoją pod
  nazwiskiem, płatność pod statusem. Akcje wiersza we wszystkich tabelach obu paneli są w menu **⋮** na początku wiersza,
  więc widać je bez przewijania tabeli.
- Przycisk w mailu o rezerwacji brzmi **„Potwierdź rezerwację"** i potwierdza rezerwację jednym kliknięciem,
  bez zakładania konta. Połączenie z kontem jest osobnym, dobrowolnym krokiem.
- Lista rezerwacji (pod nazwiskiem), szczegóły i okienko w kalendarzu pokazują, czy dane wędkarza są „wpisane ręcznie",
  czy pochodzą z potwierdzonego konta — niezależnie od statusu rezerwacji.
- Przełącznik dokumentu łowiska „wymagany przy rejestracji na łowisku" nazywa się „wymagany przy połączeniu
  konta" i działa: wędkarz akceptuje taki dokument, łącząc konto z łowiskiem.

- Kalendarz rezerwacji w panelu i kalendarz w portalu wędkarza pokazują dni kalendarzowe podzielone na połowy:
  pasek rezerwacji zaczyna się w połowie dnia przyjazdu i kończy w połowie dnia wyjazdu, z ukośnymi końcami
  biegnącymi od rogu do połowy krawędzi komórki, więc nazwisko i ikony mieszczą się w pasku. Dzień wyjazdu
  jednego gościa jest od razu widoczny jako dzień, w którym może przyjechać następny. Pierwsze kliknięcie
  wskazuje dzień przyjazdu, drugie — dzień wyjazdu; kliknięcie w zaznaczony dzień wyjazdu przedłuża pobyt
  o kolejną dobę.
- Blokady działają i wyglądają jak rezerwacje: daty „od" i „do" to pierwsza i ostatnia doba, a blokada
  zaczyna się i kończy o godzinie doby, nie o północy. Formularz blokady pokazuje wynikające z tego godziny,
  a kalendarz panelu i portal rysują blokadę tym samym ukośnym, szarym i kreskowanym paskiem z powodem;
  w panelu po kliknięciu można ją edytować albo usunąć.
- Oznaczenie rezerwacji jako opłaconej od razu ją potwierdza — tak samo będzie przy płatności wędkarza online.
- Przełącznik „Łowiących" w portalu pokazuje co najmniej 1 i 2 łowiących, gdy stanowiska nie mają ustawionej
  pojemności.
- Kalendarz pamięta, gdzie użytkownik skończył — po powrocie z innej zakładki pokazuje tę samą warstwę,
  to samo okno (tydzień albo dwa tygodnie) i ten sam, także przyszły, zakres dat.
- Formularze rezerwacji (krótki w kalendarzu i pełny) pokazują obok liczby dób datę i godzinę przyjazdu
  oraz wyjazdu, przeliczane na bieżąco; krótki formularz ma w nagłówku stanowisko („Rezerwacja stanowiska: 7").
- „Zapisz i otwórz pełny formularz" w krótkim formularzu zapisuje rezerwację z wpisanych danych i od razu
  otwiera jej pełną edycję — nic z wpisanego nie przepada.
- Kalendarz rezerwacji w panelu wygląda i działa jak w projekcie: kliknięcie dnia otwiera okienko
  nad wierszem zaznaczenia (albo pod nim, gdy brakuje miejsca), bez rozsuwania wierszy; kliknięcie w dzień
  przyjazdu, Esc albo kliknięcie poza kalendarzem je zamyka. W pustych dobach widać szarą cenę pobytu albo „zacznij …", na paskach rezerwacji —
  nazwisko, liczbę osób, status i kwotę rezerwacji, a niepotwierdzone mają zegar i godzinę wygaśnięcia.
  Domyślnie widać dwa tygodnie, tydzień jest do wyboru, strzałki ‹ › przesuwają kalendarz o tydzień w obu
  widokach, jest przycisk „Dziś" i nawigacja strzałkami z klawiatury.
- „Zablokuj…" w kalendarzu przy kolizji z rezerwacją prowadzi na ekran decyzji zamiast odmawiać.
- Liczniki nad kalendarzem (przyjazdy i wyjazdy dziś, niepotwierdzone, do kontaktu) filtrują po kliknięciu,
  doszły filtr „wymagają reakcji" i przycisk „Nowa rezerwacja".
- Na telefonie lista dnia dzieli się na przyjazdy, wyjazdy, aktualnie na łowisku i wolne stanowiska; wolne
  stanowisko otwiera arkusz z wyborem liczby dób, terminem i ceną, a potem formularz z danymi wędkarza.
- Formularze rezerwacji pokazują cenę z rozbiciem (stawka, dopłaty, obniżka, usługi, suma), która przelicza
  się także po dodaniu albo zmianie usługi. Pole powodu rezerwacji wbrew regułom pojawia się dopiero wtedy,
  gdy termin naprawdę łamie reguły, razem z ich listą. Usługa niedostępna na stanowisku albo w terminie jest
  oznaczona ostrzeżeniem z przyczyną przed zapisem; obsługa może ją dodać z podanym powodem, chyba że
  zabrakło wolnych egzemplarzy.
- Edycja rezerwacji ma dwa wejścia: szybką edycję w okienku (jak „Zarezerwuj…") i pełną edycję na osobnej
  stronie z usługami, ceną uzgodnioną i zapisanymi wyjątkami. Zmiana samego kontaktu albo notatki nie
  przelicza już ceny, a wcześniejsze wyjątki, polityka zwrotu i dokumenty zostają przy rezerwacji.
- Niepotwierdzona rezerwacja wygasa najpóźniej w chwili rozpoczęcia pobytu — rezerwacja na dziś nie wygaśnie
  w trakcie trwającego pobytu.
- Pole „E-mail" w formularzach rezerwacji nie ma już dopisku „(opcjonalnie)".
- Portal ma białe tło, na którym odcinają się ramki: wyciąg zasad nad kalendarzem, box z ceną (z cieniem)
  i opisy grup. Kalendarz dostał kolory z projektu — nagłówek dni z wyróżnioną sobotą i niedzielą, ceny
  w kolorze akcentu, linie siatki w obu kierunkach, legendę tylko z tym, co jest w tygodniu — a nawigacja
  tygodnia i wybór liczby łowiących stoją w nagłówku sekcji. Zasady nad kalendarzem mają pogrubione etykiety.
- Cennik i lista stanowisk to na komputerze tabele z nagłówkami kolumn, a na telefonie czytelne wiersze
  listy. Pasek zakładek strony łowiska nie pokazuje już zbędnego pionowego suwaka.
- Formularz danych łowiska w panelu (także w kreatorze) ma sekcje na pełną szerokość w kolejności strony
  łowiska w portalu — adres z mapą obok, kontakt, akwen, zasady dla wędkarza, udogodnienia, mapa, galeria
  w kafelkach i rozliczenia — zamiast sztywnych dwóch kolumn z pustym miejscem.
- Strona „Dane łowiska" pokazuje wszystkie dane z formularza w tych samych sekcjach i tej samej kolejności,
  w tym opis, dojazd, akwen, zasady dla wędkarza, udogodnienia, ryby, mapę, galerię i rozliczenia.
- Portal pokazuje zdjęcia w rozmiarze dopasowanym do ekranu zamiast pełnych plików z telefonu, więc strona
  łowiska i lista ładują się szybciej, także przy słabym zasięgu. Małe zdjęcie nie jest sztucznie powiększane.
- Zdjęcia wgrywane do galerii i mapy są zmniejszane już w przeglądarce, a zdjęcie pionowe z telefonu
  wyświetla się we właściwej orientacji.
- ⚠️ Zdjęcia galerii i mapy wgrane przed tą zmianą nie są przenoszone — trzeba je wgrać ponownie w panelu.
- **Po zalogowaniu** (hasłem, przez Google, po kodzie weryfikacyjnym, po rejestracji i potwierdzeniu
  adresu) użytkownik trafia prosto do swojego panelu — administrator do panelu administratora,
  pozostali do panelu łowiska — zamiast na pośrednią stronę powitalną.
- Nazwa łowiska musi mieć **co najmniej 3 znaki** — powstaje z niej adres strony łowiska w portalu.
- Na konto założone wcześniej hasłem można teraz zalogować się przez Google tym samym adresem —
  Google zostaje dowiązany do konta, a hasło dalej działa. Wymaga to, żeby Google potwierdzał
  adres; po zalogowaniu obowiązuje kod weryfikacyjny wysłany na adres konta. Konto, którego adresu
  nigdy nie potwierdzono, przejmuje właściciel skrzynki — dotychczasowe hasło przestaje działać,
  a nowe można ustawić przez „Nie pamiętasz hasła?".
- Lista kont w panelu administratora pokazuje, jak konto się loguje („Hasło", „Google",
  „Google + hasło"), i pozwala filtrować po tym.
- Każde konto oznaczone jako administrator dostaje przy każdym wdrożeniu komplet uprawnień panelu
  administratora — nowe sekcje panelu (np. „Szablony dokumentów") są widoczne od razu, bez ręcznego
  uruchamiania komendy. Konto, któremu odebrano status administratora, traci te uprawnienia przy
  najbliższym wdrożeniu.
- Łowisko bez ustawionej strefy czasowej liczy doby, horyzont sprzedaży, blokady, zwroty i daty
  dokumentów wszędzie w tej samej strefie domyślnej (Europa/Warszawa) — ustalanej w jednym miejscu
  zamiast osobno w każdej części aplikacji.
- Liczba egzemplarzy usługi dodatkowej znaczy teraz liczbę sztuk dostępnych **w każdej dobie**.
  Brak limitu zaznacza się pustym polem — wpisane 0 nie oznacza już „bez limitu", a istniejące
  usługi z zerem dostały limit pusty.
- Na formularzu stanowiska do przypięcia są już tylko usługi dostępne na wybranych stanowiskach —
  usługa dostępna na całym łowisku jest na nim zawsze i nie da się jej oznaczyć jako obowiązkowej.

- Lista stawek, które nigdy nie wygrywają, opisuje teraz każdą z nich **nazwą, kwotą z walutą
  i zakresem dat** zamiast samej kwoty w rodzaju „90.00" — po tym łatwo trafić do właściwego
  wiersza w cenniku.
- Doby tygodnia przy dopłacie i przy weekendzie sprzedawanym w całości wybiera się teraz tak samo:
  siedmioma przyciskami, z których każdy pokazuje dobę od dnia do dnia i jej godziny, a pod nimi
  jest podsumowanie wyboru. Wcześniej weekend miał listę pól do zaznaczenia, a dopłata same nazwy
  dni, bez informacji, że chodzi o doby. Przy dopłacie przyciski działają także bez ustawionych
  godzin doby.

- Ekran „Sprzedaż i sezony" odpowiada teraz na pytanie, **kiedy** łowisko sprzedaje: doszły do niego
  przedsprzedaż przy każdym okresie oraz horyzont sprzedaży. Reguły mówiące, **jaki pobyt** wolno
  kupić, mieszkają na osobnym ekranie „Reguły sprzedaży" — jedno pytanie na ekran.

- Stanowisko ma teraz stan „w sprzedaży" albo „wycofane" zamiast przełącznika aktywności.
  Liczniki i listy liczą po nowym stanie.
- Odmowa sprzedaży rozróżnia teraz także „stanowisko wycofane" i „sprzedaż w tym dniu
  zablokowana". Gdy zachodzi kilka przyczyn naraz, wędkarz widzi tę najtrwalszą — wycofanie
  stanowiska przed sezonem, sezon przed blokadą.
- Zarządzanie łowiskiem ma teraz jedno, wspólne menu boczne zamiast zakładek: dane łowiska,
  stanowiska, grupy, sprzedaż i sezony, blokady, usługi dodatkowe i pozwolenia są w nim obok
  siebie, każde z własnym adresem. Menu towarzyszy właścicielowi także na formularzu edycji
  łowiska, więc nie trzeba się z niego cofać. Liczniki przy pozycjach zostały bez zmian.
- Menu panelu administratora jest uporządkowane: na wierzchu zostały Panel, Firmy i Łowiska,
  a pozostałe pozycje trafiły do dwóch grup — „Słowniki" (udogodnienia, rodzaje łowisk, metody
  łowienia, ryby, cechy stanowisk, kraje, województwa, waluty) i „Dostępy" (użytkownicy, role).
  Boczne menu da się zwinąć, żeby zrobić miejsce formularzom.
- Nazwa stanowiska nie może się powtórzyć w obrębie jednego łowiska — także wtedy, gdy stanowisko
  o tej nazwie zostało wcześniej wycofane. Wcześniej wycofana nazwa wracała do obiegu i historia
  pozwoleń mogła wskazywać na dwa różne miejsca o tej samej etykiecie.
- Dodanie nowego rekordu w panelu administratora (m.in. udogodnienia, kraje, waluty, rodzaje
  i metody łowienia, ryby, stany, użytkownicy, usługi dodatkowe, stanowiska) wraca teraz od razu
  na listę zamiast przechodzić do widoku edycji dopiero co utworzonego rekordu.
- Aplikacja działa teraz na nowszym wydaniu frameworka, panelu administracyjnego oraz języka PHP.
  Dla korzystających z aplikacji nic nie zmienia się w wyglądzie ani w sposobie pracy — panele
  administratora i właściciela pokazują te same dane i te same możliwości co wcześniej.
- Środowisko deweloperskie stawia się teraz jednym poleceniem `docker compose up --build` —
  razem z bazą danych, serwerem zasobów i skrzynką pocztową, bez potrzeby instalowania czegokolwiek
  na komputerze poza Dockerem. Aplikacja odpowiada pod adresem `http://localhost:11000`,
  a wiadomości wysyłane przez aplikację trafiają do skrzynki pod `http://localhost:11025`.
- Wiadomości e-mail — potwierdzenie adresu po rejestracji i kod logowania — mają wspólny wygląd w barwach
  portalu: nagłówek z marką Fisherya, wyraźny przycisk i stopkę z wyjaśnieniem, dlaczego przyszła wiadomość.
  Każda wiadomość ma też wersję tekstową dla programów pocztowych bez HTML, a temat zaczyna się od nazwy
  Fisherya.

### Usunięte

- Z formularza łowiska zniknęło ręcznie wpisywane pole „Liczba stanowisk". Strona „Dane łowiska"
  pokazuje teraz liczbę stanowisk w sprzedaży, wyliczaną z zakładki „Stanowiska".
- Zniknęły domyślna strona powitalna pod adresem głównym i pośredni pulpit po logowaniu — adres
  główny prowadzi do portalu wędkarza.

### Bezpieczeństwo

- Formularz rezerwacji nie pokazuje stanowisk, usług ani wędkarzy innego łowiska po podmianie łowiska
  w żądaniu.
- Poprawienie adresu e-mail wędkarza unieważnia wysłany wcześniej link potwierdzenia, a link działa tylko
  dla adresu, na który został wysłany — pomyłka w adresie nie pozwoli obcej osobie powiązać rezerwacji ze
  swoim kontem. Potwierdzenie sprawdza link ponownie w chwili zapisu.
- Logowanie przez Google i Facebook wymaga teraz kodu z drugiego składnika, tak samo jak
  logowanie hasłem — wcześniej pomijało ten krok w całości.
- Panel właściciela wymaga teraz kodu z drugiego składnika przy każdym logowaniu; wcześniej
  dało się pominąć ten krok i wejść wprost pod adres wewnątrz panelu.
- Właściciel łowiska nie zobaczy już nazwy cudzego łowiska w ścieżce nawigacji ani w tytule
  strony, gdy poda w adresie identyfikator, który do niego nie należy.
- Właściciel nie może już otworzyć ani zmienić cudzego łowiska i cudzej firmy — wcześniej
  chroniło to tylko filtrowanie list.
- Do galerii i mapy łowiska można teraz wgrać wyłącznie JPEG, PNG i WebP; wcześniej przechodził
  też plik SVG, który potrafi nieść skrypt.
- Zdjęcia łowiska są zapisywane bez metadanych — w tym bez położenia GPS, które telefon dopisuje do zdjęcia
  — więc publiczne pliki nie zdradzają, gdzie je zrobiono.
- Dziennik zmian przestał zapisywać zaszyfrowane hasło i kod jednorazowy użytkownika.
- Zamknięto trzy sposoby, na jakie właściciel łowiska mógł sięgnąć poza własne dane: wyświetlić
  listę stanowisk, usług dodatkowych lub pozwoleń **cudzego** łowiska, dodać do niego nowy wpis
  oraz przenieść do niego swój istniejący wpis przez edycję. Widoczność i zapis są teraz
  ograniczone do łowisk, których użytkownik jest właścicielem, niezależnie od tego, co przyjdzie
  z przeglądarki.
- Uruchomienie testów nie może już przypadkowo skasować roboczej bazy danych — pakiet testów
  korzysta z osobnej bazy, a przebieg zatrzymuje się z czytelnym komunikatem, gdyby kiedykolwiek
  wskazał inną.
- Przygotowano aplikację do pracy za proxy terminującym szyfrowanie (wdrożenie docelowe) —
  strony i panele będą poprawnie wykrywać połączenie szyfrowane, bez ryzyka podmiany adresu
  w linkach z wiadomości e-mail.
- Ciasteczko sesji jest teraz oznaczane jako wysyłane wyłącznie po połączeniu szyfrowanym
  na środowisku docelowym.
- Link z maila o rezerwacji nie daje już dostępu do konta wędkarza: przekazany albo podejrzany mail nie
  pozwala powiązać istniejącego konta z łowiskiem ani zmienić telefonu w profilu — do tego trzeba się
  zalogować na konto o adresie z rezerwacji. System nie zakłada już kont bez udziału wędkarza.

### Poprawione

- Blokada zaczynająca się w dniu wyjazdu gościa nie koliduje już z jego rezerwacją. Wcześniej rezerwacja
  do niedzieli 15:00 trafiała na ekran decyzji przy blokadzie od niedzieli.
- Stanowiska z nadchodzącymi rezerwacjami nie da się już usunąć z pominięciem decyzji o rezerwacjach —
  panel prosi najpierw o wycofanie stanowiska albo anulowanie rezerwacji.
- Potwierdzenie i zmiana statusu płatności rezerwacji anulowanej w międzyczasie pokazują komunikat odmowy
  zamiast „Zapisano"; adres e-mail zajęty przez innego wędkarza łowiska daje komunikat zamiast błędu,
  a notatkę wewnętrzną rezerwacji da się wyczyścić.
- Rezerwacja anulowana w międzyczasie nie dostaje drugiego maila przy decyzji o kolizji z blokadą.
- Strona po rezygnacji wędkarza nie twierdzi już, że łowisko zostało powiadomione — informuje, że anulację
  widać na liście rezerwacji łowiska. Historia rezerwacji nie pokazuje pustych wpisów o zmianie.
- Metody połowu zaznaczone w formularzu łowiska zapisują się — wcześniej formularz przyjmował wybór
  i po cichu go gubił, więc łowisko nie miało żadnej metody ani w panelu, ani w portalu.
- Po angielsku teksty z liczbą — „up to 2 anglers", „min. 5 nights", liczba dób i liczniki w panelach —
  wychodzą teraz po angielsku; wcześniej na stronach EN pokazywały się po polsku („do 2 łowiących").
- Nagłówek dopłaty w cenniku poprawnie pokazuje doby, które nie idą po kolei — dopłata na poniedziałek
  i środę widnieje jako „pon, śr", a nie jako „pon–śr", które sugerowało także wtorek.
- Naprawiono podgląd mapy w formularzu łowiska — nie dawało się go pokazać. Mapa pojawia się
  teraz sama, gdy adres jest kompletny, i nadąża za zmianami w polach adresu.
- Naprawiono dodawanie usługi dodatkowej — zapis formularza kończył się błędem aplikacji
  zamiast utworzeniem usługi.
- Naprawiono dodawanie stanowiska: formularz startował z jedną pustą pozycją usługi dodatkowej,
  przez co stanowiska bez usług nie dawało się zapisać bez ręcznego usunięcia tego wiersza.
- Po założeniu łowiska użytkownik trafia teraz od razu do zarządzania nim (stanowiska,
  pozwolenia, usługi), zamiast wracać na listę łowisk.
- Naprawiono kreator zakładania łowiska w panelu właściciela: wybór firmy renderował się jako
  surowy, niestylowany element, a wybrana firma potrafiła zniknąć w drodze do kolejnego kroku.
  Kreator jest teraz jednym formularzem z krokami — wybrana firma nie gubi się między nimi,
  a krok z przelewem weryfikacyjnym pomija się, gdy firma była już zweryfikowana.
- Naprawiono wygląd strony „Zarządzaj łowiskiem" — zakładki i przyciski dodawania renderowały
  się jako wielkie, niestylowane ikony z rozsypaną nawigacją.
- W zakładkach zarządzania łowiskiem wróciły przyciski edycji przy pozycjach na listach —
  po przebudowie strony dało się rekordy tylko oglądać i dodawać.
- Strona „Zarządzaj łowiskiem" otwiera się teraz na danych łowiska, a nie na jednej z list.
  Listy pozwoleń, usług dodatkowych i stanowisk widać od razu po wejściu w zakładkę — wcześniej
  były schowane za dodatkowym przyciskiem „Lista". Z zakładki z danymi można przejść do edycji
  łowiska jednym przyciskiem.
- Zapisanie stanowiska, usługi dodatkowej lub pozwolenia odsyła teraz na listę w zarządzaniu
  łowiskiem — z widoczną nazwą łowiska i pozostałymi zakładkami — zamiast na osobną listę
  wyrwaną z kontekstu. Dotyczy zarówno dodawania, jak i edycji.
- Na stronach stanowisk, usług dodatkowych i pozwoleń ścieżka nawigacji prowadzi teraz przez
  „Łowiska → nazwę łowiska → sekcję", a dwa pierwsze elementy są klikalne — wcześniej z listy
  stanowisk nie było jak wrócić do konkretnego łowiska.
- Naprawiono zakładanie użytkownika w panelu administratora — formularz nie miał pola hasła,
  przez co zapis nowego użytkownika kończył się błędem i konta nie dało się utworzyć.
  Przy edycji istniejącego użytkownika pole hasła można zostawić puste, żeby nie zmieniać
  dotychczasowego.
- Naprawiono podniesienie wersji dziennika zmian: aktualizacja wewnętrznej biblioteki
  odpowiadającej za rejestrowanie kto i co zmienił w danych — bez zauważalnej zmiany dla
  korzystających z aplikacji.
- Naprawiono formularz rejestracji w panelu, który przestał pokazywać pola nazwiska, prefiksu
  kraju i telefonu — strona otwierała się normalnie, więc brak tych pól nie rzucał się w oczy.
- Naprawiono formularz firmy w panelu właściciela: strona dodawania firmy przestawała się
  otwierać zamiast wyświetlić komunikat o błędzie pobierania danych z rejestru GUS.
- Naprawiono zakładanie konta administratora, które dawało dostęp do logowania, ale panel
  administracyjny wyglądał na pusty — bez żadnej pozycji nawigacji ani zasobu. Komenda zakładająca
  konto nadaje teraz od razu pełne uprawnienia; uruchomiona ponownie na istniejącym koncie
  uzupełnia brakujące uprawnienia, nie tworząc duplikatów.
- Naprawiono odczyt klucza do rejestru GUS oraz adresu administratora, które po zbudowaniu
  pamięci podręcznej konfiguracji na produkcji przestawałyby działać, uniemożliwiając wyszukiwanie
  firmy po NIP-ie oraz wyświetlanie danych kontaktowych w komunikacie o zajętej firmie.
- Naprawiono import listy krajów w panelu administratora, który po wdrożeniu docelowym
  przyjmowałby plik bez błędu, ale nigdy by go nie przetworzył — import wykonuje się teraz
  do końca w tym samym żądaniu.
- Naprawiono zapis mapy i galerii zdjęć łowiska w panelu administratora, który po wdrożeniu
  docelowym przyjmowałby plik bez błędu, ale obrazek przestawałby się otwierać po najbliższym
  restarcie — uploady trafiają teraz na trwały storage, a aplikacja odmawia startu, gdyby to
  ustawienie zostało przez pomyłkę pominięte.
