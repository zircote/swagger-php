<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests;

use OpenApi\Builder\Mode;
use OpenApi\Tests\Concerns\UsesExamples;
use PHPUnit\Framework\Attributes\DataProvider;

final class CommandlineTest extends OpenApiTestCase
{
    use UsesExamples;

    public function testStdout(): void
    {
        $basePath = self::examplePath('petstore');
        $path = "{$basePath}/annotations";
        exec($this->getCommandToExecute(__DIR__ . '/../bin/openapi --bootstrap ' . __DIR__ . '/cl_bootstrap.php --format yaml ' . escapeshellarg($path), '2>'), $output, $retval);
        $this->assertSame(0, $retval, implode(PHP_EOL, $output));
        $yaml = implode(PHP_EOL, $output);
        $this->assertSpecEquals($yaml, file_get_contents(self::getSpecFilename('petstore', 'annotations', '3.1.0', Mode::HYBRID)));
    }

    public function testOutputToFile(): void
    {
        $basePath = self::examplePath('petstore');
        $path = "{$basePath}/annotations";
        $filename = sys_get_temp_dir() . '/swagger-php-clitest.yaml';
        exec($this->getCommandToExecute(__DIR__ . '/../bin/openapi --bootstrap ' . __DIR__ . '/cl_bootstrap.php --format yaml -o ' . escapeshellarg($filename) . ' ' . escapeshellarg($path), '2>'), $output, $retval);
        $this->assertSame(0, $retval, implode(PHP_EOL, $output));
        $this->assertCount(0, $output, 'No output to stdout');
        $yaml = file_get_contents($filename);
        unlink($filename);
        $this->assertSpecEquals($yaml, file_get_contents(self::getSpecFilename('petstore', 'annotations', '3.1.0', Mode::HYBRID)));
    }

    /**
     * Without `-o` the document goes to stdout, so diagnostics must not: a message there ends
     * up as the first line of `openapi src > openapi.yaml`. A duplicate `operationId` is an
     * error, so the command still writes the document and exits with 1.
     */
    public function testDiagnosticsGoToStderr(): void
    {
        $fixture = __DIR__ . '/Fixtures/DuplicateOperationId.php';
        $cmd = $this->getCommandToExecute(__DIR__ . '/../bin/openapi --bootstrap ' . escapeshellarg($fixture) . ' --format yaml ' . escapeshellarg($fixture));

        $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(1, proc_close($process), $stderr);

        $this->assertStringStartsWith('openapi: ', $stdout);
        $this->assertStringNotContainsString('operationId must be unique', $stdout);
        $this->assertStringContainsString('operationId must be unique', $stderr);
    }

    public function testAddProcessor(): void
    {
        $basePath = self::examplePath('petstore');
        $path = "{$basePath}/annotations";
        $cmd = __DIR__ . '/../bin/openapi --bootstrap ' . __DIR__ . '/cl_bootstrap.php --add-processor OperationId --format yaml ' . escapeshellarg($path);
        exec($this->getCommandToExecute($cmd, '2>'), $output, $retval);
        $this->assertSame(0, $retval, $cmd . PHP_EOL . implode(PHP_EOL, $output));
    }

    public function testRemoveProcessor(): void
    {
        $basePath = self::examplePath('petstore');
        $path = "{$basePath}/annotations";
        $cmd = __DIR__ . '/../bin/openapi --bootstrap ' . __DIR__ . '/cl_bootstrap.php --remove-processor OperationId --format yaml ' . escapeshellarg($path);
        exec($this->getCommandToExecute($cmd, '2>'), $output, $retval);
        $this->assertSame(0, $retval, $cmd . PHP_EOL . implode(PHP_EOL, $output));
    }

    public function testMissingArg(): void
    {
        $basePath = self::examplePath('petstore');
        $path = "{$basePath}/annotations";
        exec($this->getCommandToExecute(__DIR__ . '/../bin/openapi ' . escapeshellarg($path) . ' -e 2>&1'), $output, $retval);
        $this->assertSame(1, $retval);
        $output = implode(PHP_EOL, $output);
        $this->assertStringContainsString('The "--exclude" option requires a value.', $output);
    }

    /**
     * @return iterable<mixed>
     */
    public static function invalidEnumOptionCases(): iterable
    {
        yield 'format' => ['-f xml', 'The value "xml" is not valid for the "format" option. Supported values are "json", "yaml", "auto".'];
        yield 'mode' => ['-m bogus', 'The value "bogus" is not valid for the "mode" option. Supported values are "classic", "hybrid", "spec".'];
    }

    #[DataProvider('invalidEnumOptionCases')]
    public function testInvalidEnumOption(string $args, string $expected): void
    {
        $basePath = self::examplePath('petstore');
        $path = "{$basePath}/annotations";
        exec($this->getCommandToExecute(__DIR__ . '/../bin/openapi ' . $args . ' ' . escapeshellarg($path) . ' 2>&1'), $output, $retval);

        $this->assertSame(1, $retval);
        $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', implode(' ', $output)));
    }

    /**
     * @return iterable<mixed>
     */
    public static function versionCases(): iterable
    {
        yield 'default' => ['', '3.1.0'];
        yield 'override' => ['--version=3.0.3', '3.0.3'];
    }

    #[DataProvider('versionCases')]
    public function testVersionDefault(string $args, string $expectedVersion): void
    {
        $fixture = $this->fixture('Explicit310.php');
        $cmd = __DIR__ . '/../bin/openapi --bootstrap ' . $fixture . " {$args} " . escapeshellarg((string) $fixture);
        exec($this->getCommandToExecute($cmd, '2>'), $output, $retval);
        $this->assertSame(0, $retval, $cmd . PHP_EOL . implode(PHP_EOL, $output));
        $this->assertStringContainsString("openapi: {$expectedVersion}", implode(PHP_EOL, $output));
    }

    /**
     * `--defaults` must report the config keys `--config` actually accepts, which differ
     * per mode: classic configures the Generator, spec the augmenters, and hybrid the
     * augmenters plus the Generator's own `generator.*` keys — it runs no classic processors.
     *
     * @return iterable<mixed>
     */
    public static function defaultsCases(): iterable
    {
        yield 'hybrid (implicit)' => ['', 'generator', 'cleanUnusedComponents'];
        yield 'classic' => ['-m classic', 'generator', 'operationIds'];
        yield 'hybrid' => ['-m hybrid', 'generator', 'cleanUnusedComponents'];
        yield 'hybrid augmenters' => ['-m hybrid', 'operationIds', 'cleanUnusedComponents'];
        yield 'spec' => ['-m spec', 'operationIds', 'generator'];
    }

    #[DataProvider('defaultsCases')]
    public function testDefaultsAreModeAware(string $args, string $expected, string $unexpected): void
    {
        $basePath = self::examplePath('petstore');
        $cmd = __DIR__ . '/../bin/openapi -D ' . $args . ' ' . escapeshellarg("{$basePath}/annotations");
        exec($this->getCommandToExecute($cmd, '2>'), $output, $retval);

        $this->assertSame(0, $retval, $cmd . PHP_EOL . implode(PHP_EOL, $output));
        $output = implode(PHP_EOL, $output);
        $this->assertStringContainsString($expected, $output);
        $this->assertStringNotContainsString($unexpected, $output);
    }

    /**
     * @return iterable<mixed>
     */
    public static function cleanupConfigCases(): iterable
    {
        yield 'hybrid, default' => ['-m hybrid', false];
        yield 'hybrid, disabled' => ['-m hybrid -c cleanup.enabled=false', true];
    }

    /**
     * The notice `Cleanup` logs names `cleanup.enabled` as the switch, so `-c` has to reach
     * it in every mode that prunes — hybrid included, which routes `-c` to the augmenters.
     */
    #[DataProvider('cleanupConfigCases')]
    public function testCleanupIsConfigurable(string $args, bool $kept): void
    {
        $fixture = __DIR__ . '/Fixtures/UnreferencedSchema.php';
        $cmd = __DIR__ . '/../bin/openapi --bootstrap ' . escapeshellarg($fixture) . " {$args} --format yaml " . escapeshellarg($fixture);
        exec($this->getCommandToExecute($cmd, '2>'), $output, $retval);
        $this->assertSame(0, $retval, $cmd . PHP_EOL . implode(PHP_EOL, $output));

        $output = implode(PHP_EOL, $output);
        if ($kept) {
            $this->assertStringContainsString('UnreferencedSchemaModel', $output);
        } else {
            $this->assertStringNotContainsString('UnreferencedSchemaModel', $output);
        }
    }

    /**
     * @return iterable<mixed>
     */
    public static function componentNamerCases(): iterable
    {
        yield 'built-in' => ['--component-namer ShortName', 'UnreferencedSchemaModel:'];
        yield 'built-in, qualified' => ['--component-namer QualifiedName', 'OpenApi.Tests.Fixtures.UnreferencedSchemaModel:'];
        yield 'fqcn' => ['--component-namer ' . escapeshellarg(Fixtures\PrefixedComponentNamer::class), 'ApiUnreferencedSchemaModel:'];
    }

    #[DataProvider('componentNamerCases')]
    public function testComponentNamer(string $args, string $expected): void
    {
        $fixture = __DIR__ . '/Fixtures/UnreferencedSchema.php';
        $cmd = __DIR__ . '/../bin/openapi --bootstrap ' . escapeshellarg($fixture) . " -c cleanup.enabled=false {$args} --format yaml " . escapeshellarg($fixture);
        exec($this->getCommandToExecute($cmd, '2>'), $output, $retval);
        $this->assertSame(0, $retval, $cmd . PHP_EOL . implode(PHP_EOL, $output));

        $this->assertStringContainsString($expected, implode(PHP_EOL, $output));
    }

    public function testInvalidComponentNamer(): void
    {
        $fixture = __DIR__ . '/Fixtures/UnreferencedSchema.php';
        exec($this->getCommandToExecute(__DIR__ . '/../bin/openapi --component-namer Bogus ' . escapeshellarg($fixture) . ' 2>&1'), $output, $retval);

        $this->assertSame(1, $retval);
        $this->assertStringContainsString('The value "Bogus" is not valid for the "component-namer" option.', (string) preg_replace('/\s+/', ' ', implode(' ', $output)));
    }

    public function testPlugin(): void
    {
        $fixture = __DIR__ . '/Fixtures/UnreferencedSchema.php';
        $cmd = __DIR__ . '/../bin/openapi --bootstrap ' . escapeshellarg(__DIR__ . '/Fixtures/ServerPlugin.php') . ' --plugin ' . escapeshellarg(Fixtures\ServerPlugin::class) . ' --format yaml ' . escapeshellarg($fixture);
        exec($this->getCommandToExecute($cmd, '2>'), $output, $retval);
        $this->assertSame(0, $retval, $cmd . PHP_EOL . implode(PHP_EOL, $output));

        $this->assertStringContainsString("url: 'https://plugin.example'", implode(PHP_EOL, $output));
    }

    public function testAPluginCanAddTheSources(): void
    {
        $bootstrap = '';
        foreach (['UnreferencedSchema.php', 'SourcePlugin.php'] as $filename) {
            $bootstrap .= ' --bootstrap ' . escapeshellarg(__DIR__ . '/Fixtures/' . $filename);
        }
        $cmd = __DIR__ . '/../bin/openapi' . $bootstrap . ' --plugin ' . escapeshellarg(Fixtures\SourcePlugin::class) . ' --format yaml';
        exec($this->getCommandToExecute($cmd, '2>'), $output, $retval);
        $this->assertSame(0, $retval, $cmd . PHP_EOL . implode(PHP_EOL, $output));

        $this->assertStringContainsString('/items:', implode(PHP_EOL, $output));
    }

    public function testPathsAreRequiredWithoutAPlugin(): void
    {
        // symfony/console 5.4 cuts a long error at the terminal width, in the middle of a word
        $columns = getenv('COLUMNS');
        putenv('COLUMNS=500');
        try {
            exec($this->getCommandToExecute(__DIR__ . '/../bin/openapi --format yaml 2>&1'), $output, $retval);
        } finally {
            putenv(false === $columns ? 'COLUMNS' : "COLUMNS={$columns}");
        }

        $this->assertSame(1, $retval);
        $this->assertStringContainsString('Give a path to scan, or a plugin that adds sources', (string) preg_replace('/\s+/', ' ', implode(' ', $output)));
    }

    public function testDiscoverPlugins(): void
    {
        $fixture = __DIR__ . '/Fixtures/UnreferencedSchema.php';
        exec($this->getCommandToExecute(__DIR__ . '/../bin/openapi --discover-plugins --format yaml ' . escapeshellarg($fixture) . ' 2>&1'), $output, $retval);

        // found and read; whether a package there declares a plugin is up to this repository's dependencies
        $this->assertSame(0, $retval, implode(PHP_EOL, $output));
        $this->assertStringNotContainsString('to discover plugins', implode(PHP_EOL, $output));
    }

    public function testDiscoverPluginsWarnsAboutAProjectInstallationItDoesNotRead(): void
    {
        $project = sys_get_temp_dir() . '/swagger-php-discovery-' . getmypid();
        mkdir($project . '/vendor/composer', 0777, true);
        file_put_contents($project . '/vendor/composer/installed.json', '{"packages": []}');

        try {
            $fixture = __DIR__ . '/Fixtures/UnreferencedSchema.php';
            $cmd = 'cd ' . escapeshellarg($project) . ' && ' . $this->getCommandToExecute(realpath(__DIR__ . '/../bin/openapi') . ' --discover-plugins --format yaml ' . escapeshellarg($fixture) . ' 2>&1');
            exec($cmd, $output, $retval);
        } finally {
            unlink($project . '/vendor/composer/installed.json');
            rmdir($project . '/vendor/composer');
            rmdir($project . '/vendor');
            rmdir($project);
        }

        $this->assertSame(0, $retval, implode(PHP_EOL, $output));
        $this->assertStringContainsString("run the project's vendor/bin/openapi to discover its plugins", (string) preg_replace('/\s+/', ' ', implode(' ', $output)));
    }

    public function testInvalidPlugin(): void
    {
        $fixture = __DIR__ . '/Fixtures/UnreferencedSchema.php';
        exec($this->getCommandToExecute(__DIR__ . '/../bin/openapi --plugin Bogus ' . escapeshellarg($fixture) . ' 2>&1'), $output, $retval);

        $this->assertSame(1, $retval);
        $this->assertStringContainsString('The value "Bogus" is not valid for the "plugin" option.', (string) preg_replace('/\s+/', ' ', implode(' ', $output)));
    }

    public function testDocuments(): void
    {
        $fixtures = __DIR__ . '/Fixtures/Console';
        $cmd = __DIR__ . '/../bin/openapi --document ' . escapeshellarg($fixtures . '/openapi-base.yaml') . ' --document ' . escapeshellarg($fixtures . '/openapi-webhooks.yaml') . ' --format yaml ' . escapeshellarg($fixtures . '/NoInfo.php') . ' 2>&1';
        exec($this->getCommandToExecute($cmd), $output, $retval);
        $this->assertSame(0, $retval, $cmd . PHP_EOL . implode(PHP_EOL, $output));

        $yaml = implode(PHP_EOL, $output);
        $this->assertStringContainsString("title: 'From the base document'", $yaml);
        $this->assertStringContainsString("url: 'https://api.example.com'", $yaml);
        $this->assertStringContainsString('/items:', $yaml);
        $this->assertStringContainsString('ping:', $yaml);
        $this->assertDoesNotMatchRegularExpression('/^\[/m', $yaml, 'Nothing is logged');
    }

    public function testMissingDocument(): void
    {
        $fixture = __DIR__ . '/Fixtures/Console/NoInfo.php';
        exec($this->getCommandToExecute(__DIR__ . '/../bin/openapi --document bogus.yaml ' . escapeshellarg($fixture) . ' 2>&1'), $output, $retval);

        $this->assertSame(1, $retval);
        $this->assertStringContainsString('The value "bogus.yaml" is not valid for the "document" option.', (string) preg_replace('/\s+/', ' ', implode(' ', $output)));
    }

    public function testDocumentIsNotTheOutput(): void
    {
        $directory = sys_get_temp_dir() . '/swagger-php-document-' . getmypid();
        mkdir($directory);
        $document = $directory . '/openapi.yaml';
        $base = (string) file_get_contents(__DIR__ . '/Fixtures/Console/openapi-base.yaml');
        file_put_contents($document, $base);

        try {
            $fixture = __DIR__ . '/Fixtures/Console/NoInfo.php';
            // -o on a directory writes openapi.yaml in it
            exec($this->getCommandToExecute(__DIR__ . '/../bin/openapi --document ' . escapeshellarg($document) . ' -o ' . escapeshellarg($directory) . ' ' . escapeshellarg($fixture) . ' 2>&1'), $output, $retval);
            $unchanged = file_get_contents($document) === $base;
        } finally {
            unlink($document);
            rmdir($directory);
        }

        $this->assertSame(1, $retval);
        $this->assertTrue($unchanged);
        $this->assertStringContainsString('It is also the output file.', (string) preg_replace('/\s+/', ' ', implode(' ', $output)));
    }

    private function getCommandToExecute(string $cmd, ?string $devNullRedir = null): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $cmd = 'php ' . $cmd;
            $devNull = 'NUL';
        } else {
            $devNull = '/dev/null';
        }
        if ($devNullRedir) {
            $cmd .= " {$devNullRedir} {$devNull}";
        }

        return $cmd;
    }
}
