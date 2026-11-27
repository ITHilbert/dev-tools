<?php

declare(strict_types=1);

/*
 * Ergänzt die Agenten-Ausgabe von laravel/pao um PHPUnit-eigene Probleme (#2286).
 *
 * pao meldet bei PHPUnit-Warnungen, -Deprecations, -Notices und -Errors "result":"passed",
 * obwohl PHPUnit mit Exit-Code 1 endet. Diese Datei hängt in Agenten-Sitzungen eine zweite
 * JSON-Zeile an. Entfernen, sobald laravel/pao diese Probleme selbst meldet.
 */

use ITHilbert\DevTools\PhpunitProblemeAusgabe;

try {
    PhpunitProblemeAusgabe::registrieren($_SERVER['argv'] ?? null);
} catch (Throwable $fehler) {
    // Darf nie einen Lauf oder einen anderen Befehl abbrechen.
    PhpunitProblemeAusgabe::fehlerMelden($fehler);
}
