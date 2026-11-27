# Kawiarnia — Google Sheets

Plugin eksportuje zamówienia WooCommerce do arkusza Google i cyklicznie importuje ceny oraz stany magazynowe z arkusza.

## Instalacja

1. W katalogu pluginu uruchom `composer install`. Biblioteki trafiają do ignorowanego przez Git `vendor/`.
2. Aktywuj „Kawiarnia — Google Sheets” w panelu WordPress. WooCommerce musi być aktywne.
3. Utwórz konto serwisowe Google, włącz Google Sheets API i udostępnij arkusz adresowi e-mail konta serwisowego z rolą edytora.
4. Umieść pobrany klucz JSON poza katalogiem publicznym strony i poza repozytorium. Nie dodawaj go do mediów WordPressa ani do katalogu pluginu.
5. W `wp-config.php` ustaw ścieżkę do klucza, przykładowo:

   ```php
   define( 'KAWIARNIA_SHEETS_KEY_FILE', '/ścieżka/poza/webrootem/keys/sheets.json' );
   ```

   Plugin odrzuca ścieżkę wskazującą do wnętrza `ABSPATH`. Nie przechowuje klucza w ustawieniach WordPressa.

6. W **WooCommerce → Google Sheets** zapisz ID arkusza i uruchom „Testuj połączenie”. ID to część URL pomiędzy `/d/` a `/edit`.

Bez klucza konto nie połączy się z Google. Plugin może być aktywowany wcześniej; test i zadania pokażą czytelny błąd, a harmonogram i ustawienia pozostaną gotowe.

## Arkusz

Zakładka `Zamowienia` przyjmuje kolumny A:F: numer zamówienia, data, miasto rozliczeniowe, pozycje, suma i status. Eksport jest kolejkowany, gdy status zmieni się na `processing` lub `completed`; Action Scheduler wykonuje go w tle. Unikalna akcja, meta zamówienia i sprawdzenie numeru w kolumnie A przed zapisem chronią przed ponownym dopisaniem zamówienia. Do arkusza nie trafiają imię, nazwisko ani pełny adres klienta.

Zakładka `Produkty` ma nagłówki w pierwszym wierszu oraz dane od wiersza 2: A: SKU, B: cena, C: stan magazynowy. Gdy ID arkusza i czytelny klucz poza webrootem są skonfigurowane, Action Scheduler co 15 minut aktualizuje istniejące produkty i warianty po SKU. Nieznane SKU i niepoprawne wartości trafiają do raportu na stronie ustawień. Import można też uruchomić przyciskiem „Importuj teraz”.

## Kolejki i motyw

Eksporty i import znajdziesz w **WooCommerce → Status → Zaplanowane działania**; błędy API są również zapisywane w logu WooCommerce pod źródłem `kawiarnia-sheets`. Harmonogram Action Schedulera wymaga ruchu na stronie, chyba że serwer uruchamia systemowy cron.

Integracja działa niezależnie od motywu. Sprawdź ją również po przełączeniu na domyślny motyw WordPressa, np. Twenty Twenty-Five.
