<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use PHPUnit\TestRunner\TestResult\TestResult;

/**
 * Bugfix #2434: Probleme, die der PHPUnit-Runner selbst meldet (nicht ein Test), erscheinen
 * in Agenten-Sitzungen in der Zusatzzeile nach der pao-Zeile.
 *
 * Auslöser im Fixture: die veraltete CLI-Option --do-not-cache-result (PHPUnit 13 meldet dafür
 * eine Runner-Deprecation; --fail-on-phpunit-deprecation macht daraus Exit 1).
 * Runner-Notices und -Warnungen lassen sich per CLI nicht auslösen (Coverage ohne Treiber
 * beendet PHPUnit vor ExecutionFinished, es gibt keine Runner-Notice-Quelle): AK4 per Code-Test.
 */
final class PaoRunnerTest extends TestCase
{
    private const AGENTEN_VARIABLEN = ['CLAUDECODE', 'CLAUDE_CODE_ENTRYPOINT', 'AI_AGENT', 'PAO_DISABLE'];

    private static string $paket;

    private static string $fixture;

    public static function setUpBeforeClass(): void
    {
        self::$paket = dirname(__DIR__, 2);
        self::$fixture = sys_get_temp_dir().'/pao-runner-'.bin2hex(random_bytes(4));

        mkdir(self::$fixture.'/tests', 0777, true);
        file_put_contents(self::$fixture.'/phpunit.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<phpunit colors="false" cacheDirectory="cache"></phpunit>');
        file_put_contents(self::$fixture.'/tests/GruenTest.php', <<<'PHP'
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
        if (str_contains(self::$fixture, 'pao-runner-')) {
            self::ausfuehren(['rm', '-rf', self::$fixture], []);
        }
    }

    // AK: AK1
    public function test_runner_deprecation_mit_fail_on_option_erscheint_als_zusatzzeile_mit_result_failed(): void
    {
        $lauf = $this->phpunit(['--do-not-cache-result', '--fail-on-phpunit-deprecation']);
        $zeilen = $this->jsonZeilen($lauf['stdout']);

        // Aufbau greift: Exit 1, pao-Zeile meldet den grünen Test
        $this->assertSame(1, $lauf['exit'], $lauf['stdout'].$lauf['stderr']);
        $this->assertGreaterThanOrEqual(1, count($zeilen), $lauf['stdout']);
        $this->assertSame('passed', $zeilen[0]['result'] ?? null);

        $this->assertCount(2, $zeilen, 'Zusatzzeile mit Runner-Problem fehlt, Ausgabe: '.$lauf['stdout']);
        $this->assertSame($zeilen[1]['roh'], $this->letzteZeile($lauf['stdout']));
        $neu = $zeilen[1];
        $this->assertSame('phpunit', $neu['tool']);
        $this->assertSame('failed', $neu['result'] ?? null);
        $this->assertSame(1, $neu['phpunit_runner_deprecations'] ?? null);
        $this->assertCount(1, $neu['phpunit_runner_deprecations_details'] ?? []);
        $detail = $neu['phpunit_runner_deprecations_details'][0];
        $this->assertStringContainsString('do-not-cache-result', (string) ($detail['message'] ?? ''));
        $this->assertArrayNotHasKey('test', $detail);
    }

    // AK: AK2
    public function test_runner_deprecation_ohne_fail_on_option_erscheint_mit_result_passed(): void
    {
        $lauf = $this->phpunit(['--do-not-cache-result']);
        $zeilen = $this->jsonZeilen($lauf['stdout']);

        $this->assertSame(0, $lauf['exit'], $lauf['stdout'].$lauf['stderr']);
        $this->assertGreaterThanOrEqual(1, count($zeilen), $lauf['stdout']);
        $this->assertSame('passed', $zeilen[0]['result'] ?? null);

        $this->assertCount(2, $zeilen, 'Zusatzzeile mit Runner-Problem fehlt, Ausgabe: '.$lauf['stdout']);
        $neu = $zeilen[1];
        $this->assertSame('passed', $neu['result'] ?? null);
        $this->assertSame(1, $neu['phpunit_runner_deprecations'] ?? null);
        $this->assertCount(1, $neu['phpunit_runner_deprecations_details'] ?? []);
        $this->assertArrayNotHasKey('test', $neu['phpunit_runner_deprecations_details'][0]);
    }

    // AK: AK3
    public function test_lauf_ohne_runner_probleme_gibt_nur_die_pao_zeile_aus(): void
    {
        $gruen = $this->phpunit(['--fail-on-phpunit-deprecation']);
        $zeilen = $this->jsonZeilen($gruen['stdout']);

        $this->assertSame(0, $gruen['exit'], $gruen['stdout'].$gruen['stderr']);
        $this->assertCount(1, $zeilen, 'Genau die pao-Zeile erwartet, Ausgabe: '.$gruen['stdout']);
        $this->assertArrayNotHasKey('phpunit_runner_deprecations', $zeilen[0]);

        // Gegenprobe: derselbe Aufbau mit der veralteten Option liefert eine zweite Zeile
        $this->assertCount(2, $this->jsonZeilen($this->phpunit(['--do-not-cache-result'])['stdout']));
    }

    // AK: AK4 — Runner-Notices/-Warnungen per CLI nicht auslösbar, daher Code-Test
    #[Group('arch')]
    public function test_alle_drei_runner_getter_und_felder_sind_in_der_ausgabe_vorgesehen(): void
    {
        $quelle = (string) file_get_contents(self::$paket.'/src/PhpunitProblemeAusgabe.php');

        // Gegenprobe: bestehende Getter stehen im Quelltext, Lesen greift
        $this->assertStringContainsString('testTriggeredPhpunitWarningEvents', $quelle);

        foreach (['Deprecation' => 'deprecations', 'Notice' => 'notices', 'Warning' => 'warnings'] as $art => $feld) {
            $getter = 'testRunnerTriggered'.$art.'Events';
            $this->assertTrue(method_exists(TestResult::class, $getter), $getter.' fehlt in PHPUnit');
            $this->assertStringContainsString($getter, $quelle, $getter.' wird nicht ausgewertet');
            $this->assertStringContainsString('phpunit_runner_'.$feld, $quelle);
            $this->assertStringContainsString('phpunit_runner_'.$feld.'_details', $quelle);
        }
    }

    // AK: AK5
    public function test_readme_nennt_die_runner_felder(): void
    {
        $readme = (string) file_get_contents(self::$paket.'/README.md');

        // Gegenprobe: der Abschnitt zu den PHPUnit-Problemen existiert
        $this->assertStringContainsString('phpunit_warnings', $readme);
        $this->assertStringContainsString('phpunit_runner_', $readme);
    }

    /**
     * @param  list<string>  $optionen
     * @return array{stdout: string, stderr: string, exit: int}
     */
    private function phpunit(array $optionen): array
    {
        return self::ausfuehren([
            PHP_BINARY, self::$paket.'/vendor/bin/phpunit',
            '-c', self::$fixture.'/phpunit.xml', ...$optionen, self::$fixture.'/tests',
        ], ['CLAUDECODE' => '1']);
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
