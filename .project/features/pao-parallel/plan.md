# Plan pao-parallel (#2429)

Branch `fix/pao-parallel-2429` (Paket-Repo dev-tools).

## Aufgaben
- T1 [pro] Zusatzzeile bei Binary `paratest` aus dem zusammengeführten Ergebnis, README — AK1–AK6 — Tests: tests/Feature/PaoParallelTest.php

Bestehende Tests: tests/Feature/PaoWarnungenTest.php tests/Feature/PaoRunnerTest.php

Offener Punkt torrent-packages_dev: keine
Echtlauf: CLAUDECODE=1 php vendor/bin/paratest im Fixture (PaoParallelTest per proc_open) Klick: entfällt (kein UI)
Review: entfällt (kleiner Fix, kein Sicherheitsbezug, keine Route/Migration)
Stand: Spec geschrieben, Tests offen.
Offener Punkt ad5ef7215d23a691e (pao dupliziert Detail-Events im Merge; zeile() entfernt identische Details im Paratest-Pfad): AK-fremd (Umsetzungsdetail, AK1/AK2 verlangen je Warnung einen Eintrag, Tests grün; Risiko identischer Doppelmeldungen desselben Tests angenommen)
Abweichung ad5ef7215d23a691e: keine
