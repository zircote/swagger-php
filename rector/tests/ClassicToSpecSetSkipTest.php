<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Rector\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;

/**
 * Runs the set with a rule skipped.
 *
 * In a process of its own, since Rector keeps skipped rules in static state, and the tests after this
 * one would run without the rule.
 */
#[RunTestsInSeparateProcesses]
final class ClassicToSpecSetSkipTest extends AbstractRectorTestCase
{
    #[DataProvider('provideData')]
    public function testRule(string $filePath): void
    {
        $this->doTestFile($filePath);
    }

    /**
     * @return \Iterator<array{string}>
     */
    public static function provideData(): \Iterator
    {
        return self::yieldFilesFromDirectory(__DIR__ . '/Fixture/ClassicToSpecSetSkip');
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__ . '/config/classic_to_spec_skip.php';
    }
}
