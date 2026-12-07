<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Utils;

use OpenApi\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    /**
     * A #[Config] parameter with no matching setter is silently invisible to
     * Pipeline::getConfig() — this guards against that going unnoticed.
     */
    public function testEveryAnnotatedAugmenterParameterHasAMatchingSetter(): void
    {
        $failures = [];

        foreach ($this->allAugmenterClasses() as $class) {
            $rc = new \ReflectionClass($class);

            foreach (array_keys(Config::forConstructor($rc)) as $name) {
                $setter = 'set' . ucfirst($name);
                if (!$rc->hasMethod($setter)) {
                    $failures[] = "{$class}::\${$name} carries #[Config] but has no {$setter}()";
                }
            }
        }

        $this->assertEmpty($failures, implode("\n", $failures));
    }

    /**
     * @return iterable<string, array{array<int|string, mixed>, array<int|string, mixed>}>
     */
    public static function configs(): iterable
    {
        yield 'pipe and option' => [['operationIds.hash' => false], ['operationIds' => ['hash' => false]]];
        yield 'assignment string' => [['operationIds.hash=false'], ['operationIds' => ['hash' => false]]];
        yield 'boolean strings' => [['cleanup.enabled' => 'true', 'tags.withDescription' => 'false'], ['cleanup' => ['enabled' => true], 'tags' => ['withDescription' => false]]];
        yield 'other strings kept' => [['enums.enumNames=x-enum-varnames'], ['enums' => ['enumNames' => 'x-enum-varnames']]];
        yield 'value containing =' => [['pathFilter.paths[]=/(?=v1)/', 'operationIds.hash=false'], ['pathFilter' => ['paths' => ['/(?=v1)/']], 'operationIds' => ['hash' => false]]];
        yield 'list option' => [['pathFilter.tags[]=pets', 'pathFilter.tags[]=users'], ['pathFilter' => ['tags' => ['pets', 'users']]]];
        yield 'top-level key' => [['version' => '3.1.0'], ['version' => '3.1.0']];
        yield 'top-level list' => [['paths[]' => 'src'], ['paths' => ['src']]];
        yield 'more than two segments kept at the top level' => [['a.b.c' => 1], ['a.b.c' => 1]];
        yield 'already nested' => [['tags' => ['whitelist' => ['a']]], ['tags' => ['whitelist' => ['a']]]];
    }

    /**
     * @param array<int|string, mixed> $config
     * @param array<int|string, mixed> $expected
     */
    #[DataProvider('configs')]
    public function testNormaliseNestsByPipeAndOption(array $config, array $expected): void
    {
        $this->assertSame($expected, Config::normalise($config));
    }

    /**
     * @return list<class-string>
     */
    private function allAugmenterClasses(): array
    {
        $dir = dirname(__DIR__, 2) . '/src/Augmenter';
        $classes = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $class = 'OpenApi\\Augmenter\\' . str_replace(
                ['/', '.php'],
                ['\\', ''],
                substr($file->getPathname(), strlen($dir) + 1)
            );

            if (!class_exists($class) || !(new \ReflectionClass($class))->isInstantiable()) {
                continue;
            }

            $classes[] = $class;
        }

        sort($classes);

        return $classes;
    }
}
