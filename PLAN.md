# PLAN: wnioski licencyjne online z logowaniem zawodnika

Dokument opisuje analizę zmian i proponowany plan wdrożenia. Stan wyjściowy: anonimowy formularz (`index.php`), który generuje PDF i wysyła go przez `mail()`. Nic nie jest zapisywane w bazie (świadoma decyzja, opisana w README — ta zmiana ją odwraca, patrz „Prywatność").

## 0. Status: wdrożone (etapy 0–6)

Plan został zrealizowany w kodzie; opis działania i konfiguracji jest w README („Wnioski online z logowaniem zawodnika”). Pytania z sekcji 14 nie zostały rozstrzygnięte, więc przyjęto bezpieczne wartości domyślne, które łatwo zmienić:

| Pytanie | Przyjęte rozwiązanie |
|---|---|
| Formularz anonimowy czy logowanie | Oba; domyślnie anonimowy (`login_mode: public`), przełącznik w panelu admina |
| PESEL | Zapisywany tylko zaszyfrowany (AES-256-GCM, `encryption_key` w `local.php`); bez klucza nie trafia do bazy (jest tylko w PDF) |
| Captcha po zalogowaniu | Usunięta (konto + limity + lista dopuszczonych) |
| Wysyłka do `recipients` | Zostaje; dodatkowo zapis w bazie i kopia e-mail dla zawodnika |
| Kto zakłada wniosek na rok | Zawodnik (rok z `license_year`) lub administrator (dowolny rok) |
| Samorejestracja, role w panelu | Nie wdrożone — lista zawodników jest prowadzona przez administratora (edycja + import CSV) |
| Przypomnienia, status „do poprawy”, SMTP, eksport ZIP | Nie wdrożone (pozycje z sekcji 12 jako możliwe rozszerzenia) |

Odstępstwa od planu wprowadzone w trakcie realizacji:

- Link z e-maila otwiera stronę z przyciskiem „Zaloguj się”; token jest zużywany dopiero po kliknięciu (ochrona przed skanerami poczty, zamiast osobnego kodu jednorazowego).
- Limit próśb o link: `login_links_per_hour` na adres e-mail, a na adres IP pięciokrotnie więcej (klub może korzystać z jednego łącza).
- Sesja zawodnika ma własną nazwę i katalog (`storage/sessions`), żeby sprzątanie sesji innych stron nie skracało jej czasu życia.
- Dodano ustawienie `base_url`, bo link logujący zbudowany z nagłówka `Host` mógłby zostać podmieniony.
- Stany wniosku: `status` jest tekstem (nie ENUM), dodatkowy stan przejściowy `sending` chroni przed podwójnym kliknięciem „Wyślij”.
- Tabela zdarzeń (`application_events`) i wersje PDF (`application_files`) mają klucze `RESTRICT` — dokumentów i historii nie da się usunąć przez usunięcie zawodnika.

## 1. Wymagania (z prośby)

1. Formularz online dostępny po zalogowaniu zawodnika (e-mail + link potwierdzający wysłany na ten e-mail).
2. Lista dopuszczonych zawodników (imię, nazwisko, e-mail, nr licencji), którą administrator może edytować.
3. Po zalogowaniu: automatycznie wpisane imię, nazwisko i nr licencji; **jeden wniosek na każdy rok** (tabela wniosków osoby).
4. Przyciski **Zapisz** (wersja robocza) i **Wyślij**.
5. Po wysłaniu wniosek jest zablokowany; zawodnik widzi przycisk „Poproś o odblokowanie do edycji". Administrator odblokowuje na prośbę lub bez niej.
6. Administrator widzi wszystkie rozpoczęte i zgłoszone wnioski, z filtrem po roku.
7. Archiwizacja; dokumenty zostają do ewentualnej dyspozycji (nie są usuwane).

## 1a. Zasada nadrzędna: rozbudowa, nie przepisywanie

Działający formularz i import wyników **zostają bez zmian funkcjonalnych**. Nowa funkcja to warstwa konta i zapisu wokół nich:

- **Formularz** (`index.php`, `assets/app.js`, `assets/style.css`): ten sam układ, te same pola (`first_name`, `last_name`, `license`, `pesel`, `phone`, `disciplines`, `competitions[0..7]` z `name/date/location/category/calendar/in_mzss/url/remarks`, `application_place`, `application_date`, oświadczenia). Zamiast pisać drugi formularz, wydzielamy z `index.php` do plików współdzielonych:
  - `lib/ApplicationForm.php` — walidacja (dziś ~linie 330–446: `cleanText`, `validateDate`, limity, reguły URL/MZSS/kalendarza), zwraca `[$form, $competitions, $errors]`;
  - `lib/ApplicationMailer.php` — `buildEmailBody`, `senderEmail`, składanie MIME i wysyłka (dziś ~linie 183 i 507–553);
  - `templates/form.php` — znaczniki formularza (dziś ~linia 635+), używane przez tryb anonimowy i tryb z logowaniem.
  Zmiana ma być czystym refaktorem: po niej `index.php` działa identycznie (potwierdzają to istniejące testy i ręczny test).
- **Dane wniosku w bazie** = dokładnie tablice, które walidacja już produkuje (`$form` + `$validCompetitions`), serializowane do `data_json`. Dzięki temu zapisana wersja robocza wraca do tego samego formularza bez mapowania.
- **PDF**: bez zmian używamy `PdfFiller::fill(...)` i szablonu `wniosek-o-przedluzenie-licencji-zawodniczej.pdf`.
- **Wyszukiwanie startów** (`lookup.php`, `StartLookup`) i **import wyników** (`MzssImporter`, `parse_pdf.py`, panel „Import"): nie ruszamy. Zalogowany zawodnik używa tego samego przycisku „Wyszukaj moje starty"; jedyna różnica — licencja jest brana z konta, nie z pola.
- **Panel admina** (`admin.php`, `AdminAuth`, `AdminSettings`, `admin_api.php`, `assets/admin.js`): dokładamy nowe zakładki obok istniejących „Import" i „Ustawienia i użytkownicy"; istniejące konta admina, logowanie, CSRF i limit prób działają dalej.
- **Konfiguracja**: dalej `settings.json` (`recipients`, `from_email`, `license_year`, `rate_limit_seconds`) i `local.php`; `AdminSettings` dostaje tylko nowe klucze (np. `login_mode`, `link_ttl_minutes`).
- **Migracje**: wyłącznie przez `Schema::ensure` + `schema.sql`, bez ręcznego importu.
- **Tryb anonimowy** pozostaje domyślny, dopóki `login_mode` nie zostanie włączony — wdrożenie na produkcji bez ryzyka dla działającego formularza.

## 2. Analiza stanu obecnego (co można wykorzystać)

| Istnieje | Wykorzystanie |
|---|---|
| `lib/Schema.php` + `database/schema.sql` (auto-migracja) | Dodajemy tabele w ten sam sposób, bez ręcznego importu. |
| `lib/AdminAuth.php`, `admin.php`, `admin_api.php` | Panel admina rozszerzamy o zakładki „Zawodnicy" i „Wnioski". |
| `lib/PdfFiller.php` | Generowanie PDF z danych zapisanych w bazie (bez zmian w samej bibliotece). |
| `index.php` — walidacja pól, `buildEmailBody`, `senderEmail`, wysyłka MIME | Wydzielić do wspólnej klasy (np. `lib/ApplicationService.php`), by nie duplikować logiki. |
| `lookup.php` / `StartLookup` | Wyszukiwanie startów działa po licencji — po zalogowaniu licencja jest znana, więc dopasowanie będzie dokładniejsze. |
| CSRF, rate-limit po hashu IP, `password_hash` | Wzorce do powielenia dla logowania zawodników. |
| `assets/app.js` (dynamiczne wiersze startów) | Reużyty w formularzu zalogowanego zawodnika. |

Do zmiany/dodania: sesja zawodnika, tokeny logowania, magazyn wniosków (JSON w bazie), stany wniosku, magazyn PDF.

## 3. Logowanie zawodnika (passwordless, link e-mail)

Przepływ:
1. Zawodnik podaje e-mail na `login.php`.
2. Aplikacja szuka go w tabeli `athletes` (aktywny). **Odpowiedź zawsze ta sama** („Jeśli adres jest na liście, wysłaliśmy link") — brak wycieku, kto jest na liście.
3. Generowany jest token (`random_bytes(32)`), w bazie zapisywany jest **tylko jego hash SHA-256**, ważność domyślnie 3 dni (ustawiana w panelu admina, patrz niżej), jednorazowy. Link: `login.php?token=...`.
4. Kliknięcie linku: weryfikacja, oznaczenie tokenu jako zużytego, `session_regenerate_id`, ustawienie `$_SESSION['athlete_id']`. Sesja ważna domyślnie 8 h bezczynności; przycisk „Wyloguj".
5. Limity: domyślnie 3 linki na godzinę na e-mail i na hash IP (tabela `login_tokens` lub rozszerzenie istniejących `*_attempts`).

**Ustawienia logowania w panelu admina** (zakładka „Ustawienia i użytkownicy", obsługiwane przez `AdminSettings`, zapis do `settings.json` jak pozostałe ustawienia, z walidacją zakresów):

| Klucz | Znaczenie | Domyślnie | Dozwolony zakres |
|---|---|---|---|
| `login_link_ttl_minutes` | ważność linku logującego | 4320 (3 dni) | 5–10080 (do 7 dni) |
| `login_session_hours` | czas sesji zawodnika po zalogowaniu | 8 | 1–72 |
| `login_links_per_hour` | limit linków na e-mail / IP na godzinę | 3 | 1–20 |
| `login_mode` | `public` (obecny formularz anonimowy) lub `login` | `public` | — |

Przy długiej ważności (3 dni) obowiązują dodatkowe zasady: link jest zawsze jednorazowy, a wysłanie nowego linku unieważnia wcześniejsze niewykorzystane linki tego zawodnika (mniejsze ryzyko przy przekazaniu lub przechwyceniu maila). Domyślna sesja po zalogowaniu pozostaje krótka (8 h).

Zmiana ważności dotyczy tylko nowo wysłanych linków; już wysłane zachowują termin zapisany w `login_tokens.expires_at`. Treść e-maila z linkiem pokazuje aktualny czas ważności.

Uwaga: link logujący jest wysyłany przez `mail()` na hostingu VH.pl — zależność od SPF/DKIM i dostarczalności (już dziś jest to ograniczenie). Rozważyć opcjonalnie SMTP (patrz „Dodatkowe rozwiązania").

Alternatywa odrzucona: hasła zawodników — więcej obsługi (reset, wycieki), brak korzyści przy tak małej grupie.

## 4. Model danych (nowe tabele)

```sql
athletes (
  id, first_name, last_name, email UNIQUE, license_number,
  active TINYINT DEFAULT 1, created_at, last_login_at
)

login_tokens (
  id, athlete_id FK, token_hash CHAR(64) UNIQUE,
  expires_at, used_at NULL, ip_hash CHAR(64), created_at
)

applications (
  id, athlete_id FK, license_year SMALLINT,
  status ENUM('draft','submitted','unlock_requested','unlocked','archived'),
  data_json MEDIUMTEXT,          -- pola formularza: patent, PESEL, telefon, dyscypliny, starty
  submitted_at NULL, unlock_requested_at NULL, unlocked_at NULL, archived_at NULL,
  pdf_path NULL, pdf_sha256 NULL,
  created_at, updated_at,
  UNIQUE KEY (athlete_id, license_year)      -- „jeden wniosek na rok"
)

application_events (               -- dziennik zdarzeń / audyt
  id, application_id FK, actor ENUM('athlete','admin','system'),
  actor_id NULL, event VARCHAR(30), note VARCHAR(255) NULL, created_at
)
```

Dane osobowe (imię, nazwisko, licencja) pochodzą z `athletes`, nie są edytowalne przez zawodnika — to spełnia „automatycznie wpisane". `data_json` trzyma resztę, by schemat nie zmieniał się przy każdej poprawce formularza.

## 5. Stany wniosku

```
(brak) --Zapisz--> draft --Wyślij--> submitted
submitted --"Poproś o odblokowanie"--> unlock_requested
submitted / unlock_requested --admin: Odblokuj--> unlocked (= edytowalny jak draft)
unlocked --Wyślij--> submitted (nowa wersja PDF; poprzednia zachowana)
dowolny --admin: Archiwizuj--> archived (tylko do odczytu; admin może przywrócić)
```

Zasady:
- Edycja dozwolona tylko w `draft` i `unlocked` — **egzekwowana po stronie serwera**, nie tylko ukryciem przycisków.
- Zawodnik widzi swoje wnioski wszystkich lat (lista: rok, status, data); nowy rok tworzy się jednym kliknięciem (rok z `license_year`, kolejne lata na życzenie admina).
- Prośba o odblokowanie: krótkie pole „powód" (opcjonalne) + e-mail do administratora z linkiem do wniosku.
- Każda zmiana stanu zapisuje wiersz w `application_events`.

## 6. Dokumenty (PDF) i „do dyspozycji"

- Przy **Wyślij**: generacja PDF (`PdfFiller`), zapis w katalogu **poza webrootem** lub w katalogu z `Deny from all` (jak `download_pdf/`), nazwa np. `applications/2027/<id>-v<n>.pdf` z losowym członem. Wysyłka e-mailem do `recipients` jak dziś + zapis kopii.
- Każde ponowne wysłanie tworzy nową wersję (`v2`, …); stare pozostają — historia zmian.
- Archiwizacja **nie usuwa** plików ani rekordów; zmienia tylko status i ukrywa wniosek z domyślnych list. Brak funkcji twardego usuwania w UI (ewentualnie tylko ręcznie w bazie).
- Pobranie PDF: zawodnik — tylko własne; admin — wszystkie; zawsze przez skrypt PHP z kontrolą uprawnień, nigdy bezpośredni URL.
- Suma kontrolna SHA-256 w bazie pozwala wykazać, że dokument nie został zmieniony.

## 7. Panel administratora (rozszerzenie `admin.php`)

Nowe zakładki:
1. **Zawodnicy**: lista z edycją (imię, nazwisko, e-mail, nr licencji, aktywny), dodawanie pojedyncze, **import CSV** (kolumny: imię, nazwisko, e-mail, licencja; podgląd i raport błędów przed zapisem), eksport CSV. Walidacja: poprawny e-mail, licencja zgodna z istniejącym formatem walidacji, unikalność e-maila.
   - Zamiast „pliku, który mógłbym edytować": główne źródło prawdy = tabela w bazie edytowana w panelu + import/eksport CSV (praktyczniejsze niż plik na dysku, bo nie wymaga FTP; edycja w Excelu przez CSV zostaje możliwa).
2. **Wnioski**: tabela z filtrami (rok, status, szukaj po nazwisku/licencji), widoczne wszystkie `draft/submitted/unlock_requested/unlocked/archived`; akcje: podgląd, pobierz PDF, **Odblokuj**, **Archiwizuj/Przywróć**, historia zdarzeń. Wyróżnienie próśb o odblokowanie (licznik w zakładce).
3. Akcje zbiorcze: archiwizacja całego roku, eksport listy wniosków do CSV.

Wszystkie akcje przez `admin_api.php` z CSRF (istniejący wzorzec).

## 8. Zawodnik: ekran formularza

- Nagłówek: imię, nazwisko, nr licencji (tylko do odczytu), rok.
- Reszta jak dziś: patent, PESEL, telefon (opcjonalne), dyscypliny, do 8 startów, „Wyszukaj moje starty" (teraz po zapisanej licencji).
- Przyciski zależne od stanu: `draft/unlocked` → **Zapisz**, **Wyślij**, Pobierz PDF; `submitted` → pola tylko do odczytu, **Poproś o odblokowanie**, Pobierz PDF; `unlock_requested` → informacja „prośba wysłana".
- Captcha przy wysyłce: po wprowadzeniu logowania można ją **usunąć** (zalogowany, ograniczony do listy użytkownik) — decyzja do podjęcia.
- Zapis roboczy bez wymagania kompletności; pełna walidacja dopiero przy **Wyślij**.
- Ostrzeżenie o niezapisanych zmianach przy wyjściu ze strony.

## 9. Bezpieczeństwo i prywatność (ważne)

- **Zmiana zasady prywatności:** README mówi, że dane nie są zapisywane. Nowa wersja zapisuje dane osobowe, w tym **PESEL** (dane szczególnie chronione). Wymagane: zaktualizowanie README i informacji o przetwarzaniu (RODO), określenie okresu retencji, osoby administrującej.
- Rekomendacja: **nie przechowywać PESEL w bazie jawnie** — szyfrować kolumnę (`openssl_encrypt`, AES-256-GCM, klucz w `local.php` poza repozytorium) lub nie zapisywać w wersji roboczej, a jedynie w PDF. Do decyzji (patrz pytania).
- Tokeny logowania: tylko hash w bazie, jednorazowe, krótka ważność, brak ujawniania istnienia konta.
- Sesja: `HttpOnly`, `SameSite=Lax`, `Secure`, regeneracja ID po logowaniu, osobne klucze sesji dla zawodnika i admina.
- Autoryzacja obiektowa: każde zapytanie o wniosek filtruje po `athlete_id` z sesji (ochrona przed IDOR).
- CSRF na każdej akcji zapisu; blokada edycji wg stanu po stronie serwera; transakcje i `SELECT … FOR UPDATE` przy zmianie stanu (podwójne kliknięcie „Wyślij").
- Pliki PDF poza webrootem lub zablokowane w `.htaccess`; losowe nazwy.
- Kopia zapasowa: dokumenty i baza muszą trafić do backupu hostingu — dopisać do README.

## 10. Powiadomienia e-mail

- Zawodnik: link logujący; potwierdzenie wysłania wniosku (z PDF lub linkiem); informacja o odblokowaniu.
- Administrator: nowa prośba o odblokowanie; opcjonalnie nowy wniosek wysłany (obecnie robią to `recipients`).
- Wspólny szablon i funkcja wysyłki (wydzielić z `index.php`).

## 11. Plan wdrożenia (etapy)

**Etap 0 — refaktor bez zmiany zachowania**
- Wydzielić z `index.php` walidację, mailer i szablon formularza (patrz 1a); `index.php` ma działać identycznie. Uruchomić `php tests/*.php` i sprawdzić ręcznie pobranie PDF oraz wyszukiwanie startów.

**Etap 1 — fundament**
- Rozszerzyć `schema.sql`/`Schema::ensure` o 4 tabele.
- Klasy: `AthleteAuth`, `ApplicationRepository`, `ApplicationService` (przejścia stanów); walidacja i mailer z etapu 0.
- Testy: przejścia stanów, unikalność roku, tokeny (SQLite jak w `StartLookupTest`, o ile zapytania pozostaną przenośne; w przeciwnym razie test na MySQL).

**Etap 2 — panel admina: zawodnicy**
- CRUD + import/eksport CSV.

**Etap 3 — logowanie zawodnika**
- `login.php`, `logout.php`, wysyłka linków, limity.

**Etap 4 — formularz zawodnika**
- `applications.php` (lista lat) i edycja wniosku; Zapisz / Wyślij / prośba o odblokowanie; PDF + zapis wersji.
- Zachować dotychczasowy anonimowy `index.php` pod przełącznikiem w `settings.json` (`mode: "public" | "login"`) na czas przejścia.

**Etap 5 — panel admina: wnioski**
- Lista, filtry, odblokowanie, archiwizacja, historia, pobieranie PDF.

**Etap 6 — porządki**
- Aktualizacja README (prywatność, struktura, wdrożenie), retencja, backup, test na hostingu VH.pl.

## 12. Dodatkowe rozwiązania (propozycje)

1. **Kod jednorazowy zamiast/obok linku** (6 cyfr w mailu) — odporne na skanery linków w skrzynkach firmowych, które „klikają" linki i zużywają token.
2. **Przypomnienia**: e-mail do zawodników z nieukończonym wnioskiem przed końcem terminu (cron / ręczny przycisk admina „wyślij przypomnienie"); zapis daty graniczej roku w ustawieniach.
3. **Tworzenie wniosków na nowy rok jednym kliknięciem** przez admina (kopiowanie danych z poprzedniego roku jako szkic, bez startów).
4. **Wstępne wypełnienie z poprzedniego roku** (patent, telefon) przy zakładaniu nowego wniosku.
5. **Statusy dodatkowe**: „zaakceptowany / do poprawy" z komentarzem admina widocznym dla zawodnika (rozszerzenie bez zmiany reszty modelu).
6. **SMTP** (np. PHPMailer lub własny klient) zamiast `mail()` — lepsza dostarczalność linków logujących, ale wprowadza zależność (obecnie projekt jest bez zewnętrznych bibliotek).
7. **Eksport zbiorczy ZIP** wszystkich PDF z danego roku.
8. **Rejestr zdarzeń** widoczny dla admina (kto/kiedy zmienił status) — już ujęty w `application_events`.
9. **Samorejestracja z zatwierdzeniem**: zawodnik spoza listy prosi o dostęp, admin akceptuje jednym kliknięciem (zamiast ręcznego dopisywania).
10. **Dwa poziomy ról** w panelu (np. „sekretarz" tylko do wniosków, „admin" także do ustawień) — jeśli administratorów będzie więcej.

## 13. Ryzyka

| Ryzyko | Mitygacja |
|---|---|
| Linki logujące trafiają do spamu | SPF/DKIM, kod jednorazowy, ewentualnie SMTP; komunikat „sprawdź spam". |
| Wyciek danych osobowych (PESEL) | Szyfrowanie kolumny, minimalna retencja, brak PESEL w logach/e-mailach tam, gdzie to możliwe. |
| Wyścigi przy zmianie stanu | Transakcje + blokada wiersza. |
| Rosnący rozmiar katalogu z PDF | Archiwizacja logiczna; opcjonalny eksport ZIP i przeniesienie starych lat poza hosting. |
| Hosting współdzielony (limity, brak crona) | Przypomnienia uruchamiane ręcznie z panelu. |

## 14. Pytania do ustalenia przed startem

1. Czy zachować dotychczasowy anonimowy formularz równolegle, czy zastąpić go całkowicie?
2. PESEL: zapisywać (zaszyfrowany) czy tylko wstawiać do PDF bez trwałego zapisu?
3. Czy po zalogowaniu usuwamy captchę?
4. Czy wysyłka do `recipients` ma zostać (i dodatkowo zapis w bazie), czy wniosek ma tylko trafiać do panelu admina?
5. Okres przechowywania dokumentów (np. 5 lat) i kto jest administratorem danych?
6. Czy zawodnik może sam zakładać wniosek na kolejny rok, czy tworzy go administrator?
7. Zakres początkowy: czy wystarczy lista zawodników importowana z CSV, czy potrzebna samorejestracja?
8. Czy więcej niż jedna osoba będzie obsługiwać panel (role)?
