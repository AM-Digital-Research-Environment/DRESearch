<?php

declare(strict_types=1);

namespace DRESearch\Test;

use PHPUnit\Framework\TestCase;

/**
 * bin/dre-search, run as a separate PHP process against a stand-in Omeka
 * root: a bootstrap.php and an Omeka\Mvc\Application whose service container
 * hands out recording doubles of the orchestrator, the incremental indexer,
 * the search proxy and the client provider. That covers the script's own
 * work (arguments, usage, exit codes, quiet mode, error reporting) without an
 * Omeka installation; what the services then do is tested on its own.
 */
final class CommandLineTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('Requires proc_open().');
        }
        $this->root = sys_get_temp_dir() . '/dre-search-cli-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/application/config', 0777, true);
        file_put_contents($this->root . '/application/config/application.config.php', "<?php\nreturn [];\n");
        file_put_contents($this->root . '/bootstrap.php', self::FAKE_OMEKA);
    }

    protected function tearDown(): void
    {
        foreach (['application/config/application.config.php', 'bootstrap.php'] as $file) {
            @unlink($this->root . '/' . $file);
        }
        @rmdir($this->root . '/application/config');
        @rmdir($this->root . '/application');
        @rmdir($this->root);
    }

    public function testWithoutOmekaItIsAUsageError(): void
    {
        [$code, $out, $err] = $this->cli(['status'], ['OMEKA_PATH' => $this->root . '/application']);
        self::assertSame(2, $code);
        self::assertSame('', $out);
        self::assertStringStartsWith("Cannot find Omeka's bootstrap.php under", $err);
    }

    public function testHelpNeedsNoServices(): void
    {
        foreach ([[], ['help'], ['--help'], ['-h']] as $args) {
            [$code, $out, $err] = $this->cli($args, ['DRE_CLI_ACTIVE' => '0']);
            self::assertSame(0, $code, implode(' ', $args));
            self::assertStringStartsWith('Usage: dre-search status | drain | reindex', $out);
            self::assertStringContainsString('--site=<slug>', $out);
            self::assertSame('', $err);
        }
    }

    public function testAnUnknownCommandIsAUsageError(): void
    {
        [$code, $out, $err] = $this->cli(['frobnicate']);
        self::assertSame(2, $code);
        self::assertSame('', $out);
        self::assertSame("Unknown command \"frobnicate\". Run: dre-search help\n", $err);
    }

    public function testAnInactiveModuleOrUnconfiguredTypesenseFails(): void
    {
        [$code, , $err] = $this->cli(['reindex', '--all'], ['DRE_CLI_ACTIVE' => '0']);
        self::assertSame(1, $code);
        self::assertSame("DRE Search is not active in this Omeka installation.\n", $err);

        [$code, $out, $err] = $this->cli(['reindex', '--all'], ['DRE_CLI_CONFIGURED' => '0']);
        self::assertSame(1, $code);
        self::assertStringStartsWith('Typesense is not configured', $err);
        self::assertStringNotContainsString('CALL', $out, 'Nothing was rebuilt.');
    }

    public function testReindexTargets(): void
    {
        [$code, $out] = $this->cli(['reindex', '--all']);
        self::assertSame(0, $code);
        self::assertSame("CALL runAll job=cli shrink=no stops=no\nReindexed 3 corpora.\n", $out);

        [$code, $out] = $this->cli(['reindex', '--site=icdl', '--allow-shrink']);
        self::assertSame(0, $code);
        self::assertSame("CALL runSite icdl job=cli shrink=yes stops=no\nReindexed 3 corpora for site \"icdl\".\n", $out);

        [$code, $out] = $this->cli(['reindex', 'research_items']);
        self::assertSame(0, $code);
        self::assertSame("CALL runOne research_items job=cli shrink=no stops=no\nresearch_items: 12 documents live (dre_items_g1).\n", $out);
    }

    public function testAReindexWithoutAUsableTargetIsAUsageError(): void
    {
        foreach ([['reindex'], ['reindex', '--site='], ['reindex', '--everything'], ['reindex', '--allow-shrink']] as $args) {
            [$code, $out, $err] = $this->cli($args);
            self::assertSame(2, $code, implode(' ', $args));
            self::assertSame('', $out, 'Nothing was rebuilt.');
            self::assertSame("Usage: dre-search reindex <profile>|--all|--site=<slug> [--allow-shrink]\n", $err);
        }
    }

    public function testQuietSilencesOnlyTheReport(): void
    {
        [$code, $out] = $this->cli(['--quiet', 'reindex', '--all']);
        self::assertSame(0, $code);
        self::assertSame("CALL runAll job=cli shrink=no stops=no\n", $out, '--quiet may come anywhere and is not the command.');

        [$code, , $err] = $this->cli(['reindex', '--all', '--quiet'], ['DRE_CLI_FAIL' => 'Typesense went away']);
        self::assertSame(1, $code);
        self::assertSame("DRE Search: Typesense went away\n", $err, 'Errors are still reported.');
    }

    public function testAFailedRebuildExitsWithOne(): void
    {
        [$code, , $err] = $this->cli(['reindex', '--site=icdl'], ['DRE_CLI_FAIL' => 'Reindex site "icdl" finished with 1 of 3 corpora failing']);
        self::assertSame(1, $code);
        self::assertSame("DRE Search: Reindex site \"icdl\" finished with 1 of 3 corpora failing\n", $err);
    }

    public function testDrainReportsAndFailsOnRetainedChanges(): void
    {
        [$code, $out, $err] = $this->cli(['drain'], ['DRE_CLI_DRAIN' => json_encode([
            'skipped' => ['icdl_people'], 'failures' => [], 'rejected' => ['research_items' => [7, 9]],
        ], JSON_THROW_ON_ERROR)]);
        self::assertSame(0, $code);
        self::assertSame(
            "CALL drain stops=no\n"
            . "research_items: 2 rejected document(s) removed: 7, 9\n"
            . "icdl_people: skipped (a rebuild holds it and drains it on promotion)\n"
            . "Queued changes applied.\n",
            $out,
        );
        self::assertSame('', $err);

        [$code, $out, $err] = $this->cli(['drain', '--quiet'], ['DRE_CLI_DRAIN' => json_encode([
            'skipped' => [], 'failures' => ['research_items: Typesense timed out'], 'rejected' => [],
        ], JSON_THROW_ON_ERROR)]);
        self::assertSame(1, $code);
        self::assertSame("CALL drain stops=no\n", $out);
        self::assertSame("research_items: Typesense timed out\n", $err);
    }

    public function testStatusExitsWithTheHealthVerdict(): void
    {
        $health = [
            'ok' => false, 'reachable' => true, 'worker' => ['alive' => false], 'oldest_pending_seconds' => 90,
            'profiles' => ['research_items' => ['public' => 'hiding', 'pending' => 3]],
        ];
        [$code, $out] = $this->cli(['status'], ['DRE_CLI_HEALTH' => json_encode($health, JSON_THROW_ON_ERROR)]);
        self::assertSame(1, $code);
        self::assertStringContainsString("Typesense: reachable\nWorker: idle; oldest pending change: 90 s\n", $out);
        self::assertMatchesRegularExpression('/^  research_items\s+hiding\s+3 pending$/m', $out);

        $health['ok'] = true;
        self::assertSame(0, $this->cli(['status', '--quiet'], ['DRE_CLI_HEALTH' => json_encode($health, JSON_THROW_ON_ERROR)])[0]);
    }

    /**
     * @param list<string> $args
     * @param array<string,string> $env
     * @return array{0:int,1:string,2:string} exit code, stdout, stderr
     */
    private function cli(array $args, array $env = []): array
    {
        $env += ['OMEKA_PATH' => $this->root, 'DRE_CLI_ACTIVE' => '1', 'DRE_CLI_CONFIGURED' => '1', 'DRE_CLI_FAIL' => '', 'DRE_CLI_DRAIN' => '', 'DRE_CLI_HEALTH' => ''];
        // -n: no php.ini, so no extensions to load. The script and the stand-in
        // need only core PHP, and some thirty runs start noticeably faster.
        $process = proc_open(
            [PHP_BINARY, '-n', dirname(__DIR__, 2) . '/bin/dre-search', ...$args],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->root,
            array_merge(getenv(), $env),
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        return [$code, str_replace("\r\n", "\n", $out), str_replace("\r\n", "\n", $err)];
    }

    /**
     * The stand-in Omeka root's bootstrap.php. Its services answer from the
     * DRE_CLI_* environment, and the orchestrator and indexer print one CALL
     * line naming what they were asked (and whether the cancel callback ever
     * asks to stop), straight to STDOUT so --quiet does not hide it.
     */
    private const FAKE_OMEKA = <<<'PHP'
<?php
namespace Omeka\Mvc {
    final class Application
    {
        public static function init(array $config): self
        {
            return new self();
        }

        public function getServiceManager(): \DreCliFakeServices
        {
            return new \DreCliFakeServices();
        }
    }
}

namespace {
    define('OMEKA_PATH', __DIR__);

    final class DreCliFakeServices
    {
        public function has(string $name): bool
        {
            return getenv('DRE_CLI_ACTIVE') !== '0';
        }

        public function get(string $name): object
        {
            return match ($name) {
                'DRESearch\Search\TypesenseClientProvider' => new class {
                    public function isConfigured(): bool
                    {
                        return getenv('DRE_CLI_CONFIGURED') !== '0';
                    }
                },
                'DRESearch\Indexer\ReindexOrchestrator' => new class {
                    public function runAll(string $job, \Closure $cancel, bool $shrink): array
                    {
                        return self::call('runAll', $job, $cancel, $shrink) + ['completed' => 3];
                    }

                    public function runSite(string $site, string $job, \Closure $cancel, bool $shrink): array
                    {
                        return self::call('runSite ' . $site, $job, $cancel, $shrink) + ['completed' => 3];
                    }

                    public function runOne(string $profile, string $job, \Closure $cancel, bool $shrink): array
                    {
                        return self::call('runOne ' . $profile, $job, $cancel, $shrink) + ['documents' => 12, 'collection' => 'dre_items_g1'];
                    }

                    private static function call(string $what, string $job, \Closure $cancel, bool $shrink): array
                    {
                        fwrite(STDOUT, sprintf("CALL %s job=%s shrink=%s stops=%s\n", $what, $job, $shrink ? 'yes' : 'no', $cancel() ? 'yes' : 'no'));
                        if ((string) getenv('DRE_CLI_FAIL') !== '') {
                            throw new \RuntimeException((string) getenv('DRE_CLI_FAIL'));
                        }
                        return [];
                    }
                },
                'DRESearch\Indexer\IncrementalIndexer' => new class {
                    public function drain(\Closure $cancel): array
                    {
                        fwrite(STDOUT, sprintf("CALL drain stops=%s\n", $cancel() ? 'yes' : 'no'));
                        $pass = json_decode((string) getenv('DRE_CLI_DRAIN'), true);
                        return is_array($pass) ? $pass : ['skipped' => [], 'failures' => [], 'rejected' => []];
                    }
                },
                'DRESearch\Search\SearchProxy' => new class {
                    public function health(): array
                    {
                        return json_decode((string) getenv('DRE_CLI_HEALTH'), true);
                    }
                },
            };
        }
    }
}
PHP;
}
