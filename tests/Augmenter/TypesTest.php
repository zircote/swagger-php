<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Augmenter;

use OpenApi\Augmenter;
use OpenApi\Builder;
use OpenApi\HybridBridge;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Specification\ComponentKey;
use OpenApi\Tests\Concerns\AssemblesSpecification;
use OpenApi\Tests\Concerns\ExpectsLogEntries;
use OpenApi\Tests\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TypesTest extends TestCase
{
    use AssemblesSpecification;
    use ExpectsLogEntries;

    public function testInfersPropertyTypes(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\TypeSchema::class);

        (new Augmenter\Types())($spec);

        $schema = $spec->schemas[0];
        $this->assertSame('TypeSchema', $schema->component);

        $props = [];
        foreach ($schema->properties as $property) {
            $props[$property->property] = $property->schema;
        }

        $this->assertSame('integer', $props['id']->type);
        $this->assertSame('string', $props['name']->type);
        $this->assertSame('number', $props['score']->type);
        $this->assertTrue($props['score']->nullable);
        $this->assertSame('boolean', $props['active']->type);
        $this->assertSame('array', $props['tags']->type);
        $this->assertInstanceOf(OA\Schema::class, $props['tags']->items);
        $this->assertSame('string', $props['tags']->items->type);
    }

    public function testInfersDateTimeForASubclass(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\DateTimeSubclass::class);

        (new Augmenter\Types())($spec);

        $props = [];
        foreach ($spec->schemas[0]->properties as $property) {
            $props[$property->property] = $property->schema;
        }

        foreach (['created', 'deleted', 'updated'] as $name) {
            $this->assertSame('string', $props[$name]->type, $name);
            $this->assertSame('date-time', $props[$name]->format, $name);
        }
        $this->assertTrue($props['deleted']->nullable);
        $this->assertSame('array', $props['history']->type);
        $items = $props['history']->items;
        $this->assertInstanceOf(OA\Schema::class, $items);
        $this->assertSame('string', $items->type);
        $this->assertSame('date-time', $items->format);
    }

    public function testAStringThatRulesOutEmptyGetsAMinimumLength(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\StringPseudoTypes::class);

        (new Augmenter\Types())($spec);

        $props = [];
        foreach ($spec->schemas[0]->properties as $property) {
            $props[$property->property] = $property->schema;
        }

        $this->assertSame(1, $props['name']->minLength);
        $this->assertSame(1, $props['code']->minLength);
        $this->assertTrue($props['code']->nullable);
        $this->assertNull($props['amount']->minLength);
        $this->assertInstanceOf(OA\Schema::class, $props['tags']->items);
        $this->assertSame(1, $props['tags']->items->minLength);
        $this->assertSame([null, 1], array_map(static fn (OA\Schema $member): ?int => $member->minLength, $props['key']->oneOf ?? []));
        $this->assertSame(0, $props['note']->minLength);
    }

    public function testFillsTheItemsAnAttributeGivesWithoutAType(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\AttributeItems::class);

        (new Augmenter\Types())($spec);

        $props = [];
        foreach ($spec->schemas[0]->properties as $property) {
            $props[$property->property] = $property->schema;
        }

        $items = static fn (string $name): OA\Schema => $props[$name]->items instanceof OA\Schema ? $props[$name]->items : throw new \LogicException($name);

        $this->assertSame(['integer', 1], [$items('empty')->type, $items('empty')->minimum]);
        $this->assertSame(['integer', 'An id'], [$items('described')->type, $items('described')->description]);
        $this->assertSame('string', $items('typed')->type);
        $this->assertNull($items('referenced')->type);
        $this->assertSame('array', $items('nested')->type);
        $this->assertInstanceOf(OA\Schema::class, $items('nested')->items);
        $this->assertSame('integer', $items('nested')->items->type);
        $this->assertInstanceOf(OA\Schema::class, $props['map']->additionalProperties);
        $this->assertSame(['integer', 1], [$props['map']->additionalProperties->type, $props['map']->additionalProperties->minimum]);
        $this->assertFalse($props['closed']->additionalProperties);
        $this->assertSame(['integer', 1], [$items('shortcut')->type, $items('shortcut')->minimum]);
        $this->assertSame('A count', $props['shortcut']->description);
        $this->assertSame(['integer', false], [$items('notNull')->type, $items('notNull')->nullable]);
    }

    public function testFillsTheItemsAParameterSchemaGivesWithoutAType(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\AttributeItemsController::class);

        (new Augmenter\Types())($spec);

        $schema = $spec->operations[0]->parameters[0]->schema;
        $this->assertInstanceOf(OA\Schema::class, $schema?->items);
        $this->assertSame(['integer', 1], [$schema->items->type, $schema->items->minimum]);
    }

    /**
     * @return iterable<string, array{Builder\Mode}>
     */
    public static function modesProvider(): iterable
    {
        yield 'spec' => [Builder\Mode::SPEC];
        yield 'hybrid' => [Builder\Mode::HYBRID];
    }

    #[DataProvider('modesProvider')]
    public function testWarnsForAClassWithNoSchema(Builder\Mode $mode): void
    {
        $holder = Fixtures\Augmenter\UndescribedClasses::class;
        $money = Fixtures\Augmenter\Money::class;
        $this->expectLogEntry("Type \"{$money}\" matches no schema, omitted in {$holder}::\$price", 'error');
        $this->expectLogEntry('Type "' . Fixtures\Augmenter\Labelled::class . "\" matches no schema, omitted in {$holder}::\$label", 'error');
        $this->expectLogEntry("Type \"{$money}\" matches no schema, omitted in {$holder}::\$history", 'error');
        $this->expectLogEntry("Type \"{$money}\" matches no schema, omitted with the rest of its union in {$holder}::\$amount", 'error');
        $this->allowLogEntry('Document is missing info');

        $properties = (new Builder())
            ->setMode($mode)
            ->setLogger($this->trackingLogger())
            ->withAugmenters(static fn ($augmenters) => $augmenters->configure(['cleanup.enabled=false']))
            ->addSource([new \ReflectionClass($holder), new \ReflectionClass(Fixtures\Augmenter\RefTarget::class)])
            ->build()
            ->toArray()['components']['schemas']['UndescribedClasses']['properties'];

        // a component and an enum are referenced, and say nothing
        $this->assertSame('#/components/schemas/RefTarget', $properties['target']['$ref']);
        $this->assertSame('#/components/schemas/BackedStringEnum', $properties['status']['$ref']);
        // a union with an unmatched member matches anything, so none of its members are kept
        $this->assertEquals(new \stdClass(), $properties['amount']);
    }

    /**
     * @return iterable<string, array{Builder\Mode, class-string, string}>
     */
    public static function collectionClassesProvider(): iterable
    {
        yield 'spec' => [Builder\Mode::SPEC, Fixtures\Augmenter\CollectionClasses::class, 'Collection'];
        yield 'hybrid' => [Builder\Mode::HYBRID, Fixtures\Augmenter\CollectionClasses::class, 'Collection'];
        yield 'classic' => [Builder\Mode::CLASSIC, Fixtures\Augmenter\ClassicCollectionClasses::class, 'ClassicCollection'];
        yield 'hybrid, classic attributes' => [Builder\Mode::HYBRID, Fixtures\Augmenter\ClassicCollectionClasses::class, 'ClassicCollection'];
    }

    /**
     * A class that is a collection, such as one implementing `ArrayAccess` as a Laravel resource does,
     * is referenced where it is a component, and is a collection of anything otherwise.
     *
     * @param class-string $holder
     */
    #[DataProvider('collectionClassesProvider')]
    public function testACollectionClassIsItsComponentWhereItHasOne(Builder\Mode $mode, string $holder, string $prefix): void
    {
        $this->allowLogEntry('Analysing source', 'Document is missing info', 'Required @OA\\Info() not found', 'Required @OA\\PathItem() not found');

        $file = (string) (new \ReflectionClass($holder))->getFileName();
        $document = (new Builder())
            ->setMode($mode)
            ->setLogger($this->trackingLogger())
            ->withAugmenters(static fn ($augmenters) => $augmenters->configure(['cleanup.enabled=false']))
            ->addSource($file)
            ->build()
            ->toArray();

        $item = ['$ref' => "#/components/schemas/{$prefix}Item"];
        $anything = $mode === Builder\Mode::CLASSIC ? [] : new \stdClass();
        $null = $mode === Builder\Mode::CLASSIC ? ['type' => 'object', 'nullable' => true, 'enum' => [null]] : ['type' => 'null'];
        $properties = $document['components']['schemas']["{$prefix}Classes"]['properties'];

        $this->assertEquals(['type' => 'array', 'items' => $item], array_diff_key($properties['brackets'], ['default' => true]));
        $this->assertEquals(['type' => 'array', 'items' => $item], array_diff_key($properties['list'], ['default' => true]));
        $this->assertEquals($item, $properties['one']);
        $this->assertEquals(['oneOf' => [$item, $null]], $properties['maybe']);
        // nothing describes the bag, so it stays the collection it is, and nothing is said
        $this->assertEquals(['type' => 'array', 'items' => $anything], $properties['bag']);
        $this->assertEquals($mode === Builder\Mode::CLASSIC ? ['type' => 'array', 'items' => $anything, 'nullable' => true] : ['type' => ['array', 'null'], 'items' => $anything], $properties['maybeBag']);
        $this->assertEquals(['type' => 'object', 'additionalProperties' => $item], $properties['typed']);
        $this->assertEquals(['oneOf' => [['type' => 'integer'], ['type' => 'array', 'items' => $anything]]], $properties['either']);
    }

    /**
     * A request body typed with a collection class in its docblock is that class, as one with the
     * class as its native type is, and is reported where the class is no request body.
     */
    #[DataProvider('modesProvider')]
    public function testARequestBodyTypedWithACollectionClassIsReported(Builder\Mode $mode): void
    {
        $controller = Fixtures\Augmenter\CollectionRequests::class;
        $this->expectLogEntry('Request body "' . Fixtures\Augmenter\CollectionBag::class . "\" matches no request body, left empty in {$controller}::store() \$request", 'error');
        $this->allowLogEntry('Analysing source', 'Document is missing info', 'Required @OA\\Info() not found');

        $document = (new Builder())
            ->setMode($mode)
            ->setLogger($this->trackingLogger())
            ->withAugmenters(static fn ($augmenters) => $augmenters->configure(['cleanup.enabled=false']))
            ->addSource((string) (new \ReflectionClass($controller))->getFileName())
            ->build()
            ->toArray();

        $this->assertArrayNotHasKey('$ref', (array) $document['paths']['/collections']['post']['requestBody']);
    }

    public function testAnExplicitTypeDropsThePhpTypesNull(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\ExplicitTypeNullability::class);

        (new Augmenter\Shortcuts())($spec);
        (new Augmenter\Types())($spec);

        $nullable = [];
        foreach ($spec->schemas[0]->properties as $property) {
            $nullable[$property->property] = $property->schema->nullable;
        }

        $this->assertSame([
            'explicit' => null,
            'explicitWithNull' => null,
            'explicitNullable' => true,
            'inferred' => true,
            'impliedByItems' => true,
            'itemsShortcut' => true,
        ], $nullable);
        $this->assertSame(['object', 'null'], $spec->schemas[0]->properties[1]->schema->type);
    }

    public function testAPropertyTypedInCodeIsTypedAsAMemberIs(): void
    {
        $holder = Fixtures\Augmenter\UndescribedClasses::class;
        $money = Fixtures\Augmenter\Money::class;
        $this->expectLogEntry("Type \"{$money}\" matches no schema, omitted in {$holder}", 'error');

        $property = static fn (string $name, string $type, ?OA\Schema $schema = null): OA\Property => (new OA\Property(property: $name, schema: $schema))
            ->setTypeExpression($type)
            ->setReflector(new \ReflectionClass($holder));

        $schemas = (new Builder())
            ->setMode(Builder\Mode::SPEC)
            ->setLogger($this->trackingLogger())
            ->withAugmenters(static fn ($augmenters) => $augmenters->configure(['cleanup.enabled=false']))
            ->withSpecification(fn (Specification $specification): Specification => $specification
                ->add(new OA\Info(title: 'Typed', version: '1.0.0'))
                ->add(new OA\Schema(
                    properties: [
                    $property('id', 'int|null'),
                    $property('tags', 'list<string>'),
                    // short names resolve in the namespace of the reflector's class
                    $property('target', 'RefTarget'),
                    $property('status', 'BackedStringEnum'),
                    $property('price', 'Money'),
                    $property('declared', 'int', new OA\Schema(ref: '#/components/schemas/Tagged')),
                ],
                    component: 'Tagged'
                )))
            ->build()
            ->toArray()['components']['schemas'];

        $properties = $schemas['Tagged']['properties'];
        $this->assertSame(['type' => ['integer', 'null']], $properties['id']);
        $this->assertSame(['type' => 'array', 'items' => ['type' => 'string']], $properties['tags']);
        // a class the type names is resolved, and an enum is made a component, as for a member
        $this->assertSame('#/components/schemas/RefTarget', $properties['target']['$ref']);
        $this->assertSame('#/components/schemas/BackedStringEnum', $properties['status']['$ref']);
        $this->assertArrayHasKey('BackedStringEnum', $schemas);
        $this->assertSame('#/components/schemas/Tagged', $properties['declared']['$ref'], 'a reference is kept');
    }

    public function testAPropertyTypedInCodeWithATypeTheResolverFailsOnIsReportedOnceByName(): void
    {
        $holder = Fixtures\Augmenter\UndescribedClasses::class;
        // each read once by the resolver, by Types and by ImpliedSchemas, and reported once, with or without a reflector
        $this->expectLogEntry('OA\\Property(property: "broken") has an unsupported type "array<", ignored', 'warning');
        $this->expectLogEntry('OA\\Property(property: "unscoped") has an unsupported type "list<", ignored', 'warning');

        $properties = (new Builder())
            ->setMode(Builder\Mode::SPEC)
            ->setLogger($this->trackingLogger())
            ->withAugmenters(static fn ($augmenters) => $augmenters->configure(['cleanup.enabled=false']))
            ->withSpecification(fn (Specification $specification): Specification => $specification
                ->add(new OA\Info(title: 'Typed', version: '1.0.0'))
                ->add(new OA\Schema(
                    properties: [
                        (new OA\Property(property: 'broken'))->setTypeExpression('array<')->setReflector(new \ReflectionClass($holder)),
                        (new OA\Property(property: 'unscoped'))->setTypeExpression('list<'),
                    ],
                    component: 'Tagged'
                )))
            ->build()
            ->toArray()['components']['schemas']['Tagged']['properties'];

        $this->assertEquals(new \stdClass(), $properties['broken']);
        $this->assertEquals(new \stdClass(), $properties['unscoped']);
    }

    public function testAPropertyTypedInCodeInAGenericCopyHasTheTemplatesBound(): void
    {
        $envelope = Fixtures\Generics\Envelope::class;
        $customer = Fixtures\Generics\Customer::class;

        $copy = new OA\Schema(
            properties: [
                (new OA\Property(property: 'item'))->setTypeExpression('T')->setReflector(new \ReflectionClass($envelope)),
                (new OA\Property(property: 'items'))->setTypeExpression('list<T>')->setReflector(new \ReflectionClass($envelope)),
            ],
            component: 'EnvelopeOfCustomer'
        );
        $copy->setComponentKey(new ComponentKey($envelope, typeArguments: [$customer]));

        $properties = (new Builder())
            ->setMode(Builder\Mode::SPEC)
            ->setLogger($this->trackingLogger())
            ->withAugmenters(static fn ($augmenters) => $augmenters->configure(['cleanup.enabled=false']))
            ->withSpecification(fn (Specification $specification): Specification => $specification
                ->add(new OA\Info(title: 'Typed', version: '1.0.0'))
                ->add($copy))
            ->build()
            ->toArray()['components']['schemas']['EnvelopeOfCustomer']['properties'];

        $this->assertSame('#/components/schemas/Customer', $properties['item']['$ref']);
        $this->assertSame('#/components/schemas/Customer', $properties['items']['items']['$ref']);
    }

    public function testAResponseSchemaTypedInCodeIsTypedFromItsExpression(): void
    {
        // the method a translator types a response for, whose class the names resolve in
        $method = new \ReflectionMethod(Fixtures\Augmenter\ReturnTypes::class, 'customers');
        $schema = static fn (string $type): OA\Schema => (new OA\Schema())
            ->setTypeExpression($type)
            ->setReflector($method);

        $document = (new Builder())
            ->setMode(Builder\Mode::SPEC)
            ->setLogger($this->trackingLogger())
            ->withAugmenters(static fn ($augmenters) => $augmenters->configure(['cleanup.enabled=false']))
            ->withSpecification(fn (Specification $specification): Specification => $specification
                ->add(new OA\Info(title: 'Typed', version: '1.0.0'))
                ->add(new OA\Operation(path: '/targets', method: 'get', responses: [
                    new OA\Response(response: 200, description: 'The targets', content: new OA\MediaType(mediaType: 'application/json', schema: $schema('list<RefTarget>'))),
                    new OA\Response(response: 201, description: 'The target', content: new OA\MediaType(mediaType: 'application/json', schema: $schema('?RefTarget'))),
                    new OA\Response(response: 202, description: 'The status', content: new OA\MediaType(mediaType: 'application/json', schema: $schema('BackedStringEnum'))),
                ])))
            ->build()
            ->toArray();

        $responses = $document['paths']['/targets']['get']['responses'];
        // a class the type names is resolved, and an enum is made a component, as for a property
        $this->assertSame(['type' => 'array', 'items' => ['$ref' => '#/components/schemas/RefTarget']], $responses[200]['content']['application/json']['schema']);
        $this->assertSame(['oneOf' => [['$ref' => '#/components/schemas/RefTarget'], ['type' => 'null']]], $responses[201]['content']['application/json']['schema']);
        $this->assertSame(['$ref' => '#/components/schemas/BackedStringEnum'], $responses[202]['content']['application/json']['schema']);
        $this->assertArrayHasKey('RefTarget', $document['components']['schemas']);
        $this->assertArrayHasKey('BackedStringEnum', $document['components']['schemas']);
    }

    public function testATypeExpressionsQualifiersGoOnTheReferencesToItsClassesButAnEnums(): void
    {
        $target = Fixtures\Augmenter\RefTarget::class;
        $qualifiers = ['groups' => ['read']];

        $described = new OA\Schema(properties: [new OA\Property(property: 'id', schema: new OA\Schema(type: 'integer'))], component: 'RefTargetRead');
        $described->setComponentKey(new ComponentKey($target, $qualifiers));

        $typed = (new OA\Schema())
            ->setTypeExpression('array{targets: list<RefTarget>, status: BackedStringEnum}', $qualifiers)
            ->setReflector(new \ReflectionMethod(Fixtures\Augmenter\ReturnTypes::class, 'shape'));

        $document = (new Builder())
            ->setMode(Builder\Mode::SPEC)
            ->setLogger($this->trackingLogger())
            ->withAugmenters(static fn ($augmenters) => $augmenters->configure(['cleanup.enabled=false']))
            ->withSpecification(fn (Specification $specification): Specification => $specification
                ->add(new OA\Info(title: 'Typed', version: '1.0.0'))
                ->add($described)
                ->add(new OA\Operation(path: '/targets', method: 'get', responses: [
                    new OA\Response(response: 200, description: 'The targets', content: new OA\MediaType(mediaType: 'application/json', schema: $typed)),
                ])))
            ->build()
            ->toArray();

        $properties = $document['paths']['/targets']['get']['responses'][200]['content']['application/json']['schema']['properties'];
        $this->assertSame('#/components/schemas/RefTargetRead', $properties['targets']['items']['$ref']);
        $this->assertSame('#/components/schemas/BackedStringEnum', $properties['status']['$ref']);
        // the plain class is not asked for
        $this->assertArrayNotHasKey('RefTarget', $document['components']['schemas']);
    }

    public function testAQualifiedClassWithoutADescriptionForTheQualifiersIsReportedWithThem(): void
    {
        $target = Fixtures\Augmenter\RefTarget::class;
        $this->expectLogEntry('Type "' . $target . '{"groups":["read"]}" matches no schema, omitted; none has these qualifiers', 'error');

        $schema = (new Builder())
            ->setMode(Builder\Mode::SPEC)
            ->setLogger($this->trackingLogger())
            ->withAugmenters(static fn ($augmenters) => $augmenters->configure(['cleanup.enabled=false']))
            ->withSpecification(fn (Specification $specification): Specification => $specification
                ->add(new OA\Info(title: 'Typed', version: '1.0.0'))
                ->add(new OA\Operation(path: '/target', method: 'get', responses: [
                    new OA\Response(response: 200, description: 'The target', content: new OA\MediaType(
                        mediaType: 'application/json',
                        schema: (new OA\Schema())->setTypeExpression('\\' . $target, ['groups' => ['read']]),
                    )),
                ])))
            ->build()
            ->toArray()['paths']['/target']['get']['responses'][200]['content']['application/json']['schema'];

        $this->assertEquals(new \stdClass(), $schema);
    }

    /**
     * @return iterable<string, array{OA\Schema, array<string, mixed>}>
     */
    public static function ownTypeProvider(): iterable
    {
        yield 'type' => [new OA\Schema(type: 'object'), ['type' => 'object']];
        yield 'properties' => [
            new OA\Schema(properties: [new OA\Property(property: 'id', schema: new OA\Schema(type: 'integer'))]),
            ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
        ];
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[DataProvider('ownTypeProvider')]
    public function testASchemaWithATypeOfItsOwnKeepsItAndReportsItsTypeExpressionIgnored(OA\Schema $schema, array $expected): void
    {
        $this->expectLogEntry('OA\\Schema has a type of its own, its type expression "RefTarget" is ignored', 'warning');
        // the resolver still describes the class, and nothing references it
        $this->expectLogEntry('OA\\Schema(component: "RefTarget") is unreferenced, removed', 'debug');

        $response = (new Builder())
            ->setMode(Builder\Mode::SPEC)
            ->setLogger($this->trackingLogger())
            ->withSpecification(fn (Specification $specification): Specification => $specification
                ->add(new OA\Info(title: 'Typed', version: '1.0.0'))
                ->add(new OA\Operation(path: '/target', method: 'get', responses: [
                    new OA\Response(response: 200, description: 'The target', content: new OA\MediaType(
                        mediaType: 'application/json',
                        schema: $schema->setTypeExpression('RefTarget')->setReflector(new \ReflectionMethod(Fixtures\Augmenter\ReturnTypes::class, 'shape')),
                    )),
                ])))
            ->build()
            ->toArray()['paths']['/target']['get']['responses'][200]['content']['application/json']['schema'];

        $this->assertEquals($expected, json_decode(json_encode($response, JSON_THROW_ON_ERROR), true));
    }

    public function testASchemaTypedInCodeWithATypeTheResolverFailsOnIsReportedOnce(): void
    {
        $this->expectLogEntry('OA\\Schema has an unsupported type "list<", ignored', 'warning');

        $schema = (new Builder())
            ->setMode(Builder\Mode::SPEC)
            ->setLogger($this->trackingLogger())
            ->withAugmenters(static fn ($augmenters) => $augmenters->configure(['cleanup.enabled=false']))
            ->withSpecification(fn (Specification $specification): Specification => $specification
                ->add(new OA\Info(title: 'Typed', version: '1.0.0'))
                ->add(new OA\Operation(path: '/targets', method: 'get', responses: [
                    new OA\Response(response: 200, description: 'Broken', content: new OA\MediaType(mediaType: 'application/json', schema: (new OA\Schema())->setTypeExpression('list<'))),
                ])))
            ->build()
            ->toArray()['paths']['/targets']['get']['responses'][200]['content']['application/json']['schema'];

        $this->assertEquals(new \stdClass(), $schema);
    }

    public function testInfersParameterSchema(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\TypeController::class);

        (new Augmenter\Types())($spec);

        $params = $spec->operations[0]->parameters;
        $this->assertSame('integer', $params[0]->schema->type);
        $this->assertTrue($params[0]->required);

        $this->assertSame('string', $params[1]->schema->type);
        $this->assertNull($params[1]->schema->nullable);
        $this->assertFalse($params[1]->required);
    }

    public function testAParameterWithADefaultIsNotRequired(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\ParameterDefaults::class);

        (new Augmenter\Types())($spec);

        $required = [];
        foreach ($spec->operations[0]->parameters as $parameter) {
            $required[$parameter->name] = $parameter->required;
        }

        $this->assertSame(['limit' => true, 'id' => true, 'page' => false, 'sort' => true], $required);
    }

    public function testABridgedParameterKeepsClassicsRule(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\ParameterDefaults::class);
        foreach ($spec->operations[0]->parameters as $parameter) {
            $parameter->setMeta(HybridBridge::class, true);
        }

        (new Augmenter\Types())($spec);

        $this->assertTrue($spec->operations[0]->parameters[2]->required);
    }

    public function testAQuerystringParameterGetsNoSchema(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\QuerystringParameter::class);

        (new Augmenter\Types())($spec);

        $parameter = $spec->operations[0]->parameters[0];
        $this->assertSame('search', $parameter->name);
        $this->assertNull($parameter->schema);
        $this->assertTrue($parameter->required);
    }

    public function testInfersParameterName(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\TypeController::class);

        (new Augmenter\Types())($spec);

        $this->assertSame('filter', $spec->operations[0]->parameters[1]->name);
    }

    public function testSkipsExplicitSchema(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\TypeController::class);
        $spec->operations[0]->parameters[0]->schema = new OA\Schema(type: 'string');

        (new Augmenter\Types())($spec);

        $this->assertSame('string', $spec->operations[0]->parameters[0]->schema->type);
    }

    public function testResolvesRefFromObjectType(): void
    {
        $spec = $this->assemble(
            Fixtures\Augmenter\RefTarget::class,
            Fixtures\Augmenter\RefController::class,
        );

        (new Augmenter\Types())($spec);

        $schema = $spec->operations[0]->responses[0]->content[0]->schema;
        $this->assertSame(Fixtures\Augmenter\RefTarget::class, $schema->ref);
    }

    public function testAMethodSchemaTheReturnTypeSaysNothingAboutStaysAsDeclared(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\MethodSchemas::class);

        $types = new Augmenter\Types();
        $types->setLogger($this->trackingLogger());
        $types($spec);

        $schemas = [];
        foreach ($spec->schemas as $schema) {
            $schemas[$schema->component] = $schema;
        }

        foreach (['FrameworkUnion', 'PlainArray'] as $component) {
            $this->assertNull($schemas[$component]->type, $component);
            $this->assertNull($schemas[$component]->items, $component);
            $this->assertNull($schemas[$component]->oneOf, $component);
        }
    }

    public function testAnArrayShapeFillsTheDeclaredPropertiesByName(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\MethodSchemas::class);

        (new Augmenter\Types())($spec);

        $schema = array_values(array_filter($spec->schemas, static fn (OA\Schema $schema): bool => $schema->component === 'DeclaredProperties'))[0];
        $properties = [];
        foreach ($schema->properties as $property) {
            $properties[$property->property] = $property->schema;
        }

        $this->assertSame('integer', $properties['id']->type);
        $this->assertSame('string', $properties['name']->type);
        // a declared reference stays one
        $this->assertSame('#/components/schemas/RefTarget', $properties['owner']->ref);
        $this->assertNull($properties['owner']->type);
        // the shape's list, with each declared flag in place of its key's
        $this->assertSame(['owner', 'name'], $schema->required);
    }

    public function testAnArrayShapeKeepsWhatAnUntypedSchemaDeclares(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\ShapeDeclarations::class);

        (new Augmenter\Types())($spec);

        $schemas = [];
        foreach ($spec->schemas[0]->properties as $property) {
            $schemas[$property->property] = $property->schema;
        }

        $explicit = $schemas['explicitRequired'];
        $this->assertSame('object', $explicit->type);
        $this->assertSame(['j'], $explicit->required, 'an explicit list is kept');
        $this->assertEqualsCanonicalizing(['k', 'j'], array_map(static fn (OA\Property $property): ?string => $property->property, $explicit->properties));

        $declared = $schemas['declaredProperties'];
        $this->assertSame('object', $declared->type);
        $this->assertSame(['j', 'k'], array_map(static fn (OA\Property $property): ?string => $property->property, $declared->properties));
        $this->assertSame(3, $declared->properties[0]->schema->maxLength, 'a declared property keeps what its author wrote');
        $this->assertSame('string', $declared->properties[0]->schema->type);
        $this->assertSame(['k'], $declared->required);
    }

    /**
     * @return iterable<string, array{OA\Schema, string|null}>
     */
    public static function untypedSchemaProvider(): iterable
    {
        yield 'items' => [new OA\Schema(items: new OA\Schema(type: 'string')), 'array'];
        yield 'properties' => [new OA\Schema(properties: [new OA\Property(property: 'name')]), 'object'];
        yield 'patternProperties' => [new OA\Schema(patternProperties: ['^x-' => new OA\Schema(type: 'string')]), 'object'];
        // what is composed decides the type, and it may not be an object
        yield 'allOf' => [new OA\Schema(allOf: [new OA\Schema(ref: '#/components/schemas/Code'), new OA\Schema(maxLength: 3)]), null];
    }

    #[DataProvider('untypedSchemaProvider')]
    public function testInfersSchemaType(OA\Schema $schema, ?string $expected): void
    {
        $spec = new Specification();
        $spec->schemas[] = $schema;

        (new Augmenter\Types())($spec);

        $this->assertSame($expected, $schema->type);
    }
}
