# Spec pao-runner (#2434)
Risiko: normal
Art: Bugfix (Nachtrag zu pao-warnungen, `.project/features/pao-warnungen/spec.md`, AK4). Fund „sollte“ aus dem Review: PHPUnit-Probleme, die der Test-Runner selbst auslöst (nicht ein Test), fehlen in der Zusatzzeile.
Status: freigegeben (Task #2434 `freigabe`, Reviewer-Fund nach #1934; Moderator selbst im automode)
Rückbau: entfällt (kein Übergangsstand)

## Ziel
`src/PhpunitProblemeAusgabe.php` wertet zusätzlich `testRunnerTriggeredDeprecationEvents()`, `testRunnerTriggeredNoticeEvents()` und `testRunnerTriggeredWarningEvents()` von `TestResult` aus. Damit zeigt die Zusatzzeile auch dann ein Problem, wenn PHPUnit wegen einer `--fail-on-…`-Option oder einer veralteten CLI-Option mit Exit 1 endet.

## Akzeptanzkriterien
- **AK1** Gegeben ein Lauf in einer Agenten-Sitzung (`CLAUDECODE=1`) mit grünem Test und einer veralteten PHPUnit-CLI-Option, die der Runner als Deprecation meldet (z. B. `--do-not-cache-result` unter PHPUnit 13; kein solcher Fall unter PHPUnit 12: dann einen anderen vom Runner gemeldeten Anlass nutzen, Test-Writer entscheidet), Wenn zusätzlich `--fail-on-phpunit-deprecation` gesetzt ist (Exit 1), Dann steht nach der pao-Zeile eine Zusatzzeile mit `result` `failed`, `phpunit_runner_deprecations` (Anzahl) und `phpunit_runner_deprecations_details` (je `message`, ohne `test`).
- **AK2** Gegeben derselbe Lauf ohne `--fail-on-phpunit-deprecation` (Exit 0), Dann steht die Zusatzzeile mit `result` `passed` und denselben Feldern.
- **AK3** Gegeben ein Lauf ohne Runner-Probleme, Dann kommt keine zusätzliche Zeile (wie bisher); die bestehenden Tests aus `tests/Feature/PaoWarnungenTest.php` bleiben grün.
- **AK4** Gegeben Runner-Notices bzw. -Warnungen, Dann erscheinen sie entsprechend als `phpunit_runner_notices` / `phpunit_runner_warnings` mit `…_details` (nur wenn ein Fixture sie auslösen kann; sonst Prüfung am Code per Test, der die Getter-Namen in `ARTEN` abdeckt — Test-Writer entscheidet und nennt den Grund).
- **AK5** README-Abschnitt „Agenten-Ausgabe: PHPUnit-Probleme“ nennt die Runner-Felder.

## Nicht-Ziele
Parallelläufe (#2429), Exit-Code-Änderungen.

## Entscheidungsspielraum
Feldnamen wie oben (Vorsilbe `phpunit_runner_`), Aufbau der Klasse, Testaufbau.
