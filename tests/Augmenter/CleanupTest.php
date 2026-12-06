<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Augmenter;

use OpenApi\Augmenter;
use OpenApi\Resolver;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Tests\Concerns\ExpectsLogEntries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CleanupTest extends TestCase
{
    use ExpectsLogEntries;

    public function testRemovesUnreferencedSchema(): void
    {
        $spec = new Specification();

        $usedSchema = new OA\Schema(schema: 'Used');
        $unusedSchema = new OA\Schema(schema: 'Unused');
        $spec->schemas = [$usedSchema, $unusedSchema];

        $operation = new OA\Operation(path: '/test', method: 'get');
        $response = new OA\Response(response: 200, description: 'OK', content: [
            new OA\MediaType(mediaType: 'application/json', schema: new OA\Schema(ref: '#/components/schemas/Used')),
        ]);
        $operation->responses = [$response];
        $spec->operations[] = $operation;

        (new Augmenter\Cleanup())($spec);

        $this->assertCount(1, $spec->schemas);
        $this->assertSame('Used', $spec->schemas[0]->schema);
    }

    public function testKeepsAComponentMarkedToBeKept(): void
    {
        $kept = (new OA\Schema(properties: [
            new OA\Property(property: 'child', schema: new OA\Schema(ref: '#/components/schemas/Child')),
        ], component: 'Kept'))->setMeta(Augmenter\Cleanup::class, false);
        $child = new OA\Schema(component: 'Child');
        $marked = (new OA\Schema(component: 'Marked'))->setMeta(Augmenter\Cleanup::class, true);
        $spec = (new Specification())->add($kept, $child, $marked, new OA\Schema(component: 'Unused'));

        (new Augmenter\Cleanup())($spec);

        $this->assertSame(['Kept', 'Child'], array_map(static fn (OA\Schema $schema): ?string => $schema->component, $spec->schemas));
    }

    public function testTheMetaKeyIsConfigurable(): void
    {
        $kept = (new OA\Schema(component: 'Kept'))->setMeta('host.keep', false);
        $default = (new OA\Schema(component: 'Default'))->setMeta(Augmenter\Cleanup::class, false);
        $spec = (new Specification())->add($kept, $default);

        (new Augmenter\Cleanup())->setMetaKey('host.keep')($spec);

        $this->assertSame([$kept], $spec->schemas);
    }

    public function testKeepsReferencedSchemaInProperty(): void
    {
        $spec = new Specification();

        $childSchema = new OA\Schema(schema: 'Child');
        $parentSchema = new OA\Schema(schema: 'Parent', properties: [
            new OA\Property(property: 'child', schema: new OA\Schema(ref: '#/components/schemas/Child')),
        ]);
        $spec->schemas = [$childSchema, $parentSchema];

        $operation = new OA\Operation(path: '/test', method: 'get');
        $response = new OA\Response(response: 200, description: 'OK', content: [
            new OA\MediaType(mediaType: 'application/json', schema: new OA\Schema(ref: '#/components/schemas/Parent')),
        ]);
        $operation->responses = [$response];
        $spec->operations[] = $operation;

        (new Augmenter\Cleanup())($spec);

        $this->assertCount(2, $spec->schemas);
    }

    public function testRemovesNestedDependencies(): void
    {
        $spec = new Specification();

        $deepSchema = new OA\Schema(schema: 'Deep');
        $middleSchema = new OA\Schema(schema: 'Middle', properties: [
            new OA\Property(property: 'deep', schema: new OA\Schema(ref: '#/components/schemas/Deep')),
        ]);
        $usedSchema = new OA\Schema(schema: 'Used');
        $spec->schemas = [$deepSchema, $middleSchema, $usedSchema];

        $operation = new OA\Operation(path: '/test', method: 'get');
        $response = new OA\Response(response: 200, description: 'OK', content: [
            new OA\MediaType(mediaType: 'application/json', schema: new OA\Schema(ref: '#/components/schemas/Used')),
        ]);
        $operation->responses = [$response];
        $spec->operations[] = $operation;

        (new Augmenter\Cleanup())($spec);

        $this->assertCount(1, $spec->schemas);
        $this->assertSame('Used', $spec->schemas[0]->schema);
    }

    public function testDisabledDoesNothing(): void
    {
        $spec = new Specification();
        $spec->schemas = [new OA\Schema(schema: 'Orphan')];

        $augmenter = new Augmenter\Cleanup(enabled: false);
        $augmenter($spec);

        $this->assertCount(1, $spec->schemas);
    }

    /**
     * The resolver asks for components ahead of knowing whether the document uses them, so one it
     * added that nothing references is removed without being counted in the summary.
     */
    public function testRemovesWhatOnlyTheResolverAddedWithoutReportingIt(): void
    {
        $found = (new OA\Schema(component: 'Found'))->setMeta(Resolver::class, true);
        $spec = (new Specification())->add(new OA\Schema(component: 'Orphan'), $found);

        $this->expectLogEntry('1 unreferenced component removed; set cleanup.enabled to false to keep it', 'notice');
        $this->expectLogEntry('OA\Schema(component: "Orphan") is unreferenced, removed', 'debug');
        $this->expectLogEntry('OA\Schema(component: "Found") is unreferenced, removed; only the resolver asked for it', 'debug');

        $cleanup = new Augmenter\Cleanup();
        $cleanup->setLogger($this->trackingLogger());
        $cleanup($spec);

        $this->assertSame([], $spec->schemas);
    }

    public function testRemovesWhatOnlyTheResolverAddedWhenDisabled(): void
    {
        $orphan = new OA\Schema(properties: [
            new OA\Property(property: 'found', schema: new OA\Schema(ref: '#/components/schemas/Found')),
        ], component: 'Orphan');
        $found = (new OA\Schema(component: 'Found'))->setMeta(Resolver::class, true);
        $lost = (new OA\Schema(component: 'Lost'))->setMeta(Resolver::class, true);
        $spec = (new Specification())->add($orphan, $found, $lost);

        (new Augmenter\Cleanup(enabled: false))($spec);

        // what a kept component references is kept with it
        $this->assertSame(['Orphan', 'Found'], array_map(static fn (OA\Schema $schema): ?string => $schema->component, $spec->schemas));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function enabledSettings(): iterable
    {
        yield 'enabled' => [true];
        yield 'disabled' => [false];
    }

    /**
     * What the resolver added is referenced only once something else reaches it, so a cycle among
     * such components does not keep itself.
     */
    #[DataProvider('enabledSettings')]
    public function testRemovesACycleOnlyTheResolverAdded(bool $enabled): void
    {
        $spec = (new Specification())->add(
            $this->found('Order', 'Customer'),
            $this->found('Customer', 'Order'),
            $this->found('Node', 'Node'),
        );

        (new Augmenter\Cleanup(enabled: $enabled))($spec);

        $this->assertSame([], $spec->schemas);
    }

    #[DataProvider('enabledSettings')]
    public function testKeepsWhatTheResolverAddedReachedThroughOthersLikeIt(bool $enabled): void
    {
        $root = new OA\Schema(properties: [
            new OA\Property(property: 'order', schema: new OA\Schema(ref: '#/components/schemas/Order')),
        ], component: 'Root');
        $operation = new OA\Operation(path: '/root', method: 'get', responses: [
            new OA\Response(response: 200, description: 'OK', content: [
                new OA\MediaType(mediaType: 'application/json', schema: new OA\Schema(ref: '#/components/schemas/Root')),
            ]),
        ]);
        $spec = (new Specification())->add(
            $root,
            $this->found('Order', 'Customer'),
            $this->found('Customer', 'Order'),
            $this->found('Address', null),
            $this->found('Node', 'Node'),
        );
        $spec->operations[] = $operation;

        (new Augmenter\Cleanup(enabled: $enabled))($spec);

        $this->assertSame(['Root', 'Order', 'Customer'], array_map(static fn (OA\Schema $schema): ?string => $schema->component, $spec->schemas));
    }

    #[DataProvider('enabledSettings')]
    public function testACycleTheResolverAddedGoesWithTheComponentReferencingIt(bool $enabled): void
    {
        $orphan = new OA\Schema(properties: [
            new OA\Property(property: 'order', schema: new OA\Schema(ref: '#/components/schemas/Order')),
        ], component: 'Orphan');
        $spec = (new Specification())->add($orphan, $this->found('Order', 'Customer'), $this->found('Customer', 'Order'));

        (new Augmenter\Cleanup(enabled: $enabled))($spec);

        // with removal disabled the orphan stays, and so does what it references
        $this->assertSame($enabled ? [] : ['Orphan', 'Order', 'Customer'], array_map(static fn (OA\Schema $schema): ?string => $schema->component, $spec->schemas));
    }

    public function testKeepsWhatTheResolverAddedWhenMarkedToBeKept(): void
    {
        $found = (new OA\Schema(component: 'Found'))
            ->setMeta(Resolver::class, true)
            ->setMeta(Augmenter\Cleanup::class, false);
        $spec = (new Specification())->add($found);

        (new Augmenter\Cleanup())($spec);

        $this->assertSame([$found], $spec->schemas);
    }

    public function testKeepsSchemaReferencedViaAllOf(): void
    {
        $spec = new Specification();

        $baseSchema = new OA\Schema(schema: 'Base');
        $compositeSchema = new OA\Schema(schema: 'Composite', allOf: [
            new OA\Schema(ref: '#/components/schemas/Base'),
        ]);
        $spec->schemas = [$baseSchema, $compositeSchema];

        $operation = new OA\Operation(path: '/test', method: 'get');
        $response = new OA\Response(response: 200, description: 'OK', content: [
            new OA\MediaType(mediaType: 'application/json', schema: new OA\Schema(ref: '#/components/schemas/Composite')),
        ]);
        $operation->responses = [$response];
        $spec->operations[] = $operation;

        (new Augmenter\Cleanup())($spec);

        $this->assertCount(2, $spec->schemas);
    }

    public function testKeepsSchemaReferencedViaDiscriminatorMapping(): void
    {
        $spec = new Specification();

        $catSchema = new OA\Schema(schema: 'Cat');
        $dogSchema = new OA\Schema(schema: 'Dog');
        $petSchema = new OA\Schema(schema: 'Pet', discriminator: new OA\Discriminator(propertyName: 'type', mapping: [
            'cat' => '#/components/schemas/Cat',
            'dog' => '#/components/schemas/Dog',
        ]));
        $spec->schemas = [$catSchema, $dogSchema, $petSchema];

        $operation = new OA\Operation(path: '/pets', method: 'get');
        $response = new OA\Response(response: 200, description: 'OK', content: [
            new OA\MediaType(mediaType: 'application/json', schema: new OA\Schema(ref: '#/components/schemas/Pet')),
        ]);
        $operation->responses = [$response];
        $spec->operations[] = $operation;

        (new Augmenter\Cleanup())($spec);

        $this->assertCount(3, $spec->schemas);
    }

    public function testRemovesUnusedResponse(): void
    {
        $spec = new Specification();

        $spec->responses = [
            new OA\Response(response: 'NotFound', description: 'Not found'),
        ];

        $operation = new OA\Operation(path: '/test', method: 'get');
        $operation->responses = [new OA\Response(response: 200, description: 'OK')];
        $spec->operations[] = $operation;

        (new Augmenter\Cleanup())($spec);

        $this->assertCount(0, $spec->responses);
    }

    public function testKeepsSecuritySchemeReferencedByOperation(): void
    {
        $spec = new Specification();

        $scheme = new OA\Security\Scheme(securityScheme: 'bearerAuth', type: 'http');
        $unusedScheme = new OA\Security\Scheme(securityScheme: 'unused', type: 'http');
        $spec->securitySchemes = [$scheme, $unusedScheme];

        $operation = new OA\Operation(path: '/test', method: 'get');
        $operation->security = [new OA\Security\Requirement(scheme: 'bearerAuth')];
        $operation->responses = [new OA\Response(response: 200, description: 'OK')];
        $spec->operations[] = $operation;

        (new Augmenter\Cleanup())($spec);

        $this->assertCount(1, $spec->securitySchemes);
        $this->assertSame('bearerAuth', $spec->securitySchemes[0]->securityScheme);
    }

    public function testKeepsSecuritySchemeReferencedGlobally(): void
    {
        $spec = new Specification();

        $scheme = new OA\Security\Scheme(securityScheme: 'apiKey', type: 'apiKey');
        $spec->securitySchemes = [$scheme];
        $spec->openapi->security = [new OA\Security\Requirement(scheme: 'apiKey')];

        $operation = new OA\Operation(path: '/test', method: 'get');
        $operation->responses = [new OA\Response(response: 200, description: 'OK')];
        $spec->operations[] = $operation;

        (new Augmenter\Cleanup())($spec);

        $this->assertCount(1, $spec->securitySchemes);
    }

    public function testReportsAResponseComponentNamedAfterAStatusCode(): void
    {
        $spec = new Specification();
        $spec->responses = [new OA\Response(response: 200, description: 'OK')];

        $this->expectLogEntry('OA\Response(response: 200) is a component named after a status code', 'warning');
        $this->allowLogEntry('unreferenced');

        $cleanup = new Augmenter\Cleanup();
        $cleanup->setLogger($this->trackingLogger());
        $cleanup($spec);

        $this->assertSame([], $spec->responses);
    }

    public function testReportsARangeAndDefaultTheSameWay(): void
    {
        $spec = new Specification();
        $spec->responses = [
            new OA\Response(response: '2XX', description: 'OK'),
            new OA\Response(response: 'default', description: 'fallback'),
        ];

        $this->expectLogEntry('OA\Response(response: "2XX") is a component named after a status code', 'warning');
        $this->expectLogEntry('OA\Response(response: "default") is a component named after a status code', 'warning');
        $this->allowLogEntry('unreferenced');

        $cleanup = new Augmenter\Cleanup();
        $cleanup->setLogger($this->trackingLogger());
        $cleanup($spec);

        $this->assertSame([], $spec->responses);
    }

    /**
     * An unreferenced reusable response is ordinary — a library may declare more than any
     * one document uses — so it is only counted in the summary, not warned about, unless the
     * key looks like a status code.
     */
    public function testReportsAnUnreferencedNamedResponseOnlyInTheSummary(): void
    {
        $spec = new Specification();
        $spec->responses = [new OA\Response(response: 'NotFound', description: 'nope')];

        $this->expectLogEntry('1 unreferenced component removed; set cleanup.enabled to false to keep it', 'notice');
        $this->expectLogEntry('OA\Response(response: "NotFound") is unreferenced, removed', 'debug');

        $cleanup = new Augmenter\Cleanup();
        $cleanup->setLogger($this->trackingLogger());
        $cleanup($spec);

        $this->assertSame([], $spec->responses);
    }

    public function testKeepsAndDoesNotReportAReferencedStatusCodeKey(): void
    {
        $spec = new Specification();
        $spec->responses = [new OA\Response(response: 200, description: 'OK')];

        $operation = new OA\Operation(path: '/test', method: 'get');
        $operation->responses = [new OA\Response(response: 404, ref: '#/components/responses/200')];
        $spec->operations[] = $operation;

        $cleanup = new Augmenter\Cleanup();
        $cleanup->setLogger($this->trackingLogger());
        $cleanup($spec);

        $this->assertCount(1, $spec->responses);
    }

    /**
     * Removal cascades over several passes; the summary counts every pass, once.
     */
    public function testReportsACascadingRemovalOnce(): void
    {
        $spec = new Specification();
        $spec->schemas = [
            new OA\Schema(schema: 'Deep'),
            new OA\Schema(schema: 'Middle', properties: [
                new OA\Property(property: 'deep', schema: new OA\Schema(ref: '#/components/schemas/Deep')),
            ]),
        ];

        $this->expectLogEntry('2 unreferenced components removed; set cleanup.enabled to false to keep them', 'notice');
        $this->expectLogEntry('OA\Schema(component: "Middle") is unreferenced, removed', 'debug');
        $this->expectLogEntry('OA\Schema(component: "Deep") is unreferenced, removed', 'debug');

        $cleanup = new Augmenter\Cleanup();
        $cleanup->setLogger($this->trackingLogger());
        $cleanup($spec);

        $this->assertSame([], $spec->schemas);
    }

    /**
     * A schema the resolver added, referencing the component `$references` names, if any.
     */
    private function found(string $component, ?string $references): OA\Schema
    {
        $properties = $references !== null
            ? [new OA\Property(property: 'link', schema: new OA\Schema(ref: '#/components/schemas/' . $references))]
            : null;

        return (new OA\Schema(properties: $properties, component: $component))->setMeta(Resolver::class, true);
    }
}
