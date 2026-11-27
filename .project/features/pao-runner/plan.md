# Plan pao-runner (#2434)

Stand: Spec geschrieben (selbst freigegeben, automode), Tests offen.
Branch `fix/pao-runner` (Paket-Repo).

## Aufgaben
- T1 [pro] Runner-Events in `ARTEN`, README — AK1–AK5 — Tests: tests/Feature/PaoRunnerTest.php

Bestehende Tests: tests/Feature/PaoWarnungenTest.php

Offener Punkt a2d1317c5e93b7683 (PaoWarnungenTest nutzte die jetzt gemeldete Option --do-not-cache-result): AK-fremd (Testfixture; vom test-writer a303267e4e7c8ca57 auf --do-not-record-test-run-history umgestellt, Fälle und Aussagen unverändert)
Abweichung a2d1317c5e93b7683: Fehlalarm: Coder meldet „keine“
Echtlauf: Fixture-Läufe mit CLAUDECODE=1 über proc_open in PaoRunnerTest (Exit 1/0, pao-Zeile + Zusatzzeile), 12/12 grün
Review: entfällt (kleiner Fix, 29 Zeilen Produktivcode, kein Sicherheitsbezug, keine Route/Migration)
Stand: T1 umgesetzt, Tests 12/12, GATE folgt aus Log, Merge in Stapel 2.
