<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Bugfix #2429: Bei paratest (Parallellauf) erscheint die Zusatzzeile mit PHPUnit-eigenen Problemen
 * genau einmal im Hauptprozess, nicht je Worker.
 *
 * Aufbau: Fixture-Projekt im Temp-Ordner, vendor/bin/paratest des Pakets läuft als eigener Prozess.
 */
final class PaoParallelTest extends TestCase
{
    private const AGENTEN_VARIABLEN = ['CLAUDECODE', 'CLAUDE_CODE_ENTRYPOINT', 'AI_AGENT', 'PAO_DISABLE', 'PAO_FORCE'];

    private static string $paket;

    private static string $fixture;

    public static function setUpBeforeClass(): void
    {
        self::$paket = dirname(__DIR__, 2);
        self::$fixture = sys_get_temp_dir().'/pao-parallel-'.bin2hex(random_bytes(4));

        foreach (['warnung', 'gruen'] as $ordner) {
            mkdir(self::$fixture.'/tests/'.$ordner, 0777, true);
        }

        file_put_contents(self::$fixture.'/bootstrap.php', '<?php require '.var_export(self::$paket.'/vendor/autoload.php', true).';');
        file_put_contents(self::$fixture.'/phpunit.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<phpunit bootstrap="bootstrap.php" colors="false" cacheDirectory="cache"></phpunit>');

        // Data Provider liefert 2 Argumente, die Methode nimmt 1 -> PHPUnit-Warnung
        foreach (['Eins', 'Zwei', 'Drei'] as $name) {
            file_put_contents(self::$fixture.'/tests/warnung/'.$name.'Test.php', <<<PHP
<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class {$name}Test extends TestCase
{
    public static function daten(): array
    {
        return [['a', 'b']];
    }

    #[DataProvider('daten')]
    public function test_nimmt_ein_argument(string \$a): void
    {
        \$this->assertSame('a', \$a);
    }
}
PHP);
        }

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
    }

    public static function tearDownAfterClass(): void
    {
        if (str_contains(self::$fixture, 'pao-parallel-')) {
            self::ausfuehren(['rm', '-rf', self::$fixture], []);
        }
    }

    // AK1
    public function test_paratest_mit_warnung_gibt_zusatzzeile_mit_result_failed(): void
    {
        $lauf = $this->paratest(['tests/warnung/EinsTest.php'], ['CLAUDECODE' => '1']);
        $zeilen = $this->jsonZeilen($lauf['stdout']);

        // Aufbau greift: Exit 1, pao ist aktiv und meldet seine Zeile
        $this->assertSame(1, $lauf['exit'], $lauf['stdout'].$lauf['stderr']);
        $this->assertGreaterThanOrEqual(1, count($zeilen), $lauf['stdout']);

        $this->assertCount(2, $zeilen, 'Zusatzzeile fehlt bei paratest, Ausgabe: '.$lauf['stdout']);
        $this->assertSame($zeilen[1]['roh'], $this->letzteZeile($lauf['stdout']));
        $neu = $zeilen[1];
        $this->assertSame('phpunit', $neu['tool']);
        $this->assertSame('failed', $neu['result'] ?? null);
        $this->assertSame(1, $neu['phpunit_warnings'] ?? null);
        $this->assertCount(1, $neu['phpunit_warning_details'] ?? []);
        $this->assertStringContainsString('EinsTest', (string) ($neu['phpunit_warning_details'][0]['test'] ?? ''));
    }

    // AK2
    public function test_mehrere_worker_erzeugen_genau_eine_zusatzzeile_mit_allen_warnungen(): void
    {
        $lauf = $this->paratest(['--processes=2', 'tests'], ['CLAUDECODE' => '1']);
        $zeilen = $this->jsonZeilen($lauf['stdout']);

        $this->assertSame(1, $lauf['exit'], $lauf['stdout'].$lauf['stderr']);
        $this->assertGreaterThanOrEqual(1, count($zeilen), $lauf['stdout']);

        $this->assertCount(2, $zeilen, 'Genau eine Zusatzzeile erwartet, Ausgabe: '.$lauf['stdout']);
        $neu = $zeilen[1];
        $this->assertSame('failed', $neu['result'] ?? null);
        $this->assertSame(3, $neu['phpunit_warnings'] ?? null);
        $tests = implode(' ', array_map(static fn (array $d): string => (string) ($d['test'] ?? ''), $neu['phpunit_warning_details'] ?? []));
        foreach (['EinsTest', 'ZweiTest', 'DreiTest'] as $klasse) {
            $this->assertStringContainsString($klasse, $tests);
        }
    }

    // AK3
    public function test_paratest_ohne_probleme_gibt_nur_die_pao_zeile_aus(): void
    {
        $gruen = $this->paratest(['tests/gruen'], ['CLAUDECODE' => '1']);
        $zeilen = $this->jsonZeilen($gruen['stdout']);

        $this->assertSame(0, $gruen['exit'], $gruen['stdout'].$gruen['stderr']);
        $this->assertCount(1, $zeilen, 'Genau die pao-Zeile erwartet, Ausgabe: '.$gruen['stdout']);
        $this->assertSame('passed', $zeilen[0]['result'] ?? null);

        // Gegenprobe: mit Warnung kommt die zweite Zeile
        $this->assertCount(2, $this->jsonZeilen($this->paratest(['tests/warnung/EinsTest.php'], ['CLAUDECODE' => '1'])['stdout']));
    }

    // AK4
    public function test_ohne_agent_gibt_paratest_keine_zusatzzeile_aus(): void
    {
        $lauf = $this->paratest(['tests/warnung/EinsTest.php'], ['PAO_DISABLE' => '1']);

        // Aufbau greift: der Lauf ist wegen der Warnung rot
        $this->assertSame(1, $lauf['exit'], $lauf['stdout'].$lauf['stderr']);
        $this->assertSame([], $this->jsonZeilen($lauf['stdout']), 'Keine JSON-Zeile außerhalb von Agenten-Sitzungen: '.$lauf['stdout']);

        // Gegenprobe: dasselbe mit Agent-Variable erzeugt JSON-Zeilen
        $this->assertNotSame([], $this->jsonZeilen($this->paratest(['tests/warnung/EinsTest.php'], ['CLAUDECODE' => '1'])['stdout']));
    }

    // AK5 — Probeprojekt nicht machbar: probe-laravel13 hat weder brianium/paratest noch ithilbert/dev-tools
    // im vendor/ (eine Kopie bräuchte composer require aus dem Netz). Beleg stattdessen über Collisions TestCommand.
    #[Group('arch')]
    public function test_artisan_test_parallel_startet_das_paratest_binary(): void
    {
        $quelle = self::$paket.'/vendor/nunomaduro/collision/src/Adapters/Laravel/Commands/TestCommand.php';
        if (! is_file($quelle)) {
            $this->markTestSkipped('nunomaduro/collision nicht installiert');
        }
        $code = (string) file_get_contents($quelle);

        // artisan test --parallel startet genau dieses Binary als Kindprozess
        $binary = 'vendor/brianium/paratest/bin/paratest';
        $this->assertStringContainsString("['".$binary."']", $code);
        $this->assertFileExists(self::$paket.'/'.$binary);

        // Gegenprobe: der Echtlauf über genau diesen Pfad liefert die Zusatzzeile
        $lauf = self::ausfuehren([PHP_BINARY, self::$paket.'/'.$binary, '-c', self::$fixture.'/phpunit.xml', 'tests/warnung/EinsTest.php'], ['CLAUDECODE' => '1']);
        $this->assertCount(2, $this->jsonZeilen($lauf['stdout']), $lauf['stdout']);
    }

    // AK6
    public function test_readme_nennt_parallellaeufe_im_abschnitt_zu_phpunit_problemen(): void
    {
        $readme = (string) file_get_contents(self::$paket.'/README.md');
        $start = strpos($readme, '## Agenten-Ausgabe: PHPUnit-Probleme');

        // Gegenprobe: Abschnitt existiert
        $this->assertNotFalse($start);
        $ende = strpos($readme, "\n## ", $start + 5);
        $abschnitt = substr($readme, $start, $ende === false ? null : $ende - $start);

        $this->assertMatchesRegularExpression('/paratest/i', $abschnitt);
        // die alte Aussage „keine Ausgabe bei Parallelläufen“ darf nicht mehr stehen
        $this->assertDoesNotMatchRegularExpression('/bei Parallelläufen \(`--parallel`, paratest\)/', $abschnitt);
    }

    /**
     * @param  list<string>  $argumente
     * @param  array<string, string>  $env
     * @return array{stdout: string, stderr: string, exit: int}
     */
    private function paratest(array $argumente, array $env): array
    {
        return self::ausfuehren([
            PHP_BINARY, self::$paket.'/vendor/bin/paratest',
            '-c', self::$fixture.'/phpunit.xml', ...$argumente,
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

    /** @return list<array<string, mixed>> JSON-Zeilen der Ausgabe, mit Schlüssel `roh` (Originalzeile) */
    private function jsonZeilen(string $ausgabe): array
    {
        $zeilen = [];
        foreach (preg_split('/\R/', $ausgabe) ?: [] as $zeile) {
            $zeile = trim($zeile);
            if (str_starts_with($zeile, '{') && is_array($json = json_decode($zeile, true)) && isset($json['tool'])) {
                $zeilen[] = array_merge($json, ['roh' => $zeile]);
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
