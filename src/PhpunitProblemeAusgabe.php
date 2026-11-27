<?php

declare(strict_types=1);

namespace ITHilbert\DevTools;

use Laravel\AgentDetector\AgentDetector;
use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Event\TestRunner\ExecutionFinishedSubscriber;
use PHPUnit\TestRunner\TestResult\Facade as TestResultFacade;
use PHPUnit\TestRunner\TestResult\TestResult;
use PHPUnit\TextUI\Configuration\Registry;
use PHPUnit\TextUI\ShellExitCodeCalculator;
use Throwable;

/**
 * Gibt in Agenten-Sitzungen nach der pao-Zeile eine JSON-Zeile mit PHPUnit-eigenen Problemen aus.
 *
 * Erkennung der Agenten-Sitzung wie laravel/pao (src/Autoload.php). Ändert weder den Exit-Code
 * noch die Ausgabe von pao.
 */
final class PhpunitProblemeAusgabe
{
    /** Binaries, deren Lauf PHPUnit-Events im eigenen Prozess auslöst. */
    private const BINARIES = ['phpunit', 'pest'];

    private const AUSGESCHLOSSENE_ARGUMENTE = ['--version', '-V', '--help', '-h', 'worker', '--parallel'];

    /**
     * Ergebnis-Schlüssel => Name der Getter-Methode von TestResult.
     */
    private const ARTEN = [
        'warnings' => 'testTriggeredPhpunitWarningEvents',
        'deprecations' => 'testTriggeredPhpunitDeprecationEvents',
        'notices' => 'testTriggeredPhpunitNoticeEvents',
        'errors' => 'testTriggeredPhpunitErrorEvents',
    ];

    /**
     * Schlüssel der Detail-Listen laut Spec: AK2 `phpunit_warning_details`, AK4 `phpunit_<art>_details`.
     */
    private const DETAIL_SCHLUESSEL = [
        'warnings' => 'phpunit_warning_details',
        'deprecations' => 'phpunit_deprecations_details',
        'notices' => 'phpunit_notices_details',
        'errors' => 'phpunit_errors_details',
    ];

    /**
     * Probleme des Runners selbst (kein Test): Feldname => Name der Getter-Methode von TestResult.
     * Die Getter liefern eine flache Liste von Events ohne Testbezug.
     */
    private const RUNNER_ARTEN = [
        'phpunit_runner_deprecations' => ['testRunnerTriggeredDeprecationEvents', 'phpunit_runner_deprecations_details'],
        'phpunit_runner_notices' => ['testRunnerTriggeredNoticeEvents', 'phpunit_runner_notices_details'],
        'phpunit_runner_warnings' => ['testRunnerTriggeredWarningEvents', 'phpunit_runner_warnings_details'],
    ];

    public static function registrieren(mixed $argv): void
    {
        if (! is_array($argv) || $argv === [] || ! self::istAgentenSitzung()) {
            return;
        }

        if (! in_array(basename((string) ($argv[0] ?? '')), self::BINARIES, true)) {
            return;
        }

        if (array_intersect($argv, self::AUSGESCHLOSSENE_ARGUMENTE) !== []) {
            return;
        }

        if (! class_exists(EventFacade::class) || ! interface_exists(ExecutionFinishedSubscriber::class)) {
            return;
        }

        $pid = getmypid();

        EventFacade::instance()->registerSubscriber(new AusfuehrungBeendetSubscriber(
            static function () use ($pid): void {
                // Erst hier registriert, damit die Zeile nach der von pao steht.
                register_shutdown_function(static function () use ($pid): void {
                    try {
                        if (getmypid() === $pid) {
                            self::ausgeben();
                        }
                    } catch (Throwable $fehler) {
                        self::fehlerMelden($fehler);
                    }
                });
            },
        ));
    }

    private static function istAgentenSitzung(): bool
    {
        if (filter_var($_SERVER['PAO_DISABLE'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        if (filter_var($_SERVER['PAO_FORCE'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        return class_exists(AgentDetector::class) && AgentDetector::detect()->isAgent;
    }

    private static function ausgeben(): void
    {
        if (! class_exists(TestResultFacade::class)) {
            return;
        }

        $result = TestResultFacade::result();
        $zeile = self::zeile($result);

        if ($zeile === null) {
            return;
        }

        $fehlgeschlagen = self::exitCode($result) !== 0;
        $zeile['result'] = $fehlgeschlagen ? 'failed' : 'passed';
        $zeile['hinweis'] = $fehlgeschlagen
            ? 'PHPUnit hat eigene Probleme gemeldet (Exit-Code nicht 0); die pao-Zeile davor zeigt sie nicht.'
            : 'PHPUnit hat eigene Probleme gemeldet, der Exit-Code ist 0; die pao-Zeile davor zeigt sie nicht.';

        fwrite(STDOUT, json_encode($zeile, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR).PHP_EOL);
    }

    /**
     * `result` setzt ausgeben() nach dem Exit-Code; der Platzhalter hält die Schlüsselreihenfolge.
     *
     * @return array<string, mixed>|null null, wenn PHPUnit keine eigenen Probleme gemeldet hat
     */
    private static function zeile(TestResult $result): ?array
    {
        $zeile = ['tool' => 'phpunit', 'result' => null];

        foreach (self::ARTEN as $art => $methode) {
            /** @var array<string, list<object>> $eventsJeTest */
            $eventsJeTest = $result->{$methode}();

            if ($eventsJeTest === []) {
                continue;
            }

            $details = [];

            foreach ($eventsJeTest as $testName => $events) {
                foreach ($events as $event) {
                    $details[] = [
                        'test' => self::testName($event, (string) $testName),
                        'message' => method_exists($event, 'message') ? (string) $event->message() : '',
                    ];
                }
            }

            $zeile['phpunit_'.$art] = count($eventsJeTest);
            $zeile[self::DETAIL_SCHLUESSEL[$art]] = $details;
        }

        foreach (self::RUNNER_ARTEN as $feld => [$methode, $detailFeld]) {
            if (! method_exists($result, $methode)) {
                continue;
            }

            /** @var list<object> $events */
            $events = $result->{$methode}();

            if ($events === []) {
                continue;
            }

            $zeile[$feld] = count($events);
            $zeile[$detailFeld] = array_map(
                static fn (object $event): array => ['message' => method_exists($event, 'message') ? (string) $event->message() : ''],
                array_values($events),
            );
        }

        if (count($zeile) === 2) {
            return null;
        }

        return $zeile;
    }

    private static function testName(object $event, string $ersatz): string
    {
        try {
            if (method_exists($event, 'test')) {
                return (string) $event->test()->id();
            }
        } catch (Throwable $fehler) {
            self::fehlerMelden($fehler);
        }

        return $ersatz;
    }

    /**
     * Fehler dieser Datei brechen keinen Lauf ab, landen aber im PHP-Fehlerprotokoll (CLI: STDERR).
     */
    public static function fehlerMelden(Throwable $fehler): void
    {
        error_log('ithilbert/dev-tools (PHPUnit-Probleme für Agenten): '.$fehler::class.': '.$fehler->getMessage());
    }

    /**
     * Exit-Code, den PHPUnit selbst berechnet; ohne Berechnung zählt jedes Problem als Fehler.
     */
    private static function exitCode(TestResult $result): int
    {
        try {
            return (new ShellExitCodeCalculator)->calculate(Registry::get(), $result);
        } catch (Throwable) {
            // Berechnung nicht möglich (z. B. andere PHPUnit-Version): jedes Problem gilt als Fehler (AK4).
            return 1;
        }
    }
}
