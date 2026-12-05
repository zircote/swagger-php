<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Augmenter;

use OpenApi\Augmenter;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Tests\Concerns\AssemblesSpecification;
use OpenApi\Tests\Fixtures;
use OpenApi\Utils\Pipeline;
use PHPUnit\Framework\TestCase;

final class DeprecatedAugmentersTest extends TestCase
{
    use AssemblesSpecification;

    /** @var list<string> */
    private array $deprecations = [];

    protected function setUp(): void
    {
        $this->deprecations = [];
        set_error_handler(function (int $errno, string $message): bool {
            if ($errno === E_USER_DEPRECATED) {
                $this->deprecations[] = $message;
            }

            return true;
        });
    }

    protected function tearDown(): void
    {
        restore_error_handler();
    }

    public function testComponentKeysKeysButDoesNotName(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\DocblockExample::class);

        (new Augmenter\ComponentKeys())($spec);

        $this->assertNull($spec->schemas[0]->component);
        $this->assertSame([
            'Since zircote/swagger-php 7.14: ' . Augmenter\ComponentKeys::class . ' is deprecated and will be removed in 8.0; use ' . Augmenter\Names::class,
        ], $this->deprecations);
    }

    public function testOperationIdTemplatesExpandsButDoesNotGenerate(): void
    {
        $spec = new Specification();
        $spec->operations[] = new OA\Operation(path: '/pets', method: OA\HttpMethod::Get, operationId: '{method}Pets');
        $spec->operations[] = new OA\Operation(path: '/pets', method: OA\HttpMethod::Post);

        (new Augmenter\OperationIdTemplates())($spec);

        $this->assertSame(['getPets', null], array_map(static fn (OA\Operation $operation): ?string => $operation->operationId, $spec->operations));
    }

    public function testPathParametersMarksButDoesNotResolvePrefixes(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\PathItemBaseController::class, Fixtures\Augmenter\PathItemUserController::class);
        $paths = array_map(static fn (OA\Operation $operation): ?string => $operation->path, $spec->operations);

        (new Augmenter\PathParameters())($spec);

        $this->assertSame($paths, array_map(static fn (OA\Operation $operation): ?string => $operation->path, $spec->operations));
    }

    /**
     * A pipeline built by hand that lists both keeps its lookups by the new class.
     */
    public function testALookupByTheNewClassFindsOnlyIt(): void
    {
        $operationIds = new Augmenter\OperationIds();
        $pipeline = new Pipeline([new Augmenter\OperationIdTemplates(), $operationIds]);

        $this->assertSame($operationIds, $pipeline->get(Augmenter\OperationIds::class));
        $this->assertSame(['operationIds' => ['hash' => true, 'generate' => true]], $pipeline->getConfig());
    }
}
