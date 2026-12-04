# elo

Ranking bilardowy liczony systemem Elo: tabela graczy z rangami, historia meczów ze zmianą punktów,
strony graczy z bilansem przeciwko rywalom, wykres rankingu i sezony.

## Wymagania

- PHP 8.2+ z rozszerzeniami `pdo_sqlite` i `mbstring` (`intl` opcjonalnie, dla sortowania po polskim alfabecie)
- Serwer WWW z katalogiem głównym ustawionym na `public_html/`

## Uruchomienie lokalne (Lando)

```bash
lando start
lando composer install          # tylko narzędzia deweloperskie (testy, PHPStan)
lando hash-password > auth.json # ustawia hasło admina
```

## Hasło admina

Hasło jest w pliku `auth.json` w katalogu głównym projektu (poza `public_html/`, nie trafia do repozytorium):

```json
{"password_hash": "$2y$10$..."}
```

Hash generuje `php bin/hash-password.php > auth.json` (albo `lando hash-password > auth.json`).
Stary format z hasłem jawnym tekstem (`[{"password": "..."}]`) nadal działa, ale po zalogowaniu
aplikacja pokazuje ostrzeżenie, żeby go zamienić.

Po 5 nieudanych próbach logowania z jednego adresu IP logowanie jest blokowane na 15 minut.

## Dane

Wszystko jest w bazie SQLite `data/elo.sqlite`. Katalog `data/` musi być zapisywalny przez serwer WWW
i leży poza `public_html/`, więc nie da się go pobrać przez przeglądarkę.
Kopia zapasowa to kopia tego pliku (najbezpieczniej `sqlite3 data/elo.sqlite ".backup kopia.sqlite"`).

### Migracja ze starej wersji (pliki JSON)

Przy pierwszym uruchomieniu nowej wersji dane z `public_html/players.json` i `public_html/matches.json`
są automatycznie importowane do bazy jako „Sezon 1”:

- historia meczów w plikach nie zaczynała się od 1300 pkt (wcześniejsze mecze zostały usunięte),
  więc ranking każdego gracza sprzed jego pierwszego meczu w pliku jest wyliczany z zapisanych wyników;
- import sprawdza, że odtworzona historia daje **dokładnie** te same rankingi co `players.json`.
  Jeśli coś się nie zgadza, import jest wycofywany w całości, a błąd trafia do logu PHP.

Po sprawdzeniu, że ranking wygląda tak jak wcześniej, usuń oba pliki JSON z `public_html/`.

## Wdrożenie

1. Wgraj `src/`, `templates/`, `public_html/` i `bin/` (katalog `vendor/` nie jest potrzebny na serwerze).
2. Utwórz katalog `data/` obok `public_html/` z prawem zapisu dla serwera WWW.
3. Umieść `auth.json` obok `public_html/`.

## Jak liczony jest ranking

- Każdy gracz zaczyna sezon z 1300 pkt, współczynnik K = 40.
- Ranking nie jest zapisywany, tylko przeliczany z historii meczów sezonu. Dzięki temu usunięcie
  pomyłkowo wpisanego meczu (przycisk „Usuń” w historii) poprawnie przelicza wszystkie późniejsze wyniki.
- „Zakończ sezon i zacznij nowy” archiwizuje bieżący sezon (można go dalej przeglądać)
  i zaczyna nowy, w którym wszyscy wracają do 1300 pkt.
- Plakietka „mało meczów” oznacza mniej niż 5 meczów w sezonie, czyli ranking jeszcze niepewny.

## Testy i analiza statyczna

```bash
lando test       # PHPUnit
lando phpstan    # PHPStan, poziom 8
```

## Struktura

```
public_html/   index.php (front controller), assets, strony błędów
src/Domain/          logika: Elo, rangi, przeliczanie sezonu (bez zależności od bazy i HTTP)
src/Application/     przypadki użycia: dodaj gracza, zapisz/usuń mecz, nowy sezon
src/Infrastructure/  SQLite, import starych danych, logowanie, sesja
src/Web/             obsługa żądań, szablony, dane wykresu
templates/     szablony HTML
tests/         testy PHPUnit
bin/           skrypty CLI
data/          baza SQLite (poza repozytorium)
```
