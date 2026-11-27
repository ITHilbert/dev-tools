# Prüfung: pao-warnungen — 2026-11-27 (Nachprüfung seit 9e31c61)
Paket `ithilbert/dev-tools`, Diff `9e31c61..39c4897` (45d348c Regressionstest AK4, 39c4897 Fix). Spec seit 9e31c61 unverändert, der Fix baut nur `ausgeben()`/`zeile()` in `src/PhpunitProblemeAusgabe.php` um (keine neue Klasse, keine Migration), deshalb Nachprüfung statt vollem Review.

Sonde: eigenes Fixture-Projekt im Scratchpad (Bootstrap = `packages/dev-tools/vendor/autoload.php`), echtes PHPUnit 13.4.8 und laravel/pao, Aufruf `php vendor/phpunit/phpunit/phpunit` mit `CLAUDECODE=1`. Fälle: nur Deprecation (Emitter), nur Notice (Emitter), nur Notice natürlich (Mock ohne Erwartung), nur Warnung (Data Provider mit zu vielen Argumenten), grün, nur Error (Emitter), nur Error natürlich (fehlender Data Provider), Deprecation mit `--fail-on-phpunit-deprecation`, `--version`, `--help`, `PAO_DISABLE=1`, ohne Agenten-Variablen, reines Laden des Autoloaders.

| AK / Aussage (Zitat) | Ergebnis | Nachweis |
|---|---|---|
| AK1 „Dann steht in der Ausgabe eine JSON-Zeile mit `"tool":"phpunit"` und `"result":"failed"`.“ | bestanden | Code berührt (`result` jetzt nach Exit-Code). Sonde `tests/warn`: Exit 1, zweite Zeile `{"tool":"phpunit","result":"failed",…}`. Test `test_warnung_aus_data_provider_…` grün |
| AK2 „enthält diese Zeile `phpunit_warnings` (Anzahl der betroffenen Tests, hier 1)“ | bestanden | Sonde: `"phpunit_warnings":1` |
| AK2 „und `phpunit_warning_details` mit je `test` (Klasse::Methode) und `message` (Text der PHPUnit-Warnung)“ | bestanden | Sonde: `[{"test":"WTest::test_x","message":"Data set #0 provided by WTest::d has more arguments (2) than the test method accepts (1)"}]` |
| AK3 „Dann steht die neue Zeile **nach** der pao-Zeile (letzte Zeile der Ausgabe)“ | bestanden | In allen Sonden mit Problem ist die neue Zeile die letzte, davor die pao-Zeile. Reihenfolge-Mechanik vom Fix nicht berührt |
| AK3 „und der Exit-Code des Prozesses bleibt unverändert (1)“ | bestanden | Sonde `tests/warn` Exit 1; Exit 0 bei Deprecation/Notice allein, 2 bei Error, wie PHPUnit selbst (Gegenprobe ohne Agent: „OK, but there were issues!“). Der Code setzt keinen Exit-Code |
| AK4 „Gegeben PHPUnit-Deprecations, -Notices oder -Errors des Frameworks … Dann erscheinen sie entsprechend mit `phpunit_deprecations`, `phpunit_notices`, `phpunit_errors` und `…_details`“ | bestanden | Behebung des muss-Funds. Sonden je Art einzeln: `tests/dep` Exit 0 → Zeile mit `phpunit_deprecations:1` + `phpunit_deprecations_details`; `tests/notice` und `tests/notice_nat` (echte PHPUnit-Notice „No expectations were configured for the mock object …“) Exit 0 → Zeile mit `phpunit_notices:1` + Details; `tests/error` und `tests/error_nat` (echter PHPUnit-Error „The data provider ENTest::fehlt … is invalid“) Exit 2 → Zeile mit `phpunit_errors:1` + Details. Neuer Test `test_einzelnes_phpunit_problem_ohne_fehlerstatus_erscheint_mit_result_passed` (Data Sets deprecation, notice) prüft je Art allein, Exit 0, Anzahl, Details, Text und Testname |
| AK4 „und `result` ist `failed`, sobald PHPUnit mit Exit-Code ≠ 0 endet (Berechnung wie PHPUnit selbst über `ShellExitCodeCalculator`)“ | bestanden | Sonden: Exit 0 → `"result":"passed"` (dep, notice), Exit ≠ 0 → `"result":"failed"` (warn, error, error_nat, dep mit `--fail-on-phpunit-deprecation` Exit 1). Der neue Test hat die Gegenprobe Warnung → failed |
| AK4 „schlägt sie fehl, gilt jedes PHPUnit-Problem als `failed`“ | teilweise | Unverändert nur durch Lesen geprüft: `exitCode()` liefert im `catch (Throwable)` 1, `ausgeben()` setzt dann `failed`. Kein Lauf mit scheiternder Berechnung (wie Prüfung 9e31c61) |
| AK5 „Dann gibt die Datei nichts aus: die Ausgabe enthält genau die pao-Zeile mit `"result":"passed"`.“ | bestanden | Code berührt (Abbruch nur noch bei `$zeile === null`). Sonde `tests/gruen`: genau eine Zeile, `"result":"passed"`, Exit 0. Test `test_gruener_lauf_…` grün |
| AK6 „Dann gibt die Datei nichts aus“ | bestanden | Sonde ohne Agenten-Variablen mit `tests/dep`: keine JSON-Zeile; `CLAUDECODE=1 PAO_DISABLE=1`: keine JSON-Zeile |
| AK6 „PHPUnit zeigt seine normale Ausgabe.“ | bestanden | Sonde: „OK, but there were issues! Tests: 1, Assertions: 1, PHPUnit Deprecations: 1.“ |
| AK7 „Gegeben, dass PHPUnit nicht installiert ist … Dann passiert nichts (kein Fehler, keine Ausgabe).“ | teilweise (Prüfung 9e31c61) | übernommen, vom Fix nicht berührt: nur durch Lesen geprüft, kein Lauf ohne PHPUnit |
| AK7 „oder die Datei außerhalb von PHPUnit geladen wird … Dann passiert nichts (kein Fehler, keine Ausgabe).“ | bestanden | Sonde `CLAUDECODE=1 php -r 'require …/vendor/autoload.php'` → nur `ok`, Exit 0. Test `test_laden_des_autoloaders_…` grün |
| Randfall „Paratest und Pest … bricht aber nie einen Lauf ab“ | teilweise | übernommen (Prüfung 9e31c61). `-p` aus `AUSGESCHLOSSENE_ARGUMENTE` entfernt: `-p` ist keine PHPUnit-Option; `php artisan test -p` startet paratest, das über `BINARIES` ohnehin nicht greift. Parallelläufe: bekannte Grenze #2429 |
| Randfall „Bei `--help`, `--version`, `worker` gibt sie nichts aus (wie pao).“ | bestanden | Sonden `--version`, `--help` mit `CLAUDECODE=1`: keine JSON-Zeile. `worker` weiter in der Liste (nur Lesen) |
| Nicht-Ziel „Kein Patch an `laravel/pao`“ | bestanden (Prüfung 9e31c61) | Fix-Diff berührt kein vendor |
| Nicht-Ziel „Keine Änderung der Exit-Codes.“ | bestanden | siehe AK3 |
| Nicht-Ziel „Kein Eintrag in `phpunit.xml` der Projekte.“ | bestanden | Sonden-`phpunit.xml` ohne Extension |
| Spielraum „Paket wird von `metapackage` auf `library` umgestellt …“ | bestanden (Prüfung 9e31c61) | `composer.json` vom Fix nicht berührt |

README: Die Abweichung („Zeile erscheint nur bei Exit ≠ 0“) ist entfernt; die neuen Sätze (Zeile bei jedem PHPUnit-eigenen Problem, `result` nach Exit-Code, `failed` bei scheiternder Berechnung) stimmen mit Code und Sonde überein.

## Sicherheit
Fix-Diff ohne Bezug zu Rechten, Daten oder Eingaben von außen. Ausgabe weiterhin nur im Entwicklungsprozess, `JSON_THROW_ON_ERROR` im `try/catch`. Kein Fund.

## Regressionen
- `PAO_DISABLE=1 php vendor/phpunit/phpunit/phpunit tests/Feature/PaoWarnungenTest.php` (im Paket): OK, 7 Tests, 66 Assertions, ein Lauf.
- Bestehende Tests laut `plan.md`: keine. Ganze Suite nicht (kein `SUITE: ja`).

## Funde: 0 muss, 0 sollte, 1 kann
- kann: Der Regressionstest deckt nur Deprecation und Notice einzeln ab; ein Error allein ist nur über die Sonde belegt (der kombinierte AK4-Test enthält ihn mit Deprecation und Notice).
- Übernommen aus 9e31c61: sollte Runner-eigene Probleme → #2434 (bekannte Grenze, kein neuer Fund); die beiden übrigen kann-Funde (`registrieren()`-Reihenfolge, `.gitattributes`) bestehen weiter, der kann-Fund `-p` ist erledigt.

## Neue Tasks: keine

## Fehlerprotokoll
- keine

## Fazit: freigegeben
