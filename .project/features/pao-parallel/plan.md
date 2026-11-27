# Plan pao-parallel (#2429)

Branch `fix/pao-parallel-2429` (Paket-Repo dev-tools).

## Aufgaben
- T1 [pro] Zusatzzeile bei Binary `paratest` aus dem zusammengeführten Ergebnis, README — AK1–AK6 — Tests: tests/Feature/PaoParallelTest.php

Bestehende Tests: tests/Feature/PaoWarnungenTest.php tests/Feature/PaoRunnerTest.php

Offener Punkt torrent-packages_dev: keine
Echtlauf: CLAUDECODE=1 php vendor/bin/paratest im Fixture (PaoParallelTest per proc_open) Klick: entfällt (kein UI)
Review: entfällt (kleiner Fix, kein Sicherheitsbezug, keine Route/Migration)
Stand: Spec geschrieben, Tests offen.
