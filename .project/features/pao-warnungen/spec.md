# pao-warnungen — PHPUnit-Probleme in der Agenten-Ausgabe (#2286)

Art: Bugfix. Risiko: normal. Paket: `ithilbert/dev-tools` (bisher Metapaket ohne Code).

## Problem
`laravel/pao` ersetzt in Agenten-Sitzungen (`CLAUDECODE`, `AI_AGENT` …) die PHPUnit-Ausgabe durch eine JSON-Zeile. Bei PHPUnit-eigenen Problemen (z. B. Data Provider liefert mehr Argumente als die Testmethode nimmt) steht dort `"result":"passed"`, der Prozess endet aber mit Exit-Code 1. Agenten halten rote Läufe für grün.

## Lösung
dev-tools bringt eine Datei mit (`autoload.files`), die in Agenten-Sitzungen einen PHPUnit-Event-Subscriber registriert. Nach der pao-Zeile gibt sie eine zweite JSON-Zeile aus, wenn PHPUnit selbst Probleme gemeldet hat. Kein Eintrag in der `phpunit.xml` der Projekte nötig. Gleiche Idee wie pao (Datei in `autoload.files`).

## Akzeptanzkriterien
- **AK1** Gegeben eine Testklasse, deren Data Provider mehr Argumente liefert, als die Testmethode nimmt, und eine Agenten-Sitzung (`CLAUDECODE=1`). Wenn `vendor/bin/phpunit` läuft. Dann steht in der Ausgabe eine JSON-Zeile mit `"tool":"phpunit"` und `"result":"failed"`.
- **AK2** Gegeben der Fall aus AK1. Dann enthält diese Zeile `phpunit_warnings` (Anzahl der betroffenen Tests, hier 1) und `phpunit_warning_details` mit je `test` (Klasse::Methode) und `message` (Text der PHPUnit-Warnung).
- **AK3** Gegeben der Fall aus AK1. Dann steht die neue Zeile **nach** der pao-Zeile (letzte Zeile der Ausgabe), und der Exit-Code des Prozesses bleibt unverändert (1).
- **AK4** Gegeben PHPUnit-Deprecations, -Notices oder -Errors des Frameworks (nicht Warnungen aus dem Testcode). Dann erscheinen sie entsprechend mit `phpunit_deprecations`, `phpunit_notices`, `phpunit_errors` und `…_details`, und `result` ist `failed`, sobald PHPUnit mit Exit-Code ≠ 0 endet (Berechnung wie PHPUnit selbst über `ShellExitCodeCalculator`; schlägt sie fehl, gilt jedes PHPUnit-Problem als `failed`).
- **AK5** Gegeben ein Lauf ohne PHPUnit-Probleme (grüne Tests). Dann gibt die Datei nichts aus: die Ausgabe enthält genau die pao-Zeile mit `"result":"passed"`.
- **AK6** Gegeben ein Lauf außerhalb einer Agenten-Sitzung (keine Agenten-Variablen, `PAO_DISABLE` nicht nötig). Dann gibt die Datei nichts aus; PHPUnit zeigt seine normale Ausgabe.
- **AK7** Gegeben, dass PHPUnit nicht installiert ist oder die Datei außerhalb von PHPUnit geladen wird (z. B. `php artisan about`, `composer dump-autoload`). Dann passiert nichts (kein Fehler, keine Ausgabe).

## Randfälle
- Paratest und Pest werden nicht getestet; die Datei verhält sich dort nach bestem Wissen gleich, bricht aber nie einen Lauf ab (alles in `try/catch (\Throwable)`).
- Bei `--help`, `--version`, `worker` gibt sie nichts aus (wie pao).

## Nicht-Ziele
- Kein Patch an `laravel/pao` (der Upstream-Pull-Request läuft über den Torrent-Admin).
- Keine Änderung der Exit-Codes.
- Kein Eintrag in `phpunit.xml` der Projekte.

## Entscheidungsspielraum
Dateiname, Namespace, Aufbau der Klassen, Testaufbau (Fixture-Projekt im Test, Aufruf per Prozess) frei. Paket wird von `metapackage` auf `library` umgestellt (Voraussetzung für `autoload`), Dev-Abhängigkeiten bleiben in `require`.
