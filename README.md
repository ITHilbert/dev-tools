# ithilbert/dev-tools

Sammelpaket mit den gemeinsamen Entwicklerwerkzeugen aller Laravel-Projekte der IT-Hilbert GmbH. Im Kern bündelt es Abhängigkeiten mit zentral gepflegten Versionen. Dazu kommt eine kleine Ergänzung für die Testausgabe in Agenten-Sitzungen (siehe „Agenten-Ausgabe: PHPUnit-Probleme“). Deshalb ist das Paket seit #2286 eine `library` und kein Metapackage mehr.

**Nur für Laravel 13.** Ältere Laravel-Versionen sind per `conflict` ausgeschlossen.

## Enthalten

| Paket | Zweck |
|---|---|
| laravel/boost | MCP-Server für KI-Agenten (Artisan, Datenbank, Doku) |
| laravel/pao | Testausgabe für KI-Agenten |
| laravel/pint | Code-Style |
| larastan/larastan | Statische Analyse (PHPStan) |
| laravel/pail | Log-Ausgabe im Terminal |
| barryvdh/laravel-debugbar | Debugbar im Browser |
| nunomaduro/collision | Fehlerausgabe in der Konsole |
| mockery/mockery | Mocks für Tests |
| fakerphp/faker | Testdaten für Factories |
| phpunit/phpunit | Testframework (PHPUnit 12 oder 13) |
| brianium/paratest | Parallele Tests (`php artisan test --parallel`) |

Nicht enthalten: `laravel/sail`. Bei Bedarf im Projekt selbst einbinden.

## Installation

**Nur als Dev-Abhängigkeit installieren.** Sonst landen die Werkzeuge auf dem Produktivserver.

```bash
composer require --dev ithilbert/dev-tools:^1.0
```

Wenn die Pakete vorher einzeln in `require-dev` stehen, dort entfernen.

Produktiv-Deployment immer mit `composer install --no-dev --optimize-autoloader`.

## Laravel Boost: nur MCP, keine Skills

Unsere Skills und Guidelines liegen im Projekt bzw. im Agent-Template. Boost soll nichts davon einspielen.

```bash
php artisan boost:install
```

Bei der Auswahl nur den **MCP-Server** aktivieren, **keine** Guidelines und **keine** Skills. Die Auswahl steht danach in `boost.json` und gilt auch für `boost:update`.

## Versionen und PHPUnit

Das Paket wird über Versions-Tags (`1.0.0`, `1.1.0` …) eingebunden, nicht über `dev-main`. *Warum:* Projekte mit `minimum-stability: stable` können `dev-main` nur mit `@dev` einbinden (excel-programmierer.com, Task #716).

PHPUnit 12 (ab 12.5.14) und PHPUnit 13 sind zugelassen. Welche Version installiert wird, legt das Projekt selbst fest, z. B. mit `"phpunit/phpunit": "^13.4"` in `require-dev`. paratest wird passend dazu aufgelöst.

### paratest höchstens 7.26.0 (wegen laravel/pao)

`brianium/paratest` ab 7.26.1 ist per `conflict` ausgeschlossen. *Warum:* laravel/pao (bis 1.1.5) baut `WrapperRunner::run()` von paratest nach und kennt das in 7.26.1 eingeführte `runTmpDir` nicht. In Agent-Sessions bricht dann jeder Parallellauf mit „Typed property … `$runTmpDir` must not be accessed before initialization“ ab (Task #834). pao steckt auch im Laravel-13-Skeleton, deshalb wird paratest begrenzt und nicht pao entfernt.

- PHPUnit 13 läuft damit mit paratest 7.26.0, also PHPUnit 13.4.x. PHPUnit 12 ist nicht betroffen (paratest 7.20).
- Nachteil: Der Sicherheitsfix aus paratest 7.26.1 fehlt (Worker-Dateien in einem privaten Ordner je Lauf). Er betrifft nur Rechner, auf denen mehrere Benutzer arbeiten. dev-tools läuft nur auf Entwicklerrechnern.
- Aufheben, sobald eine laravel/pao-Version `runTmpDir` unterstützt: `conflict` hier entfernen, pao-Untergrenze auf diese Version setzen, neuer Tag.

## Agenten-Ausgabe: PHPUnit-Probleme

laravel/pao ersetzt in Agenten-Sitzungen (`CLAUDECODE`, `AI_AGENT` …) die PHPUnit-Ausgabe durch eine JSON-Zeile. PHPUnit-eigene Warnungen, Deprecations, Notices und Errors übergeht pao dabei. Ein Beispiel ist ein Data Provider, der mehr Argumente liefert, als die Testmethode nimmt. Die pao-Zeile meldet dann `"result":"passed"`, PHPUnit endet aber mit Exit-Code 1. Agenten halten den roten Lauf für grün (#2286).

dev-tools lädt deshalb über `autoload.files` die Datei `src/autoload.php`. Einen Eintrag in der `phpunit.xml` braucht das Projekt nicht. In Agenten-Sitzungen gilt dieselbe Erkennung wie bei pao, `PAO_FORCE` und `PAO_DISABLE` werden beachtet. Die Datei hängt an das Ende des PHPUnit-Laufs eine zweite JSON-Zeile, direkt nach der pao-Zeile:

```json
{"tool":"phpunit","result":"failed","phpunit_warnings":1,"phpunit_warning_details":[{"test":"BeispielTest::test_x","message":"Data set #0 provided by BeispielTest::daten has more arguments (2) than the test method accepts (1)"}],"hinweis":"…"}
```

- Felder je Art nur, wenn sie vorkommt: `phpunit_warnings` + `phpunit_warning_details`, `phpunit_deprecations` + `phpunit_deprecations_details`, `phpunit_notices` + `phpunit_notices_details`, `phpunit_errors` + `phpunit_errors_details`. Die Zahl nennt die betroffenen Tests, die Details enthalten je Meldung `test` und `message`.
- Probleme des Runners selbst (z. B. eine veraltete CLI-Option) stehen in `phpunit_runner_deprecations`, `phpunit_runner_notices`, `phpunit_runner_warnings`, jeweils mit `…_details` (nur `message`, kein `test`); die Zahl nennt die Meldungen.
- Die Zeile erscheint bei jedem PHPUnit-eigenen Problem, auch wenn der Lauf mit Exit-Code 0 endet (z. B. eine Deprecation oder Notice mit Standardkonfiguration).
- `result` folgt dem Exit-Code von PHPUnit: `failed` bei Exit-Code ungleich 0, sonst `passed`. PHPUnit berechnet den Code über `ShellExitCodeCalculator`. Klappt diese Berechnung nicht, gilt `failed`.
- Keine Ausgabe bei grünen Läufen, außerhalb von Agenten-Sitzungen, außerhalb von PHPUnit (z. B. `php artisan about`), bei `--help`, `--version` und `worker`. Parallelläufe (`php artisan test --parallel`, paratest) geben die Zeile ebenfalls aus, einmal aus dem Hauptprozess mit den zusammengeführten Ergebnissen aller Worker. Der Exit-Code bleibt unverändert, Fehler der Datei brechen keinen Lauf ab und landen nur im PHP-Fehlerprotokoll.

**Entfernen**, sobald laravel/pao PHPUnit-eigene Probleme selbst meldet (der Upstream-Fix läuft separat): `src/` und den Block `autoload` aus `composer.json` löschen, `type` wieder auf `metapackage` setzen, pao-Untergrenze anheben, neuer Tag.

## Aktualisieren

- Werkzeug ergänzen oder Version anheben: hier in `composer.json` ändern, nach `main` pushen und einen neuen Tag setzen (neues Werkzeug: Minor, angehobene Version: Patch).
- In den Projekten: `composer update ithilbert/dev-tools --with-all-dependencies`.

## Lizenz

MIT
