# Formularz przedłużenia licencji zawodniczej

Lekka strona PHP do wypełnienia załączonego wniosku na rok 2027, wygenerowania nowego PDF i wysłania go jako załącznika na adresy skonfigurowane w `settings.json`. Formularz korzysta wyłącznie z PHP, HTML, CSS i JavaScript — nie wymaga Composera ani zewnętrznych bibliotek.

## Wdrożenie na hostingu

Testowane na prostym hostingu VH.pl (https://vh.pl/hosting-www w wersji S). Jeżeli chcesz to mój reflink https://vh.pl/ref/igskbpjaed

1. Skopiuj pliki projektu do katalogu strony WWW, zachowując strukturę folderów.
2. W panelu hostingu wybierz obsługiwaną wersję PHP (zalecane PHP 8.1 lub nowsze).
3. Skopiuj `settings.json-example` jako `settings.json` i ustaw rok, adresy odbiorców i adres nadawcy:

   ```json
   {
     "license_year": 2027,
     "brand_aria_label": "Formularz wniosku licencyjnego",
     "brand_mark": "Z",
     "brand_title": "ZSD",
     "brand_subtitle": "STREFA ZAWODNIKA",
     "header_label": "LICENCJA ZAWODNICZA",
     "recipients": ["sekretariat@example.pl"],
     "from_email": "formularz@example.pl",
     "rate_limit_seconds": 30,
     "calendar_urls": ["https://mzss.pl/index.php?page=kalendarz"],
     "python_path": "python3"
   }
   ```

   `license_year` musi być z zakresu 2020–2099. Teksty `brand_aria_label`, `brand_mark`, `brand_title`, `brand_subtitle` i `header_label` konfigurują treści nagłówka formularza. `recipients` może zawierać jeden lub kilka adresów; wiadomość jest wysyłana osobno do każdego z nich. Plik `settings.json` jest w `.gitignore` i nie jest częścią repozytorium — utwórz go ręcznie na każdym środowisku, kopiując wzór z `settings.json-example` (zawiera adresy przykładowe `klub@example.com` i `prezes@example.com`, które zastąp właściwymi). Ustaw `from_email` na adres w domenie obsługiwanej przez hosting i skonfiguruj dla niej SPF/DKIM zgodnie z panelem hostingu. Jeśli `from_email` pozostanie pusty, aplikacja spróbuje użyć `formularz@` plus domena bieżącej strony. `calendar_urls` zawiera listę stron kalendarzy importowanych przez panel, a `python_path` (polecenie Pythona ≥ 3.10) jest używane tylko przez panel administracyjny.
4. Upewnij się, że PHP może korzystać z `mail()` oraz zapisywać pliki w systemowym katalogu tymczasowym. Hosting musi mieć skonfigurowaną pocztę wychodzącą; samo poprawne działanie PHP nie gwarantuje dostarczenia wiadomości.
5. Opcjonalnie, dla wyszukiwania startów i wniosków z logowaniem: utwórz bazę MySQL, skopiuj `local.example.php` jako `local.php`, uzupełnij dane dostępowe (oraz opcjonalnie `storage_dir` i `encryption_key`) i otwórz `admin.php` (patrz „Baza wyników i panel administracyjny” i „Wnioski online z logowaniem zawodnika”).
6. Otwórz stronę przez HTTPS i wykonaj test, kontrolując skrzynkę odbiorczą oraz folder spam. Nie wysyłaj danych testowych do rzeczywistych adresów bez zgody ich właścicieli.

Plik `.htaccess` blokuje bezpośredni dostęp HTTP do `settings.json`, oryginalnego PDF i fontu. Nie usuwaj tych reguł przy wdrożeniu na Apache. Ustawienia PHP dotyczące limitów powinny dopuszczać wiadomość o rozmiarze co najmniej kilku megabajtów.

## Działanie formularza

- Dane zawodnika oraz maksymalnie osiem startów są nakładane na dostarczony, jednostronicowy PDF. Oryginał pozostaje bez zmian.
- Numer patentu, PESEL i telefon są opcjonalne.
- Wybierz 1–3 dyscypliny. Ręcznie pierwsza daje 4 miejsca na starty, druga i trzecia po 2 kolejne (odpowiednio 4, 6 lub 8 miejsc). Wyszukiwanie może pokazać wszystkie znalezione starty, także ponad 8; PDF obsługuje maksymalnie 8 startów, więc usuń nadmiarowe pozycje przyciskiem w dowolnym wierszu. Usunięcie startu przesuwa pozostałe pozycje w górę i ponownie je numeruje. W każdym starcie można wybrać dokładnie jedną z wybranych dyscyplin.
- Dla każdego startu wybierz jeden kalendarz: PZSS, WZSS, MZSS albo „Inny / brak”. Wybrany skrót jest wpisywany w odpowiedniej kolumnie PDF i podawany w e-mailu. Osobny znacznik MZSS służy do określenia, czy wymagany jest link do zawodów; kalendarze mogą się pokrywać. Po odznaczeniu pola MZSS formularz pokazuje wymagane pole URL, który trafia do treści wiadomości.
- Długie nazwy zawodów w PDF są łamane na granicach słów. Pojedynczy wyraz szerszy niż kolumna jest dzielony; jeśli nazwa mimo tego nie mieści się w wierszu, formularz prosi o jej skrócenie zamiast ucinać tekst.
- Pole „Uwagi” przyjmuje do 120 znaków (także długie nazwy konkurencji z importu); tekst jest zawijany w kolumnie PDF.
- Wiadomość ma temat `Licencja 2027 – Imię NAZWISKO`; rok można zmienić w `settings.json`.
- PDF można pobrać bez wysyłania e-maila albo wysłać jako załącznik MIME. Po wysłaniu dostępne jest także pobranie kopii przez jednorazowy link ważny 15 minut.
- W trybie anonimowym dane z formularza nie są zapisywane w bazie ani w plikach aplikacji (baza zawiera wtedy tylko publiczne wyniki zawodów, konta administratorów i skróty adresów IP do limitu prób). W trybie z logowaniem wnioski są zapisywane na koncie zawodnika — patrz „Wnioski online z logowaniem zawodnika”. Tymczasowy PDF znajduje się poza katalogiem strony, jest usuwany po pobraniu, a wygasłe pliki są sprzątane przy kolejnych wejściach na stronę. Formularz ma ograniczenie częstotliwości wysyłek dla adresu IP.
- Wysyłka e-mail wymaga odpowiedzi na proste pytanie zabezpieczające (captcha), np. „Broń krótka w dynamice o kalibrze 9x19” → `pistolet`. Pytanie jest losowane z listy `$captchaQuestions` w `index.php` i zmienia się przy każdym wyświetleniu oraz próbie wysyłki. Wielkość liter i polskie znaki w odpowiedzi nie mają znaczenia. Pobranie PDF nie wymaga captchy. Aby dodać pytanie, dopisz parę `['Pytanie', 'odpowiedz']`, z odpowiedzią małymi literami bez polskich znaków.
- Podpis wnioskodawcy pozostaje pusty. Wygenerowany dokument należy podpisać, jeżeli wymaga tego procedura klubu.

## Captcha — pytania i odpowiedzi

Captcha obowiązuje tylko przy akcji „Przygotuj i wyślij wniosek”. Pytanie jest losowane przy każdym wyświetleniu formularza i jest jednorazowe: po próbie wysyłki (także nieudanej) losowane jest nowe. Przy porównaniu odpowiedź jest przycinana z białych znaków, zamieniana na małe litery i pozbawiana polskich znaków, więc `Suchawki`, `SŁUCHAWKI` i `suchawki` są poprawne.

| Pytanie | Odpowiedź |
|---|---|
| Broń krótka w dynamice o kalibrze 9x19 | `pistolet` |
| Lubi dalszy dystans | `karabin` |
| Dużo małych kulek | `strzelba` |
| Ile nabojów mieści się w pełnym magazynku 5-strzałowego rewolweru? | `5` |
| Strzał obok celu to… | `miss` |
| Chronią uszy na strzelnicy | `suchawki` |
| Chronią oczy na strzelnicy | `okulary` |
| Papierowy cel, do którego się strzela | `tarcza` |

Pytania znajdują się w tablicy `$captchaQuestions` w `index.php`. Nowe pytanie dodaje się jako parę `['Pytanie', 'odpowiedz']`; odpowiedź musi być zapisana małymi literami i bez polskich znaków (np. `suchawki`). Przy zmianie listy zaktualizuj powyższą tabelę.

## Zabezpieczenia

- Token CSRF w sesji weryfikowany przy każdym wysłaniu formularza.
- Ukryte pole‑pułapka (honeypot) odrzucające proste boty.
- Captcha tekstowa przy wysyłce e-mail (patrz wyżej).
- Ograniczenie częstotliwości wysyłek dla adresu IP (`rate_limit_seconds` w `settings.json`, wartość ograniczona do 10–3600 s, domyślnie 30); blokady są plikami `zsd-license-*.lock` w katalogu tymczasowym.
- Wymagane zaznaczenie oświadczenia o prawdziwości danych i zgody na zapoznanie się z informacją o przetwarzaniu danych.
- Cookie sesji z flagami `HttpOnly`, `SameSite=Lax` i `Secure` (przy HTTPS).
- Pobranie kopii po wysyłce (`download.php`) wymaga jednorazowego tokenu powiązanego z sesją, ważnego 15 minut.

## Baza wyników i panel administracyjny

Przycisk „Wyszukaj moje starty” w sekcji 01 formularza (`lookup.php`) wyszukuje starty w bazie MySQL. Podany **numer licencji ma pierwszeństwo**: wyniki z tym numerem są wyszukiwane po licencji, a rekordy, w których import nie zawierał numeru licencji, dodatkowo po imieniu i nazwisku. Gdy numer licencji nie został podany, wyszukiwanie odbywa się po imieniu i nazwisku. Dopasowanie nazw ignoruje wielkość liter i polskie znaki. Wyniki zaznaczają dyscypliny i wypełniają puste wiersze startów. Wyszukiwanie jest ograniczone do 10 prób na 10 minut dla adresu IP (w bazie zapisywany jest tylko skrót SHA-256 adresu). Dane dostępowe do bazy są w `local.php` (poza repozytorium; wzór: `local.example.php`).

Tabele tworzy `database/schema.sql`; panel administracyjny sam dodaje brakujące tabele i kolumny przy pierwszym wejściu, więc na hostingu nie trzeba ręcznie importować schematu.

**Aktualizacja istniejącej bazy** (np. na vh.pl) niczego nie zakłada od nowa ani nie usuwa danych — dodaje tylko sześć tabel potrzebnych do wniosków z logowaniem (`athletes`, `login_tokens`, `link_requests`, `applications`, `application_files`, `application_events`). Są dwie drogi:

1. automatycznie: wgraj pliki (bez własnych `settings.json` i `local.php`) i otwórz `admin.php` lub `login.php` — brakujące tabele i kolumny powstaną same;
2. ręcznie: w phpMyAdmin zaimportuj `database/update-login.sql` (tylko `CREATE TABLE IF NOT EXISTS`, bezpieczny do wielokrotnego uruchomienia). Brakujące kolumny starszych tabel dodaje wtedy panel przy pierwszym wejściu.

Przed aktualizacją zrób kopię bazy. Użytkownik bazy potrzebuje uprawnień do tworzenia tabel i kluczy obcych.

### Panel administracyjny (`admin.php`)

- **Pierwsze wejście:** gdy w bazie nie ma żadnego użytkownika, panel pokazuje formularz utworzenia pierwszego konta (login + hasło min. 10 znaków). Zrób to od razu po wdrożeniu — kto pierwszy otworzy `admin.php`, zakłada konto.
- **Zakładki i użytkownicy:** zakładka „Import” zawiera importy; w „Ustawienia i użytkownicy” można ustawić rok licencji, edytować treści nagłówka, adresy odbiorców, adres nadawcy i adresy kalendarzy oraz dodawać i usuwać administratorów (nie własne konto). Hasła są zapisywane jako skrót `password_hash`. Logowanie ma limit 5 nieudanych prób na 15 minut dla adresu IP, token CSRF i regenerację sesji.
- **Pobieranie i import:** na karcie importu wybierz jeden adres z `calendar_urls`; panel skanuje wyłącznie ten kalendarz dla wybranego roku, wybiera pliki z wynikami (nazwa zawiera `_R_`/`R` jako osobny człon, „rezultat”, „result” lub „wyniki”, bez względu na wielkość liter; komunikaty `_K_` są pomijane) i zapisuje je w `download_pdf/`. Plik jest pobierany tylko wtedy, gdy go nie ma lub na serwerze jest nowsza wersja (porównanie `ETag` / `Last-Modified` / rozmiaru z zapisem w tabeli `pdf_files`; ręcznie wgrany plik o tym samym rozmiarze i nie starszy niż na serwerze jest uznawany za aktualny). Po pobraniu nowej wersji wyniki zawodów są importowane od nowa. Błędy importu są ponawiane przy kolejnym skanowaniu; opcja „przetwórz ponownie” wymusza ponowny import także plików bez błędu.
- **Import ręczny:** wgraj pojedynczy PDF spoza kalendarza MZSS, podaj nazwę, datę, miejsce i kalendarz zawodów, a panel zapisze odczytane wyniki w bazie. Opcjonalnie podaj link do zawodów i zaznacz dyscypliny, jeśli nie da się ich rozpoznać w protokołach. Link jest uzupełniany w formularzu po wyszukaniu startów i trafia do treści e-maila; szablon PDF nie ma osobnego pola URL. Plik jest przetwarzany tymczasowo, bez zapisywania kopii na serwerze; ponowny import tego samego pliku i metadanych zastępuje wcześniejszy ręczny import.
- **Limity hostingu:** pliki są przetwarzane po jednym na żądanie AJAX (limit 30 s), postęp widać w tabeli. Do odczytu PDF używany jest `tools/parse_pdf.py` z dołączoną biblioteką `pypdf` (`tools/vendor/`, licencja BSD) uruchamiany przez `proc_open`; hosting musi udostępniać Python ≥ 3.10 (przycisk „Sprawdź Pythona” pokazuje wersję i status). Ścieżkę zmienisz w `python_path`.
- **Dyscyplina:** w imporcie z kalendarza brana jest z treści PDF (np. protokoły Legion Tarnów), a w pozostałych przypadkach z zaznaczeń P/K/S w kalendarzu MZSS, gdy jest jednoznaczna. Parser rozpoznaje również dynamiczne kategorie w nagłówkach wyników, protokołów i kategorii: `MINI RIFLE` oraz `PC OPTICS` jako karabin, pozostałe obsługiwane kategorie jako pistolet. Zestawienia Senior, które powielają wyniki kategorii podstawowych, są pomijane. W imporcie ręcznym można zaznaczyć kilka dyscyplin domyślnych; kategorie rozpoznane w PDF są przypisywane do dyscyplin osobno. Nierozpoznane wiersze są pomijane z komunikatem; zawodnicy bez numeru licencji mogą być importowani i są wyszukiwani po imieniu i nazwisku. Kalendarz zaimportowanych ręcznie zawodów jest wybierany w formularzu importu.
- Zawody spoza kalendarza MZSS (np. PZSS) można dodać ręcznie narzędziem `tools/import_results.py`, które generuje `database/data.sql` (usuwa i wstawia tylko rekordy bez `source_key`). Powtarzające się starty (ta sama data i dyscyplina) są w wynikach wyszukiwania scalane.
## Wnioski online z logowaniem zawodnika

Oprócz anonimowego formularza aplikacja ma tryb, w którym zawodnik loguje się na swoje konto, a jego wnioski są zapisywane w bazie. Tryb przełącza się w panelu admina (Ustawienia → „Tryb formularza”; `login_mode` w `settings.json`). Domyślnie włączony jest tryb anonimowy (`public`), więc wdrożenie niczego nie zmienia, dopóki administrator go nie przełączy. W trybie `login` strona główna przekierowuje do `login.php`.

### Jak to działa dla zawodnika

1. Administrator dodaje zawodnika w zakładce **Zawodnicy** (imię, nazwisko, e-mail, numer licencji) albo importuje listę z CSV.
2. Zawodnik wpisuje swój e-mail na `login.php` i dostaje jednorazowy link (domyślnie ważny 3 dni). Odpowiedź jest zawsze taka sama, niezależnie od tego, czy adres jest na liście. Link otwiera stronę z przyciskiem „Zaloguj się” — samo otwarcie linku (np. przez skaner poczty) nie zużywa tokenu.
3. W `applications.php` zawodnik widzi swoje wnioski (po jednym na rok) i może utworzyć wniosek na rok z ustawień. Imię, nazwisko i numer licencji są wpisane automatycznie i nie można ich zmienić.
4. Formularz zawodnika ma przyciski: **Zapisz** (wersja robocza bez sprawdzania kompletności), **Pobierz PDF** (podgląd bez wysyłki), **Wyślij do zatwierdzenia** i **Wyślij e-mailem**. Oba przyciski wysyłania wykonują pełną walidację, generują PDF, zapisują kolejną wersję PDF i blokują wniosek. Różnią się tym, że **Wyślij do zatwierdzenia** tylko zgłasza wniosek w panelu administratora (bez żadnej wiadomości e-mail), a **Wyślij e-mailem** dodatkowo wysyła PDF na adresy `recipients` i kopię do zawodnika. Przycisk „Wyślij e-mailem” administrator może wyłączyć w ustawieniach panelu. Captcha w tym trybie nie jest wymagana.
5. Wysłany wniosek (obojętnie którym przyciskiem) jest zablokowany. Zawodnik może kliknąć „Poproś o odblokowanie do edycji” (z opcjonalnym powodem); administrator dostaje e-mail. Po odblokowaniu zawodnik poprawia dane i wysyła wniosek ponownie jako nową wersję — poprzednie wersje PDF zostają.

### Panel administratora

- **Zawodnicy:** edycja listy, dezaktywacja, usuwanie (tylko osób bez wniosków), import i eksport CSV (kolumny: imię, nazwisko, e-mail, numer licencji; separator `;` lub `,`; UTF-8 albo Windows-1250; nagłówek opcjonalny; istniejące adresy e-mail są aktualizowane, błędne wiersze są wypisywane z numerem, a poprawne i tak się importują). Wzór pliku: `database/zawodnicy-przyklad.csv` (dane fikcyjne — podmień je przed importem).
- **Wnioski:** wszystkie rozpoczęte i wysłane wnioski z filtrem po roku, statusie i frazie; szczegóły z historią zdarzeń; pobieranie PDF każdej wersji; **Odblokuj** (z prośbą lub bez niej — zawodnik dostaje e-mail), **Archiwizuj** i **Przywróć**; kolumna „E-mail” pokazuje, czy wniosek wysłano e-mailem, czy tylko zgłoszono do zatwierdzenia; ręczne tworzenie wniosku dla zawodnika; eksport listy do CSV. Prośby o odblokowanie są na górze listy i widoczne w nazwie zakładki.
- **Ustawienia:** tryb formularza, **wyłączenie wysyłki e-mailem przez zawodników** (pole „Pozwól zawodnikom wysyłać wniosek e-mailem”, `athlete_email_enabled` w `settings.json`; po wyłączeniu przycisk „Wyślij e-mailem” znika, a serwer odrzuca taką wysyłkę — zostaje „Wyślij do zatwierdzenia”; wiadomości z linkiem logującym i prośby o odblokowanie nie są tym wyłączane), ważność linku logującego (5–10080 min, domyślnie 4320 = 3 dni), czas sesji zawodnika (1–72 h, domyślnie 8), limit próśb o link na godzinę (1–20, domyślnie 3 na e-mail i 5× więcej na adres IP) oraz `base_url` — adres strony używany w linkach z e-maili. **Ustaw `base_url`**; bez niego adres jest budowany z nagłówka `Host`.

### Testowanie bez wysyłki e-maila

Lokalnie albo gdy poczta nie działa, link logujący można wygenerować z wiersza poleceń (zawodnik musi być na liście):

```
php tools/login_link.php jan.kowalski@example.com http://localhost:8000
```

Skrypt wypisuje jednorazowy link o ważności z ustawień panelu i unieważnia poprzednie linki tego zawodnika. Adres bazowy (drugi argument) można pominąć, jeśli ustawiono `base_url`. Skrypt działa wyłącznie w CLI.

### Statusy wniosku

`draft` (robocza) → `submitted` (wysłany) → `unlock_requested` (prośba) → `unlocked` (odblokowany) → `submitted` …; `archived` z dowolnego stanu. Edycja jest możliwa tylko w `draft` i `unlocked`, co serwer sprawdza przy każdym zapisie. Archiwizacja niczego nie usuwa — dokumenty pozostają do dyspozycji, a wniosek można przywrócić.

### Dane, prywatność i bezpieczeństwo

- Wnioski są przechowywane w bazie (tabele `athletes`, `applications`, `application_files`, `application_events`, `login_tokens`, `link_requests`), a wygenerowane PDF-y w katalogu `storage/` (domyślnie w folderze aplikacji, zablokowany w `.htaccess`). Najlepiej ustaw w `local.php` klucz `storage_dir` na katalog **poza** folderem strony WWW. PDF-y i baza powinny trafiać do kopii zapasowej — sprawdź, czy hosting ją obejmuje.
- Wniosek zawiera dane osobowe, w tym opcjonalny PESEL. Zaktualizuj informację o przetwarzaniu danych i ustal okres przechowywania dokumentów. PESEL w bazie jest szyfrowany (AES-256-GCM) kluczem `encryption_key` z `local.php` (`php -r "echo base64_encode(random_bytes(32));"`); **bez klucza PESEL nie jest zapisywany w bazie** i trzeba go wpisać ponownie. Wygenerowany PDF zawiera PESEL zawsze, jeśli został podany.
- Tokeny logowania są przechowywane wyłącznie jako skrót SHA-256, są jednorazowe, a wysłanie nowego linku unieważnia wcześniejsze. Sesja zawodnika ma osobną nazwę i katalog (`storage/sessions`), `HttpOnly`, `SameSite=Lax`, `Secure` przy HTTPS oraz regenerację ID po zalogowaniu.
- Zawodnik widzi wyłącznie własne wnioski i PDF-y; każde zapytanie sprawdza właściciela. Wszystkie akcje zapisu mają token CSRF, a zmiany stanu wykonywane są w transakcji z blokadą wiersza.
- Linki logujące wysyła `mail()`, więc dostarczalność zależy od SPF/DKIM domeny nadawcy (`from_email`).

## Struktura projektu

| Plik | Przeznaczenie |
|---|---|
| `index.php` | Formularz, walidacja, captcha, generowanie PDF i wysyłka e-mail |
| `download.php` | Jednorazowe pobranie kopii PDF po wysyłce |
| `lib/PdfFiller.php` | Nakładanie danych na oryginalny PDF |
| `lookup.php`, `lib/StartLookup.php` | Wyszukiwanie startów zawodnika w bazie (JSON) |
| `admin.php`, `admin_api.php`, `assets/admin.js` | Panel administracyjny: logowanie, użytkownicy, import PDF z kalendarza i ręczny |
| `lib/AdminAuth.php`, `lib/MzssImporter.php`, `lib/Schema.php` | Konta, import PDF z kalendarza lub ręczny, tworzenie tabel |
| `tools/parse_pdf.py`, `tools/vendor/` | Odczyt zawodników z PDF (Python + pypdf) |
| `tools/import_results.py`, `database/` | Ręczny import wyników do SQL, schemat bazy |
| `database/update-login.sql` | Samo dodanie tabel wniosków z logowaniem do istniejącej bazy (bez zmiany danych) |
| `database/zawodnicy-przyklad.csv` | Wzór pliku CSV do importu zawodników |
| `tools/login_link.php` | Generowanie linku logującego bez wysyłki e-maila (CLI, testy) |
| `tests/StartLookupTest.php` | Test wyszukiwania po licencji i dla rekordów bez licencji |
| `local.php`, `local.example.php` | Dane dostępowe do bazy (`local.php` poza repozytorium) |
| `download_pdf/` | Pobrane PDF-y z wynikami (poza repozytorium, zablokowane w `.htaccess`) |
| `assets/` | `app.js`, `style.css`, font Source Sans 3 i licencja OFL |
| `settings.json` | Konfiguracja (poza repozytorium, patrz `.gitignore`) |
| `settings.json-example` | Wzór konfiguracji z adresami przykładowymi, zapisany w repozytorium; skopiuj go jako `settings.json` |
| `.htaccess` | Blokada dostępu HTTP do `settings.json`, oryginalnego PDF i fontu oraz listingu katalogów (tylko Apache) |
| `tests/PdfFillerTest.php` | Test generowania PDF |
| `tests/ApplicationFormTest.php`, `tests/AthleteRepositoryTest.php` | Testy walidacji i zapisu wniosku, szyfrowania PESEL, importu CSV |
| `login.php`, `applications.php`, `application.php`, `application_pdf.php` | Logowanie zawodnika, lista jego wniosków, formularz (zapis / wysyłka / prośba o odblokowanie), pobieranie własnych PDF |
| `admin_pdf.php`, `templates/admin_*.php` | Panel: pobieranie PDF wniosków, zakładki „Zawodnicy” i „Wnioski” |
| `templates/form.php`, `templates/footer.php`, `templates/athlete_header.php` | Wspólny szablon formularza (tryb anonimowy i zawodnika) oraz elementy układu |
| `lib/ApplicationForm.php`, `lib/ApplicationMailer.php` | Walidacja wniosku, treść e-maila, generowanie PDF i wysyłka (wspólne dla obu trybów) |
| `lib/ApplicationService.php`, `lib/AthleteRepository.php` | Stany wniosków, wersje PDF, archiwum; lista zawodników i import CSV |
| `lib/AthleteAuth.php`, `lib/AthleteSession.php`, `lib/athlete_bootstrap.php` | Logowanie linkiem, sesja zawodnika, wspólny start stron zawodnika |
| `lib/Storage.php`, `lib/Crypto.php`, `lib/helpers.php` | Katalog danych, szyfrowanie PESEL, funkcje pomocnicze |
| `storage/` | PDF wniosków i sesje zawodników (poza repozytorium, zablokowany w `.htaccess`; najlepiej ustaw `storage_dir` poza folderem WWW) |

## Font

`assets/SourceSans3-Regular.ttf` jest osadzany w wygenerowanym PDF, aby zachować polskie znaki. Font jest udostępniony na licencji SIL Open Font License 1.1; tekst licencji znajduje się w `assets/OFL.txt`. Dokumenty PDF wygenerowane przy użyciu fontu nie podlegają tej licencji.

## Test PDF

Uruchom `php tests/PdfFillerTest.php`, aby sprawdzić oznaczenia kalendarzy i łamanie nazw zawodów w generowanym PDF, `php tests/AdminSettingsTest.php`, aby sprawdzić ustawienia, oraz `php tests/StartLookupTest.php`, aby sprawdzić pierwszeństwo licencji i dopasowanie rekordów bez licencji (test wymaga sterownika PDO SQLite), oraz `php tests/ApplicationFormTest.php` i `php tests/AthleteRepositoryTest.php` dla trybu z logowaniem. Testy nie wysyłają wiadomości.

Importer wyników zachowuje nazwę konkurencji z każdego protokołu, nawet gdy ten sam zawodnik startuje kilka razy w tej samej dyscyplinie danego dnia. Nazwa trafia do pola „Uwagi” w formularzu. Wynik importu pokazuje, dla ilu startów udało się odczytać nazwę konkurencji. Po wdrożeniu tej wersji wymuś ponowny import odpowiedniego PDF w panelu administratora, aby odświeżyć już zaimportowane wyniki; panel automatycznie uzupełni brakującą kolumnę bazy.

## Treść wiadomości

> Szanowni Państwo,  
> w załączeniu przekazuję wniosek o przedłużenie ważności licencji zawodniczej na rok 2027.  
> Wiadomość zawiera dane zawodnika oraz wykaz startów. Dla zawodów spoza kalendarza MZSS podawany jest link do strony zawodów.  
> Uprzejmie proszę o weryfikację wniosku i dalsze procedowanie sprawy.  
> Z poważaniem,  
> Imię Nazwisko

Pełna wiadomość zawiera również numery patentu i licencji, dyscypliny, daty, miejsca zawodów oraz uwagi podane w formularzu.

## Ograniczenia i prywatność

Wysyłka zależy od konfiguracji poczty na hostingu i nie stanowi potwierdzenia dostarczenia do skrzynki odbiorcy. Adres IP jest używany do krótkotrwałego ograniczania liczby wysyłek; formularz nie utrwala pozostałych danych poza tymczasowym plikiem PDF. Oświadczenia i informacja o przetwarzaniu danych w PDF pozostają częścią dokumentu źródłowego.

## Znajdź mnie

[![GitHub](https://img.shields.io/badge/GitHub-181717?logo=github&logoColor=white)](https://github.com/bartosz-zarzyczny)
[![YouTube](https://img.shields.io/badge/YouTube-FF0000?logo=youtube&logoColor=white)](https://www.youtube.com/@Mr_BartekZ)
[![Instagram](https://img.shields.io/badge/Instagram-E4405F?logo=instagram&logoColor=white)](https://www.instagram.com/mr_bartekz/)
[![Facebook](https://img.shields.io/badge/Facebook-0866FF?logo=facebook&logoColor=white)](https://www.facebook.com/profile.php?id=61587533125970)
[![X](https://img.shields.io/badge/X-000000?logo=x&logoColor=white)](https://x.com/Mr_BartekZ)
