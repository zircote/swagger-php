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
use OpenApi\Tests\Concerns\ExpectsLogEntries;
use OpenApi\Tests\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PathItemsTest extends TestCase
{
    use AssemblesSpecification;
    use ExpectsLogEntries;

    public static function prefixCompositionProvider(): \Generator
    {
        yield '2-level' => [
            [Fixtures\Augmenter\PathItemBaseController::class, Fixtures\Augmenter\PathItemUserController::class],
            ['/api/v1/users/list', '/api/v1/users/{id}'],
        ];

        yield '3-level' => [
            [Fixtures\Augmenter\PathItemGrandparentController::class, Fixtures\Augmenter\PathItemMiddleController::class, Fixtures\Augmenter\PathItemLeafController::class],
            ['/api/v2/orders', '/api/v2/orders/{id}'],
        ];
    }

    /**
     * @param array<mixed> $classes
     * @param array<mixed> $expectedPaths
     */
    #[DataProvider('prefixCompositionProvider')]
    public function testPrefixComposition(array $classes, array $expectedPaths): void
    {
        $spec = $this->resolve($this->assemble(...$classes));

        $paths = array_map(fn (OA\Operation $op): ?string => $op->path, $spec->operations);
        sort($paths);

        $this->assertSame($expectedPaths, $paths);
    }

    public static function tagsProvider(): \Generator
    {
        yield 'direct' => [
            [Fixtures\Augmenter\PathItemBaseController::class, Fixtures\Augmenter\PathItemUserController::class],
            ['Users'],
        ];

        yield 'inherited from middle' => [
            [Fixtures\Augmenter\PathItemGrandparentController::class, Fixtures\Augmenter\PathItemMiddleController::class, Fixtures\Augmenter\PathItemLeafController::class],
            ['V2'],
        ];
    }

    /**
     * @param array<mixed> $classes
     * @param array<mixed> $expectedTags
     */
    #[DataProvider('tagsProvider')]
    public function testTagsClonedToOperations(array $classes, array $expectedTags): void
    {
        $spec = $this->resolve($this->assemble(...$classes));

        foreach ($spec->operations as $operation) {
            $this->assertSame($expectedTags, $operation->tags);
        }
    }

    public function testSecurityClonedToOperations(): void
    {
        $spec = $this->resolve($this->assemble(
            Fixtures\Augmenter\PathItemBaseController::class,
            Fixtures\Augmenter\PathItemUserController::class,
        ));

        foreach ($spec->operations as $operation) {
            $this->assertNotNull($operation->security);
            $this->assertCount(1, $operation->security);
            $this->assertSame('bearerAuth', $operation->security[0]->scheme);
        }
    }

    public function testExplicitSecurityMergedByScheme(): void
    {
        $spec = $this->assemble(
            Fixtures\Augmenter\PathItemBaseController::class,
            Fixtures\Augmenter\PathItemUserController::class,
        );
        $spec->operations[0]->security = [new OA\Security\Requirement(scheme: 'apiKey')];

        $this->resolve($spec);

        $schemes = array_map(fn (OA\Security\Requirement $requirement): ?string => $requirement->scheme, $spec->operations[0]->security ?? []);
        $this->assertSame(['apiKey', 'bearerAuth'], $schemes);
    }

    /**
     * @param list<OA\Security\Requirement> $operation
     * @param list<OA\Security\Requirement> $pathItem
     * @param list<array<mixed>>            $expected
     */
    #[DataProvider('securityRequirementsProvider')]
    public function testSecurityMergedByRequirement(array $operation, array $pathItem, array $expected): void
    {
        $spec = $this->assemble(
            Fixtures\Augmenter\PathItemBaseController::class,
            Fixtures\Augmenter\PathItemUserController::class,
        );
        $userPathItem = $this->findPathItemByClass($spec, Fixtures\Augmenter\PathItemUserController::class);
        $this->assertInstanceOf(OA\PathItem::class, $userPathItem);
        $userPathItem->security = $pathItem;
        $spec->operations[0]->security = $operation;

        $this->resolve($spec);

        $this->assertSame($expected, array_map(
            fn (OA\Security\Requirement $requirement): array => $requirement->toArray(),
            $spec->operations[0]->security ?? [],
        ));
    }

    public static function securityRequirementsProvider(): \Generator
    {
        yield 'schemes, different' => [
            [new OA\Security\Requirement(schemes: ['other' => []])],
            [new OA\Security\Requirement(schemes: ['bearer' => []])],
            [['other' => []], ['bearer' => []]],
        ];

        yield 'schemes, same scheme' => [
            [new OA\Security\Requirement(schemes: ['oauth' => ['read']])],
            [new OA\Security\Requirement(scheme: 'oauth', scopes: ['write'])],
            [['oauth' => ['read']]],
        ];

        yield 'both schemes against one' => [
            [new OA\Security\Requirement(schemes: ['bearer' => [], 'other' => []])],
            [new OA\Security\Requirement(scheme: 'bearer')],
            [['bearer' => [], 'other' => []], ['bearer' => []]],
        ];

    }

    public function testEmptySecurityGetsNone(): void
    {
        $spec = $this->assemble(
            Fixtures\Augmenter\PathItemBaseController::class,
            Fixtures\Augmenter\PathItemUserController::class,
        );
        $spec->operations[0]->security = [];

        $this->resolve($spec);

        $this->assertSame([], $spec->operations[0]->security);
        $this->assertSame('bearerAuth', $spec->operations[1]->security[0]->scheme ?? null);
    }

    public function testExplicitTagsMergedAdditively(): void
    {
        $spec = $this->assemble(
            Fixtures\Augmenter\PathItemBaseController::class,
            Fixtures\Augmenter\PathItemUserController::class,
        );
        $spec->operations[0]->tags = ['Custom'];

        $this->resolve($spec);

        $this->assertSame(['Custom', 'Users'], $spec->operations[0]->tags);
    }

    public function testPathItemPathResolved(): void
    {
        $spec = $this->resolve($this->assemble(
            Fixtures\Augmenter\PathItemBaseController::class,
            Fixtures\Augmenter\PathItemUserController::class,
        ));

        $pathItemsWithPath = array_filter($spec->pathItems, fn (OA\PathItem $pi): bool => $pi->path !== null);

        $this->assertNotEmpty($pathItemsWithPath);
        foreach ($pathItemsWithPath as $pi) {
            $this->assertStringStartsWith('/api/v1/users/', $pi->path);
        }
    }

    public function testPathItemWithSummaryGetsPath(): void
    {
        $spec = $this->resolve($this->assemble(Fixtures\Augmenter\PathItemPlainController::class));

        $paths = array_map(
            fn (OA\PathItem $pi): string => $pi->path,
            array_values(array_filter($spec->pathItems, fn (OA\PathItem $pi): bool => $pi->path !== null)),
        );
        sort($paths);

        $this->assertSame(['/products', '/products/{id}'], $paths);
    }

    public function testNoPrefixNoPathItem(): void
    {
        $spec = new Specification();
        $spec->operations[] = new OA\Operation(path: '/test', method: 'get');

        $this->resolve($spec);

        $this->assertSame('/test', $spec->operations[0]->path);
    }

    public function testSharedResponsesCloned(): void
    {
        $spec = $this->resolve($this->assemble(Fixtures\Augmenter\PathItemSharedResponseController::class));

        $postOp = $this->findOperationByMethod($spec, 'post');
        $this->assertInstanceOf(OA\Operation::class, $postOp);

        $codes = array_map(fn (OA\Response $r): string => (string) $r->response, $postOp->responses);
        sort($codes);

        $this->assertSame(['201', '401', '500'], $codes);
    }

    public function testSharedSecurityCloned(): void
    {
        $spec = $this->resolve($this->assemble(Fixtures\Augmenter\PathItemSharedResponseController::class));

        foreach ($spec->operations as $operation) {
            $this->assertNotNull($operation->security);
            $this->assertCount(1, $operation->security);
            $this->assertSame('apiKey', $operation->security[0]->scheme);
        }
    }

    public function testSharedParametersEmittedAtPathLevel(): void
    {
        $spec = $this->resolve($this->assemble(Fixtures\Augmenter\PathItemSharedResponseController::class));

        $pathItemsWithPath = array_filter($spec->pathItems, fn (OA\PathItem $pi): bool => $pi->path !== null);

        $this->assertNotEmpty($pathItemsWithPath);
        foreach ($pathItemsWithPath as $pi) {
            $this->assertNotNull($pi->parameters);
            $this->assertCount(1, $pi->parameters);
            $this->assertSame('X-Request-Id', $pi->parameters[0]->name);
        }
    }

    /**
     * Augmenters change responses and requirements in place, so each operation needs its own.
     */
    public function testSharedResponsesAndSecurityAreCopiedPerOperation(): void
    {
        $spec = $this->resolve($this->assemble(Fixtures\Augmenter\PathItemSharedResponseController::class));

        $getOp = $this->findOperationByMethod($spec, 'get');
        $postOp = $this->findOperationByMethod($spec, 'post');
        $this->assertInstanceOf(OA\Operation::class, $getOp);
        $this->assertInstanceOf(OA\Operation::class, $postOp);

        $getServerError = $this->findResponse($getOp, '500');
        $postServerError = $this->findResponse($postOp, '500');
        $this->assertEquals($getServerError, $postServerError);
        $this->assertNotSame($getServerError, $postServerError);
        $this->assertNotSame($getOp->security[0] ?? null, $postOp->security[0] ?? null);
    }

    public function testPathItemWrittenPerPathHasItsOwnParameters(): void
    {
        $spec = $this->resolve($this->assemble(Fixtures\Augmenter\PathItemSharedParameterController::class));

        $pathItems = array_values(array_filter($spec->pathItems, fn (OA\PathItem $pi): bool => $pi->path !== null));
        $this->assertCount(2, $pathItems);
        $this->assertNotSame($pathItems[0]->parameters[0] ?? null, $pathItems[1]->parameters[0] ?? null);
        $this->assertNotSame($pathItems[0]->parameters[0]->schema ?? null, $pathItems[1]->parameters[0]->schema ?? null);
    }

    public static function refParametersProvider(): \Generator
    {
        yield "a ref of its own keeps the ancestors' refs" => [
            Fixtures\Augmenter\PathItemRefParameterChildController::class,
            ['Trace', 'Tenant', 'Locale'],
        ];

        yield "a ref to the same name and location replaces the ancestor's" => [
            Fixtures\Augmenter\PathItemRefParameterOverrideController::class,
            ['TenantV2', 'Locale'],
        ];
    }

    /**
     * @param class-string $controller
     * @param list<string> $expected
     */
    #[DataProvider('refParametersProvider')]
    public function testRefParametersMergeByTheirComponent(string $controller, array $expected): void
    {
        $spec = $this->resolve($this->assemble(
            Fixtures\Augmenter\PathItemRefParameterComponents::class,
            Fixtures\Augmenter\PathItemRefParameterBaseController::class,
            $controller,
        ));

        $pathItem = $this->findPathItemByClass($spec, $controller);
        $this->assertInstanceOf(OA\PathItem::class, $pathItem);
        $this->assertSame(
            array_map(static fn (string $name): string => '#/components/parameters/' . $name, $expected),
            array_map(static fn (OA\Parameter $parameter): ?string => $parameter->getRefValue(), $pathItem->parameters ?? []),
        );
    }

    public function testSharedResponseNotOverriddenWhenCodeExists(): void
    {
        $spec = $this->resolve($this->assemble(Fixtures\Augmenter\PathItemSharedResponseController::class));

        $getOp = $this->findOperationByMethod($spec, 'get');
        $this->assertInstanceOf(OA\Operation::class, $getOp);

        $responses401 = array_filter($getOp->responses, fn (OA\Response $r): bool => (string) $r->response === '401');
        $this->assertCount(1, $responses401);
        $this->assertSame('Custom unauthorized', array_values($responses401)[0]->description);
    }

    public function testReusablePathItemNoPath(): void
    {
        $spec = $this->resolve($this->assemble(
            Fixtures\Augmenter\PathItemReusable::class,
            Fixtures\Augmenter\PathItemRefController::class,
        ));

        $reusable = $this->findPathItemByClass($spec, Fixtures\Augmenter\PathItemReusable::class);
        $this->assertInstanceOf(OA\PathItem::class, $reusable);
        $this->assertNull($reusable->path);
        $this->assertNotNull($reusable->parameters);
        $this->assertCount(2, $reusable->parameters);
    }

    public function testRefPathItemGetsPathFromOperations(): void
    {
        $spec = $this->resolve($this->assemble(
            Fixtures\Augmenter\PathItemReusable::class,
            Fixtures\Augmenter\PathItemRefController::class,
        ));

        $refPi = $this->findPathItemByClass($spec, Fixtures\Augmenter\PathItemRefController::class);
        $this->assertInstanceOf(OA\PathItem::class, $refPi);
        $this->assertSame(Fixtures\Augmenter\PathItemReusable::class, $refPi->ref);
    }

    public function testPrefixOnlyPathItemNoPathSet(): void
    {
        $spec = $this->resolve($this->assemble(
            Fixtures\Augmenter\PathItemBaseController::class,
            Fixtures\Augmenter\PathItemUserController::class,
        ));

        $basePathItem = $this->findPathItemByClass($spec, Fixtures\Augmenter\PathItemBaseController::class);
        $this->assertInstanceOf(OA\PathItem::class, $basePathItem);
        $this->assertNull($basePathItem->path);
    }

    public function testAPathParameterLeftUnsetIsRequired(): void
    {
        $component = new OA\Parameter(parameter: 'id', name: 'id', in: 'path');
        $nested = new OA\Parameter(name: 'slug', in: 'path');
        $spec = (new Specification())->add($component, new OA\Operation\Get(path: '/pets/{id}/{slug}', parameters: [$nested]));

        $this->resolve($spec);

        $this->assertTrue($component->required);
        $this->assertTrue($nested->required);
    }

    public function testLeavesWhatIsSetAndOtherLocationsAlone(): void
    {
        $explicit = new OA\Parameter(parameter: 'id', name: 'id', in: 'path', required: false);
        $query = new OA\Parameter(parameter: 'q', name: 'q', in: 'query');
        $ref = new OA\Parameter(in: 'path', ref: '#/components/parameters/id');
        $spec = (new Specification())->add($explicit, $query, new OA\Operation\Get(path: '/pets/{id}', parameters: [$ref]));

        $this->resolve($spec);

        $this->assertFalse($explicit->required);
        $this->assertNull($query->required);
        $this->assertNull($ref->required);
    }

    public function testANullableOrDefaultedPathParameterIsRequired(): void
    {
        $result = (new Builder())
            ->setMode(Mode::SPEC)
            ->setLogger($this->trackingLogger())
            ->addSource(new \ReflectionClass(Fixtures\Augmenter\PlainPathParameters::class))
            ->withSpecification(function (Specification $spec): void {
                $spec->add(new OA\Info(title: 'T', version: '1.0'));
            })
            ->build();

        $parameters = $result->toArray()['paths']['/pets/{id}/{slug}']['get']['parameters'];

        $this->assertSame([true, true], array_column($parameters, 'required'));
        $this->assertSame('integer', $parameters[0]['schema']['type']);
        $this->assertTrue($result->isValid());
    }

    private function resolve(Specification $spec): Specification
    {
        (new Augmenter\PathItems())($spec);

        return $spec;
    }

    private function findPathItemByClass(Specification $spec, string $class): ?OA\PathItem
    {
        foreach ($spec->pathItems as $pi) {
            $reflector = $pi->getReflector();
            if ($reflector instanceof \ReflectionClass && $reflector->getName() === $class) {
                return $pi;
            }
        }

        return null;
    }

    private function findOperationByMethod(Specification $spec, string $method): ?OA\Operation
    {
        foreach ($spec->operations as $operation) {
            if ($operation->method === $method) {
                return $operation;
            }
        }

        return null;
    }

    private function findResponse(OA\Operation $operation, string $code): ?OA\Response
    {
        foreach ($operation->responses ?? [] as $response) {
            if ((string) $response->response === $code) {
                return $response;
            }
        }

        return null;
    }
}
