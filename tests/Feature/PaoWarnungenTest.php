<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Bugfix #2286: PHPUnit-Probleme erscheinen in Agenten-Sitzungen als zweite JSON-Zeile nach der pao-Zeile.
 *
 * Aufbau: Fixture-Projekt im Temp-Ordner, PHPUnit läuft als eigener Prozess mit
 * dem Autoloader des Pakets (dort hängt die Autoload-Datei von dev-tools).
 */
final class PaoWarnungenTest extends TestCase
{
    private const AGENTEN_VARIABLEN = ['CLAUDECODE', 'CLAUDE_CODE_ENTRYPOINT', 'AI_AGENT', 'PAO_DISABLE'];

    private static string $paket;

    private static string $fixture;

    public static function setUpBeforeClass(): void
    {
        self::$paket = dirname(__DIR__, 2);
        self::$fixture = sys_get_temp_dir().'/pao-warnungen-'.bin2hex(random_bytes(4));

        // neue autoload.files der composer.json müssen in vendor/autoload.php stehen
        self::ausfuehren(['composer', 'dump-autoload', '--no-scripts', '--no-interaction', '-d', self::$paket], []);

        mkdir(self::$fixture.'/tests/warnung', 0777, true);
        mkdir(self::$fixture.'/tests/gruen', 0777, true);
        mkdir(self::$fixture.'/tests/framework', 0777, true);

        file_put_contents(self::$fixture.'/bootstrap.php', '<?php require '.var_export(self::$paket.'/vendor/autoload.php', true).';');
        file_put_contents(self::$fixture.'/phpunit.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<phpunit bootstrap="bootstrap.php" colors="false" cacheDirectory="cache"></phpunit>');

        // Data Provider liefert 2 Argumente, die Methode nimmt 1 -> PHPUnit-Warnung
        file_put_contents(self::$fixture.'/tests/warnung/ZuVieleArgumenteTest.php', <<<'PHP'
<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ZuVieleArgumenteTest extends TestCase
{
    public static function daten(): array
    {
        return [['a', 'b']];
    }

    #[DataProvider('daten')]
    public function test_nimmt_ein_argument(string $a): void
    {
        $this->assertSame('a', $a);
    }
}
PHP);

        file_put_contents(self::$fixture.'/tests/gruen/GruenTest.php', <<<'PHP'
<?php
use PHPUnit\Framework\TestCase;

final class GruenTest extends TestCase
{
    public function test_gruen(): void
    {
        $this->assertTrue(true);
    }
}
PHP);

        // PHPUnit-eigene Deprecation, Notice und Error (nicht aus dem Testcode): über den Event-Emitter ausgelöst
        file_put_contents(self::$fixture.'/tests/framework/FrameworkProblemeTest.php', <<<'PHP'
<?php
use PHPUnit\Event\Facade;
use PHPUnit\Framework\TestCase;

final class FrameworkProblemeTest extends TestCase
{
    public function test_deprecation(): void
    {
        $this->melden('testTriggeredPhpunitDeprecation', 'Framework-Deprecation-Text');
        $this->assertTrue(true);
    }

    public function test_notice(): void
    {
        $this->melden('testTriggeredPhpunitNotice', 'Framework-Notice-Text');
        $this->assertTrue(true);
    }

    public function test_error(): void
    {
        $this->melden('testTriggeredPhpunitError', 'Framework-Error-Text');
        $this->assertTrue(true);
    }

    private function melden(string $methode, string $text): void
    {
        $test = (new ReflectionMethod(TestCase::class, 'valueObjectForEvents'))->invoke($this);
        Facade::emitter()->{$methode}($test, $text);
    }
}
PHP);
    }

    /** Fixture mit genau einem PHPUnit-eigenen Problem (Exit-Code 0). */
    private static function einzelProblem(string $ordner, string $methode, string $text): void
    {
        mkdir(self::$fixture.'/tests/'.$ordner, 0777, true);
        file_put_contents(self::$fixture.'/tests/'.$ordner.'/EinzelProblemTest.php', <<<PHP
<?php
use PHPUnit\Event\Facade;
use PHPUnit\Framework\TestCase;

final class EinzelProblemTest extends TestCase
{
    public function test_einzel(): void
    {
        \$test = (new ReflectionMethod(TestCase::class, 'valueObjectForEvents'))->invoke(\$this);
        Facade::emitter()->{$methode}(\$test, '{$text}');
        \$this->assertTrue(true);
    }
}
PHP);
    }

    public static function tearDownAfterClass(): void
    {
        if (str_contains(self::$fixture, 'pao-warnungen-')) {
            self::ausfuehren(['rm', '-rf', self::$fixture], []);
        }
    }

    // AK: AK1, AK2, AK3
    public function test_warnung_aus_data_provider_erscheint_als_zweite_json_zeile_nach_der_pao_zeile(): void
    {
        $lauf = $this->phpunit('warnung', ['CLAUDECODE' => '1']);
        $zeilen = $this->jsonZeilen($lauf['stdout']);

        // Aufbau greift: pao-Zeile ist da, PHPUnit endet mit Exit-Code 1
        $this->assertSame(1, $lauf['exit'], $lauf['stdout'].$lauf['stderr']);
        $this->assertGreaterThanOrEqual(2, count($zeilen), 'Erwartet pao-Zeile und eine zweite JSON-Zeile, Ausgabe: '.$lauf['stdout']);

        // AK3: neue Zeile ist die letzte Zeile der Ausgabe, pao-Zeile steht davor
        $this->assertSame($zeilen[count($zeilen) - 1]['roh'], $this->letzteZeile($lauf['stdout']));
        $pao = $zeilen[count($zeilen) - 2]['json'];
        $neu = $zeilen[count($zeilen) - 1]['json'];
        $this->assertSame('phpunit', $pao['tool'] ?? null);
        $this->assertSame('passed', $pao['result'] ?? null, 'pao meldet den Fehler bei PHPUnit-Warnungen nicht (Ausgangsfehler)');

        // AK1
        $this->assertSame('phpunit', $neu['tool'] ?? null);
        $this->assertSame('failed', $neu['result'] ?? null);

        // AK2
        $this->assertSame(1, $neu['phpunit_warnings'] ?? null);
        $this->assertCount(1, $neu['phpunit_warning_details'] ?? []);
        $detail = $neu['phpunit_warning_details'][0];
        $this->assertStringStartsWith('ZuVieleArgumenteTest::test_nimmt_ein_argument', (string) ($detail['test'] ?? ''));
        $this->assertNotSame('', trim((string) ($detail['message'] ?? '')));
    }

    // AK: AK4
    public function test_phpunit_deprecation_notice_und_error_erscheinen_mit_anzahl_und_details(): void
    {
        $lauf = $this->phpunit('framework', ['CLAUDECODE' => '1']);
        $zeilen = $this->jsonZeilen($lauf['stdout']);

        // Aufbau greift: pao-Zeile vorhanden, PHPUnit-Fehler wurde ausgelöst (Text in Klartext nicht nötig)
        $this->assertGreaterThanOrEqual(2, count($zeilen), 'Erwartet pao-Zeile und eine zweite JSON-Zeile, Ausgabe: '.$lauf['stdout']);
        $neu = $zeilen[count($zeilen) - 1]['json'];

        $this->assertSame('failed', $neu['result'] ?? null);
        foreach (['deprecations' => 'Framework-Deprecation-Text', 'notices' => 'Framework-Notice-Text', 'errors' => 'Framework-Error-Text'] as $art => $text) {
            $this->assertSame(1, $neu['phpunit_'.$art] ?? null, $art);
            $this->assertCount(1, $neu['phpunit_'.$art.'_details'] ?? [], $art);
            $this->assertStringContainsString($text, (string) $neu['phpunit_'.$art.'_details'][0]['message']);
            $this->assertStringContainsString('FrameworkProblemeTest::', (string) $neu['phpunit_'.$art.'_details'][0]['test']);
        }
    }

    /** @return array<string, array{string, string, string}> */
    public static function einzelProbleme(): array
    {
        return [
            'deprecation' => ['einzel_deprecation', 'testTriggeredPhpunitDeprecation', 'deprecations'],
            'notice' => ['einzel_notice', 'testTriggeredPhpunitNotice', 'notices'],
        ];
    }

    // AK: AK4
    #[DataProvider('einzelProbleme')]
    public function test_einzelnes_phpunit_problem_ohne_fehlerstatus_erscheint_mit_result_passed(string $ordner, string $methode, string $art): void
    {
        self::einzelProblem($ordner, $methode, 'Einzel-Text');

        $lauf = $this->phpunit($ordner, ['CLAUDECODE' => '1']);
        $zeilen = $this->jsonZeilen($lauf['stdout']);

        // Aufbau greift: Exit 0 und pao-Zeile mit passed
        $this->assertSame(0, $lauf['exit'], $lauf['stdout'].$lauf['stderr']);
        $this->assertGreaterThanOrEqual(1, count($zeilen), $lauf['stdout']);
        $this->assertSame('passed', $zeilen[0]['json']['result'] ?? null);

        // Zusatzzeile trotz Exit 0
        $this->assertCount(2, $zeilen, 'Zusatzzeile fehlt bei Exit-Code 0, Ausgabe: '.$lauf['stdout']);
        $neu = $zeilen[1]['json'];
        $this->assertSame('passed', $neu['result'] ?? null);
        $this->assertSame(1, $neu['phpunit_'.$art] ?? null);
        $this->assertCount(1, $neu['phpunit_'.$art.'_details'] ?? []);
        $this->assertStringContainsString('Einzel-Text', (string) $neu['phpunit_'.$art.'_details'][0]['message']);
        $this->assertStringContainsString('EinzelProblemTest::', (string) $neu['phpunit_'.$art.'_details'][0]['test']);

        // Gegenprobe: PHPUnit-Warnung (Exit 1) -> result failed
        $warn = $this->phpunit('warnung', ['CLAUDECODE' => '1']);
        $this->assertSame(1, $warn['exit']);
        $letzte = $this->jsonZeilen($warn['stdout']);
        $this->assertSame('failed', end($letzte)['json']['result'] ?? null);
    }

    // AK: AK5
    public function test_gruener_lauf_gibt_nur_die_pao_zeile_aus(): void
    {
        $gruen = $this->phpunit('gruen', ['CLAUDECODE' => '1']);
        $zeilen = $this->jsonZeilen($gruen['stdout']);

        $this->assertSame(0, $gruen['exit'], $gruen['stdout'].$gruen['stderr']);
        $this->assertCount(1, $zeilen, 'Genau die pao-Zeile erwartet, Ausgabe: '.$gruen['stdout']);
        $this->assertSame('passed', $zeilen[0]['json']['result'] ?? null);
        $this->assertArrayNotHasKey('phpunit_warnings', $zeilen[0]['json']);

        // Gegenprobe: im selben Aufbau gibt die Datei bei einem Problem eine weitere Zeile aus
        $this->assertGreaterThanOrEqual(2, count($this->jsonZeilen($this->phpunit('warnung', ['CLAUDECODE' => '1'])['stdout'])));
    }

    // AK: AK6
    public function test_ohne_agenten_sitzung_gibt_die_datei_nichts_aus(): void
    {
        $normal = $this->phpunit('warnung', []);

        $this->assertSame(1, $normal['exit']);
        $this->assertStringContainsString('PHPUnit', $normal['stdout'], 'normale PHPUnit-Ausgabe erwartet');
        $this->assertSame([], $this->jsonZeilen($normal['stdout']), 'ohne Agenten-Sitzung keine JSON-Zeile');
        $this->assertStringNotContainsString('phpunit_warning', $normal['stdout'].$normal['stderr']);

        // Gegenprobe: dasselbe Fixture in der Agenten-Sitzung liefert die Zeile mit den Warnungen
        $agent = $this->phpunit('warnung', ['CLAUDECODE' => '1']);
        $this->assertStringContainsString('phpunit_warnings', $agent['stdout']);
    }

    // AK: AK7
    public function test_laden_des_autoloaders_ausserhalb_von_phpunit_gibt_nichts_aus(): void
    {
        $lauf = self::ausfuehren(
            [PHP_BINARY, '-r', 'require '.var_export(self::$paket.'/vendor/autoload.php', true).';'],
            ['CLAUDECODE' => '1'],
        );

        $this->assertSame(0, $lauf['exit'], $lauf['stdout'].$lauf['stderr']);
        $this->assertSame('', $lauf['stdout']);
        $this->assertSame('', $lauf['stderr']);

        // Gegenprobe: derselbe Autoloader ist innerhalb eines PHPUnit-Laufs aktiv
        $this->assertStringContainsString('phpunit_warnings', $this->phpunit('warnung', ['CLAUDECODE' => '1'])['stdout']);
    }

    /**
     * @param  array<string, string>  $env  zusätzliche Variablen; Agenten-Variablen sind sonst entfernt
     * @return array{stdout: string, stderr: string, exit: int}
     */
    private function phpunit(string $ordner, array $env): array
    {
        return self::ausfuehren([
            PHP_BINARY, self::$paket.'/vendor/bin/phpunit',
            '-c', self::$fixture.'/phpunit.xml', '--do-not-record-test-run-history', self::$fixture.'/tests/'.$ordner,
        ], $env);
    }

    /**
     * @param  list<string>  $befehl
     * @param  array<string, string>  $env
     * @return array{stdout: string, stderr: string, exit: int}
     */
    private static function ausfuehren(array $befehl, array $env): array
    {
        $umgebung = array_filter(
            array_merge(getenv(), $_ENV),
            static fn ($wert, $name): bool => is_string($wert) && ! in_array($name, self::AGENTEN_VARIABLEN, true),
            ARRAY_FILTER_USE_BOTH,
        );
        $umgebung = array_merge($umgebung, $env, ['NO_COLOR' => '1']);

        $prozess = proc_open($befehl, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, is_dir(self::$fixture) ? self::$fixture : null, $umgebung);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($prozess);

        return ['stdout' => (string) $stdout, 'stderr' => (string) $stderr, 'exit' => $exit];
    }

    /** @return list<array{roh: string, json: array<string, mixed>}> */
    private function jsonZeilen(string $ausgabe): array
    {
        $zeilen = [];
        foreach (preg_split('/\R/', $ausgabe) ?: [] as $zeile) {
            $zeile = trim($zeile);
            if (str_starts_with($zeile, '{') && is_array($json = json_decode($zeile, true)) && isset($json['tool'])) {
                $zeilen[] = ['roh' => $zeile, 'json' => $json];
            }
        }

        return $zeilen;
    }

    private function letzteZeile(string $ausgabe): string
    {
        $zeilen = array_values(array_filter(array_map('trim', preg_split('/\R/', $ausgabe) ?: []), static fn ($z) => $z !== ''));

        return (string) end($zeilen);
    }
}
