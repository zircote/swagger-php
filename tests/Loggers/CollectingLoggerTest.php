<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Loggers;

use OpenApi\Augmenter\Group;
use OpenApi\Builder;
use OpenApi\Builder\Mode;

use OpenApi\Loggers\CollectingLogger;
use OpenApi\Tests\Concerns\UsesFixtures;
use OpenApi\Utils\PipeInterface;
use OpenApi\Utils\Pipeline;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;

final class CollectingLoggerTest extends TestCase
{
    use UsesFixtures;

    public function testARepeatedEntryIsPassedOnOnce(): void
    {
        $delegate = $this->recordingLogger();
        $logger = new CollectingLogger($delegate);

        $logger->warning('{subject} is wrong', ['subject' => 'Pet']);
        $logger->warning('Pet is wrong');
        $logger->error('Pet is wrong');

        $expected = [['level' => 'warning', 'message' => 'Pet is wrong'], ['level' => 'error', 'message' => 'Pet is wrong']];
        $this->assertSame($expected, $logger->entries());
        $this->assertSame($expected, $delegate->entries);
    }

    public function testDrainForgetsWhatWasPassedOn(): void
    {
        $logger = new CollectingLogger();

        $logger->warning('Pet is wrong');
        $this->assertCount(1, $logger->drain());

        $logger->warning('Pet is wrong');
        $this->assertCount(1, $logger->drain(), 'a new build reports it again');
    }

    /**
     * Each child controller reads the parent's operation again, and its mistake with it.
     */
    public function testAnInheritedMistakeIsReportedOnceInABuild(): void
    {
        $result = (new Builder())
            ->setMode(Mode::SPEC)
            ->addSource((string) self::fixture('Loggers'))
            ->build();

        $messages = array_column($result->log(), 'message');
        $matching = static fn (string $needle): array => array_values(array_filter($messages, static fn (string $message): bool => str_contains($message, $needle)));

        $this->assertCount(1, $matching('NoSuchResponse" matches no component'));
        $this->assertCount(2, $matching('summary is written only beside $ref'), 'once for each child, where its copy is located');
    }

    public function testAFailedBuildLeavesNothingBehindForTheNext(): void
    {
        $delegate = $this->recordingLogger();
        $builder = (new Builder())
            ->setMode(Mode::SPEC)
            ->setLogger($delegate)
            ->withAugmenters(static fn (Pipeline $augmenters): Pipeline => $augmenters->add(new class () implements PipeInterface, LoggerAwareInterface {
                use LoggerAwareTrait;

                private int $runs = 0;

                public function __invoke(mixed $payload): mixed
                {
                    $this->logger?->warning('Augmenter ran');
                    if (++$this->runs === 1) {
                        throw new \RuntimeException('first build fails');
                    }

                    return null;
                }

                public function group(): Group
                {
                    return Group::Augment;
                }
            }));

        try {
            $builder->build();
            $this->fail('the first build throws');
        } catch (\RuntimeException) {
        }

        $ran = static fn (array $entries): int => count(array_filter(array_column($entries, 'message'), static fn (string $message): bool => $message === 'Augmenter ran'));

        $this->assertSame(1, $ran($builder->build()->log()), 'the second build returns its own message, not the failed one');
        $this->assertSame(2, $ran($delegate->entries), 'and passes it on, rather than taking it for a repeat');
    }

    /**
     * @return AbstractLogger&object{entries: list<array{level: string, message: string}>}
     */
    private function recordingLogger(): AbstractLogger
    {
        return new class () extends AbstractLogger {
            /** @var list<array{level: string, message: string}> */
            public array $entries = [];

            /**
             * @param string|\Stringable $message
             */
            public function log($level, $message, array $context = []): void
            {
                $this->entries[] = ['level' => (string) $level, 'message' => (string) $message];
            }
        };
    }
}
