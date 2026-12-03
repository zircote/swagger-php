<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Loggers;

use OpenApi\Loggers\CollectingLogger;
use OpenApi\Loggers\RenderingLogger;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Tests\Fixtures\ClassDescriptions\Article;
use OpenApi\Utils\SourceLocation;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

final class RenderingLoggerTest extends TestCase
{
    private CollectingLogger $collected;

    public function testAMessageWithoutContextIsForwardedAsItIs(): void
    {
        $this->logger()->warning('Something {odd}');

        $this->assertSame('Something {odd}', $this->message(0));
    }

    public function testPlaceholdersTakeTheirContextValues(): void
    {
        $this->logger()->warning('{subject} uses {property}: {flag}, {count}, {none}, {missing}, {hint}', [
            'subject' => new OA\Schema(component: 'Pet'),
            'property' => 'const',
            'flag' => false,
            'count' => 3,
            'none' => null,
        ]);

        $this->assertSame('OA\Schema(component: "Pet") uses const: false, 3, {none}, {missing}, {hint}', $this->message(0));
    }

    public function testAnExceptionIsRenderedByItsMessage(): void
    {
        $this->logger()->error('Plugin skipped: {exception}', ['exception' => new \RuntimeException('package missing')]);

        $this->assertSame('Plugin skipped: package missing', $this->message(0));
    }

    public function testTheHintAndTheLocationEndTheMessage(): void
    {
        $schema = (new OA\Schema())->setReflector(new \ReflectionClass(Article::class));

        $this->logger()->warning('{subject} is odd', ['subject' => $schema, 'hint' => 'fix it', 'at' => $schema]);

        $this->assertSame('OA\Schema is odd; fix it in ' . $schema->getSourceLocation(), $this->message(0));
    }

    public function testEachLocationOfAListIsNamedOnce(): void
    {
        $schema = (new OA\Schema())->setReflector(new \ReflectionClass(Article::class));
        $method = new \ReflectionMethod(self::class, 'logger');

        $this->logger()->warning('Twice', ['at' => [$schema, new OA\Schema(), $method, $schema]]);

        $this->assertSame('Twice in ' . $schema->getSourceLocation() . ' and ' . SourceLocation::fromReflector($method), $this->message(0));
    }

    public function testTheContextIsForwardedAsText(): void
    {
        $located = (new OA\Schema(component: 'Pet'))->setReflector(new \ReflectionClass(Article::class));
        $exception = new \RuntimeException();

        $this->assertSame(
            ['subject' => 'OA\Schema(component: "Pet")', 'hint' => 'fix it', 'at' => (string) $located->getSourceLocation(), 'exception' => $exception],
            $this->forwarded('{subject}', ['subject' => $located, 'hint' => 'fix it', 'at' => $located, 'exception' => $exception]),
        );
    }

    public function testAnAttributeWithoutLocationIsLeftOut(): void
    {
        $this->assertSame([], $this->forwarded('Odd', ['at' => new OA\Schema()]));
        $this->assertSame([], $this->forwarded('Odd', ['at' => new Specification()]));
    }

    public function testAHintIsRenderedAsAPlaceholderValueIs(): void
    {
        $this->logger()->warning('Plugin skipped', ['hint' => new \RuntimeException('install the package')]);

        $this->assertSame('Plugin skipped; install the package', $this->message(0));
    }

    public function testAnotherRenderingLoggerDoesNotRenderAgain(): void
    {
        $this->logger()->warning('{property} is odd', ['property' => 'type', 'hint' => 'fix it']);

        $this->assertSame('type is odd; fix it', $this->message(0));
    }

    public function testTheCollectingLoggerCollectsTheRenderedMessage(): void
    {
        $logger = new CollectingLogger();
        $logger->error('{property} is missing', ['property' => 'type', 'hint' => 'add one']);

        $this->assertSame([['level' => 'error', 'message' => 'type is missing; add one']], $logger->entries());
    }

    /**
     * The context a plain logger gets for the given message.
     *
     * @param array<array-key, mixed> $context
     *
     * @return array<array-key, mixed>
     */
    private function forwarded(string $message, array $context): array
    {
        $delegate = new class () extends AbstractLogger {
            /** @var array<array-key, mixed> */
            public array $context = [];

            /**
             * @param string|\Stringable $message
             */
            public function log($level, $message, array $context = []): void
            {
                $this->context = $context;
            }
        };
        (new RenderingLogger($delegate))->notice($message, $context);

        return $delegate->context;
    }

    private function logger(): RenderingLogger
    {
        $this->collected = new CollectingLogger();

        return new RenderingLogger($this->collected);
    }

    private function message(int $index): string
    {
        return $this->collected->entries()[$index]['message'];
    }
}
