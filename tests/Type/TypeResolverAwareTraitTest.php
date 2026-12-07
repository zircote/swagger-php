<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Type;

use OpenApi\Augmenter;
use OpenApi\Contracts\TypeResolverAwareInterface;
use OpenApi\Loggers\RenderingLogger;
use OpenApi\Resolver;
use OpenApi\Type\TypeResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class TypeResolverAwareTraitTest extends TestCase
{
    /**
     * @return iterable<string, array{callable(): (TypeResolverAwareInterface&LoggerAwareInterface)}>
     */
    public static function owners(): iterable
    {
        yield 'Types' => [static fn (): Augmenter\Types => new Augmenter\Types()];
        yield 'ImpliedSchemas' => [static fn (): Augmenter\ImpliedSchemas => new Augmenter\ImpliedSchemas()];
        yield 'Resolver' => [static fn (): Resolver => new Resolver()];
    }

    /**
     * @param callable(): (TypeResolverAwareInterface&LoggerAwareInterface) $owner
     */
    #[DataProvider('owners')]
    public function testATypeResolverSetAfterTheLoggerGetsIt(callable $owner): void
    {
        $logger = new NullLogger();
        $typeResolver = $this->recordingTypeResolver();

        $instance = $owner();
        $instance->setLogger($logger);
        $instance->setTypeResolver($typeResolver);

        $this->assertSame([$logger], $typeResolver->loggers);
    }

    /**
     * @param callable(): (TypeResolverAwareInterface&LoggerAwareInterface) $owner
     */
    #[DataProvider('owners')]
    public function testALoggerSetAfterTheTypeResolverReachesIt(callable $owner): void
    {
        $logger = new NullLogger();
        $typeResolver = $this->recordingTypeResolver();

        $instance = $owner();
        $instance->setTypeResolver($typeResolver);
        $instance->setLogger($logger);

        $this->assertSame([$logger], $typeResolver->loggers);
    }

    /**
     * @param callable(): (TypeResolverAwareInterface&LoggerAwareInterface) $owner
     */
    #[DataProvider('owners')]
    public function testAReplacedTypeResolverGetsTheLoggerToo(callable $owner): void
    {
        $logger = new NullLogger();
        $first = $this->recordingTypeResolver();
        $second = $this->recordingTypeResolver();

        $instance = $owner();
        $instance->setLogger($logger);

        $this->assertSame($instance, $instance->setTypeResolver($first));
        $instance->setTypeResolver($second);

        $this->assertSame([$logger], $second->loggers);
    }

    public function testATypeResolverMadeOnFirstUseGetsTheLogger(): void
    {
        $logger = new NullLogger();
        $resolver = new class () extends Resolver {
            public function typeResolver(): TypeResolver
            {
                return $this->getTypeResolver();
            }
        };
        $resolver->setLogger($logger);

        $typeResolver = $resolver->typeResolver();

        $given = (new \ReflectionProperty($typeResolver, 'logger'))->getValue($typeResolver);
        $this->assertInstanceOf(RenderingLogger::class, $given);
        $this->assertSame($logger, $given->getDelegate());
    }

    public function testALoggerWithoutATypeResolverMakesNone(): void
    {
        $resolver = new Resolver();
        $resolver->setLogger(new NullLogger());

        $this->assertNull((new \ReflectionProperty($resolver, 'typeResolver'))->getValue($resolver));
    }

    /**
     * @return TypeResolver&object{loggers: list<LoggerInterface>}
     */
    private function recordingTypeResolver(): TypeResolver
    {
        return new class () extends TypeResolver {
            /** @var list<LoggerInterface> */
            public array $loggers = [];

            public function setLogger(LoggerInterface $logger): void
            {
                $this->loggers[] = $logger;
                parent::setLogger($logger);
            }
        };
    }
}
