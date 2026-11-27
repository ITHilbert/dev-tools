# Plan pao-warnungen (#2286)

Stand: Spec geschrieben (selbst freigegeben, automode), Tests offen.
Branch: `fix/pao-warnungen` (Paket-Repo), Host-Branch `fix/pao-warnungen-2286`.

## Aufgaben
- T1 [senior] Autoload-Datei + `composer.json` (`type: library`, `autoload.files`), README-Abschnitt — AK1–AK7 — Tests: tests/Feature/PaoWarnungenTest.php

Bestehende Tests: keine

Offener Punkt aa8f7ffcc22929f85 (1 Feldnamen Einzahl/Mehrzahl): AK-fremd (AK2 und AK4 sind genau so gebaut, Test grün; Vereinheitlichung kein AK)
Offener Punkt aa8f7ffcc22929f85 (2 Parallel-/paratest-Läufe ohne Zusatzzeile): AK-fremd (AK1–AK7 nennen `vendor/bin/phpunit`; Spec-Randfall „Paratest nicht getestet“); Folge-Task für Parallelläufe
Offener Punkt aa8f7ffcc22929f85 (3 Fehler per error_log): AK-fremd (AK7 bleibt grün)
Offener Punkt aa8f7ffcc22929f85 (4 Runner-eigene Deprecations nicht erfasst): AK-fremd (Spec nennt nur Test-ausgelöste Probleme)
Abweichung aa8f7ffcc22929f85: Fehlalarm: Coder meldet „keine“
Echtlauf: Tests grün (5/5) und Fixture-Lauf mit CLAUDECODE=1 über proc_open im Test; GATE GRÜN 20:44
Review: ausstehend (am Ende des Stapels)
Stand: T1 umgesetzt, GATE grün, Review am Ende.

Review 0/2: 1 muss, 1 sollte, 3 kann (nicht freigegeben, AK4: Zeile nur bei Exit ≠ 0; Behebung: Zeile bei jedem PHPUnit-Problem, result nach Exit-Code). Sollte → Folge-Task #2434.

Korrektur nach Review 0/2: Zeile bei jedem PHPUnit-Problem, result nach Exit-Code; Tests 7/7 grün. Nachprüfung (Review 1/2) folgt am Stapelende zusammen mit #2298.

Review 1/2: 0 muss, 0 sollte, 1 kann (freigegeben, Nachprüfung).
