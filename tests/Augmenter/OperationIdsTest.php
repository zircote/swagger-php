<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Augmenter;

use OpenApi\Augmenter;
use OpenApi\Builder;
use OpenApi\Builder\Mode;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Tests\Concerns\AssemblesSpecification;
use OpenApi\Tests\Fixtures;
use OpenApi\Tests\Fixtures\OperationMethods\PetController;
use OpenApi\Utils\Pipeline;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OperationIdsTest extends TestCase
{
    use AssemblesSpecification;

    #[DataProvider('operationIdProvider')]
    public function testGeneration(bool $hash): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\DocblockController::class);

        $augmenter = new Augmenter\OperationIds(hash: $hash);
        $augmenter($spec);

        $operationId = $spec->operations[0]->operationId;
        $this->assertNotNull($operationId);

        if ($hash) {
            $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $operationId);
        } else {
            $this->assertStringContainsString('getThing', $operationId);
        }
    }

    public static function operationIdProvider(): \Generator
    {
        yield 'hashed' => [true];
        yield 'clear text' => [false];
    }

    public function testSkipsExplicit(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\DocblockController::class);
        $spec->operations[0]->operationId = 'custom';

        (new Augmenter\OperationIds())($spec);

        $this->assertSame('custom', $spec->operations[0]->operationId);
    }

    public function testAnAnonymousFunctionIsIdentifiedByMethodAndPath(): void
    {
        $operation = (new OA\Operation(path: '/hello', method: 'get'))->setReflector(new \ReflectionFunction(static fn (): string => 'hello'));

        $this->assertSame('GET::/hello', $this->clearTextId($operation));
    }

    public function testANamedFunctionKeepsItsName(): void
    {
        $operation = (new OA\Operation(path: '/length', method: 'get'))->setReflector(new \ReflectionFunction(strlen(...)));

        $this->assertSame('GET::/length::strlen', $this->clearTextId($operation));
    }

    public function testTheMethodPlaceholderIsExpanded(): void
    {
        $spec = new Specification();
        $spec->operations[] = new OA\Operation(path: '/pets', method: OA\HttpMethod::Get, operationId: '{method}Pets');
        $spec->operations[] = new OA\Operation(path: '/pets', method: OA\HttpMethod::Post, operationId: 'addPet');

        (new Augmenter\OperationIds())($spec);

        $this->assertSame(['getPets', 'addPet'], array_map(static fn (OA\Operation $operation): ?string => $operation->operationId, $spec->operations));
    }

    public function testAnUnknownPlaceholderIsLeftAsWritten(): void
    {
        $spec = new Specification();
        $spec->operations[] = new OA\Operation(path: '/pets', method: OA\HttpMethod::Get, operationId: '{method}{path}');

        (new Augmenter\OperationIds())($spec);

        $this->assertSame('get{path}', $spec->operations[0]->operationId);
    }

    /**
     * Generated ids are optional; the template is the author's, so it is expanded either way.
     */
    public function testATemplateIsExpandedWithGeneratedIdsTurnedOff(): void
    {
        $paths = (new Builder())
            ->setMode(Mode::SPEC)
            ->withAugmenters(static fn (Pipeline $augmenters): Pipeline => $augmenters->walk(static function (object $augmenter): void {
                if ($augmenter instanceof Augmenter\OperationIds) {
                    $augmenter->setGenerate(false);
                }
            }))
            ->addSource(new \ReflectionClass(PetController::class))
            ->build()
            ->toArray()['paths'];

        $this->assertSame('getPet', $paths['/pets/{id}']['get']['operationId']);
        $this->assertSame('headPet', $paths['/pets/{id}']['head']['operationId']);
    }

    public function testNoIdIsGeneratedWhenTurnedOff(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\DocblockController::class);

        (new Augmenter\OperationIds(generate: false))($spec);

        $this->assertNull($spec->operations[0]->operationId);
    }

    private function clearTextId(OA\Operation $operation): ?string
    {
        $specification = new Specification();
        $specification->add($operation);

        (new Augmenter\OperationIds(hash: false))($specification);

        return $operation->operationId;
    }
}
