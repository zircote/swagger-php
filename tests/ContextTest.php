<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests;

use OpenApi\Annotations as OA;
use OpenApi\Builder;
use OpenApi\Builder\Mode;
use OpenApi\Context;
use OpenApi\Generator;
use OpenApi\Tests\Fixtures\Customer;
use Psr\Log\NullLogger;

final class ContextTest extends OpenApiTestCase
{
    public function testFullyQualifiedName(): void
    {
        $this->expectLogEntry('Required @OA\PathItem() not found');
        $this->expectLogEntry('Property ' . Customer::class . '::$fourthname has an unsupported docblock type "(unknown | null)", ignored');
        $result = (new Builder())
            ->setMode(Mode::CLASSIC)
            ->addSource($this->fixture('Customer.php'))
            ->setLogger($this->trackingLogger())
            ->withGenerator(fn (Generator $generator): Generator => $generator
                ->setAnalyser($this->getAnalyzer())
                ->setTypeResolver($this->getTypeResolver()))
            ->build();
        $context = $result->openApi()->components->schemas[0]->_context;
        // resolve with namespace
        $this->assertSame('\\FullyQualified', $context->fullyQualifiedName('\FullyQualified'));
        $this->assertSame('\\OpenApi\\Tests\\Fixtures\\Unqualified', $context->fullyQualifiedName('Unqualified'));
        $this->assertSame('\\OpenApi\\Tests\\Fixtures\\Namespace\Qualified', $context->fullyQualifiedName('Namespace\\Qualified'));
        // respect use statements
        $this->assertSame('\\Exception', $context->fullyQualifiedName('Exception'));
        $this->assertSame('\\OpenApi\\Tests\\Fixtures\\Customer', $context->fullyQualifiedName('Customer'));
        $this->assertSame('\\OpenApi\\Generator', $context->fullyQualifiedName('Generator'));
        $this->assertSame('\\OpenApi\\Generator', $context->fullyQualifiedName('gEnerator')); // php has case-insensitive class names :-(
        $this->assertSame('\\OpenApi\\Generator', $context->fullyQualifiedName('OpenApiGenerator'));
        $this->assertSame('\\OpenApi\\Attributes\\QualifiedAlias', $context->fullyQualifiedName('OAT\\QualifiedAlias'));
    }

    public function testEnsureRoot(): void
    {
        $root = new Context(['logger' => new NullLogger(), 'version' => OA\OpenApi::VERSION_3_1_0]);
        $context = new Context(['logger' => $this->trackingLogger()]);

        // assert defaults set
        $this->assertNotInstanceOf(NullLogger::class, $context->logger);
        $this->assertSame(OA\OpenApi::VERSION_3_0_0, $context->getVersion());

        $context->ensureRoot($root);

        // assert inheriting from root
        $this->assertInstanceOf(NullLogger::class, $context->logger);
        $this->assertSame(OA\OpenApi::VERSION_3_1_0, $context->getVersion());
    }

    public function testDebugLocation(): void
    {
        $this->expectLogEntry('Required @OA\PathItem() not found');
        $this->expectLogEntry('Property ' . Customer::class . '::$fourthname has an unsupported docblock type "(unknown | null)", ignored');
        $result = (new Builder())
            ->setMode(Mode::CLASSIC)
            ->addSource($this->fixture('Customer.php'))
            ->setLogger($this->trackingLogger())
            ->withGenerator(fn (Generator $generator): Generator => $generator->setTypeResolver($this->getTypeResolver()))
            ->build();

        $customerSchema = $result->openApi()->components->schemas[0];
        $this->assertStringContainsString(
            'Fixtures' . DIRECTORY_SEPARATOR . 'Customer.php on line ',
            $customerSchema->_context->getDebugLocation()
        );

        $customerPropertyFirstName = $customerSchema->properties[0];
        $this->assertInstanceOf(OA\Property::class, $customerPropertyFirstName);
        $this->assertStringContainsString(
            Customer::class . '->firstname in ',
            $customerPropertyFirstName->_context->getDebugLocation()
        );
    }

    public function testSerialize(): void
    {
        $context = new Context(['filename' => __FILE__], $this->getContext());
        $serialized = serialize($context);
        $unserialized = unserialize($serialized);

        $this->assertSame($serialized, serialize($unserialized));
        $this->assertInstanceOf(Context::class, $unserialized->root());
        $this->assertNotSame($unserialized, $unserialized->root());
        $this->assertEquals(__FILE__, $unserialized->filename);
    }

    public function testSerializeLeavesOutOther(): void
    {
        // a foreign attribute holding a closure, as Symfony's `#[IsGranted]` can since PHP 8.5
        $foreign = new \ArrayObject(['check' => static fn (): bool => true]);
        $context = new Context(['other' => [$foreign]], $this->getContext());

        $unserialized = unserialize(serialize($context));

        $this->assertNull($unserialized->other);
    }
}
