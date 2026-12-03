<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests;

use OpenApi\Augmenter;
use OpenApi\Builder;
use OpenApi\Builder\Mode;
use OpenApi\Compiler\OpenApi30Compiler;
use OpenApi\Compiler\OpenApi31Compiler;
use OpenApi\Compiler\OpenApi32Compiler;
use OpenApi\Contracts\CompilerInterface;
use OpenApi\Loggers\CollectingLogger;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Undefined;
use OpenApi\Utils\Pipeline;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CompilerTest extends TestCase
{
    // --- Version support ---

    public function testSupportsVersions(): void
    {
        $c30 = new OpenApi30Compiler();
        $c31 = new OpenApi31Compiler();
        $c32 = new OpenApi32Compiler();

        $this->assertTrue($c30->supports('3.0.0'));
        $this->assertTrue($c30->supports('3.0.3'));
        $this->assertTrue($c30->supports('3.0.4'));
        $this->assertFalse($c30->supports('3.1.0'));

        $this->assertTrue($c31->supports('3.1.0'));
        $this->assertTrue($c31->supports('3.1.1'));
        $this->assertTrue($c31->supports('3.1.9'));
        $this->assertFalse($c31->supports('3.10.0'));
        $this->assertFalse($c31->supports('3.0.0'));
        $this->assertFalse($c31->supports('3.2.0'));

        $this->assertTrue($c32->supports('3.2.0'));
        $this->assertFalse($c32->supports('3.1.0'));
    }

    // --- Nullable handling ---

    /**
     * @return iterable<mixed>
     */
    public static function nullableProvider(): iterable
    {
        yield '3.0 type array with null → string type + nullable keyword' => [
            new OpenApi30Compiler(),
            new OA\Schema(schema: 'N', type: ['string', 'null']),
            ['type' => 'string', 'nullable' => true],
        ];

        yield '3.0 explicit nullable flag' => [
            new OpenApi30Compiler(),
            new OA\Schema(schema: 'N', type: 'integer', nullable: true),
            ['type' => 'integer', 'nullable' => true],
        ];

        yield '3.0 non-nullable stays clean' => [
            new OpenApi30Compiler(),
            new OA\Schema(schema: 'N', type: 'string'),
            ['type' => 'string'],
        ];

        yield '3.0 nullable $ref → null branch, no nullable beside oneOf' => [
            new OpenApi30Compiler(),
            new OA\Schema(schema: 'N', ref: '#/components/schemas/Pet', nullable: true),
            ['oneOf' => [['$ref' => '#/components/schemas/Pet'], ['type' => 'object', 'nullable' => true, 'enum' => [null]]]],
        ];

        yield '3.0 nullable oneOf → null branch' => [
            new OpenApi30Compiler(),
            new OA\Schema(schema: 'N', nullable: true, oneOf: [new OA\Schema(type: 'string'), new OA\Schema(type: 'integer')]),
            ['oneOf' => [['type' => 'string'], ['type' => 'integer'], ['type' => 'object', 'nullable' => true, 'enum' => [null]]]],
        ];

        yield '3.0 nullable anyOf → null branch' => [
            new OpenApi30Compiler(),
            new OA\Schema(schema: 'N', nullable: true, anyOf: [new OA\Schema(type: 'string'), new OA\Schema(type: 'integer')]),
            ['anyOf' => [['type' => 'string'], ['type' => 'integer'], ['type' => 'object', 'nullable' => true, 'enum' => [null]]]],
        ];

        yield '3.0 nullable without a type is dropped' => [
            new OpenApi30Compiler(),
            new OA\Schema(schema: 'N', description: 'anything', nullable: true),
            ['description' => 'anything'],
        ];

        yield '3.0 nullable allOf is left as it is' => [
            new OpenApi30Compiler(),
            new OA\Schema(schema: 'N', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/Pet')]),
            ['allOf' => [['$ref' => '#/components/schemas/Pet']], 'nullable' => true],
        ];

        yield '3.1 nullable flag → type array' => [
            new OpenApi31Compiler(),
            new OA\Schema(schema: 'N', type: 'string', nullable: true),
            ['type' => ['string', 'null']],
        ];

        yield '3.1 type array passthrough' => [
            new OpenApi31Compiler(),
            new OA\Schema(schema: 'N', type: ['string', 'null']),
            ['type' => ['string', 'null']],
        ];

        yield '3.1 non-nullable stays clean' => [
            new OpenApi31Compiler(),
            new OA\Schema(schema: 'N', type: 'string'),
            ['type' => 'string'],
        ];

        foreach (['3.1' => new OpenApi31Compiler(), '3.2' => new OpenApi32Compiler()] as $version => $compiler) {
            yield "{$version} nullable oneOf → null branch" => [
                $compiler,
                new OA\Schema(schema: 'N', nullable: true, oneOf: [new OA\Schema(ref: '#/components/schemas/Pet')]),
                ['oneOf' => [['$ref' => '#/components/schemas/Pet'], ['type' => 'null']]],
            ];

            yield "{$version} nullable anyOf → null branch" => [
                $compiler,
                new OA\Schema(schema: 'N', nullable: true, anyOf: [new OA\Schema(type: 'string'), new OA\Schema(type: 'integer')]),
                ['anyOf' => [['type' => 'string'], ['type' => 'integer'], ['type' => 'null']]],
            ];

            yield "{$version} nullable oneOf with a null branch already" => [
                $compiler,
                new OA\Schema(schema: 'N', nullable: true, oneOf: [new OA\Schema(type: 'string'), new OA\Schema(type: 'null')]),
                ['oneOf' => [['type' => 'string'], ['type' => 'null']]],
            ];
        }
    }

    /**
     * @param array<mixed> $expected
     */
    #[DataProvider('nullableProvider')]
    public function testNullableHandling(CompilerInterface $compiler, OA\Schema $schema, array $expected): void
    {
        $result = $this->compileSchemaArray($compiler, $schema);

        foreach ($expected as $key => $value) {
            $this->assertArrayHasKey($key, $result);
            $this->assertEquals($value, $result[$key]);
        }

        if (!isset($expected['nullable'])) {
            $this->assertArrayNotHasKey('nullable', $result);
        }
    }

    // --- ExclusiveMinimum/Maximum ---

    /**
     * @return iterable<mixed>
     */
    public static function exclusiveBoundsProvider(): iterable
    {
        yield '3.0 numeric exclusiveMinimum → minimum + boolean' => [
            new OpenApi30Compiler(),
            new OA\Schema(schema: 'B', type: 'integer', exclusiveMinimum: 5),
            ['minimum' => 5, 'exclusiveMinimum' => true],
        ];

        yield '3.0 numeric exclusiveMaximum → maximum + boolean' => [
            new OpenApi30Compiler(),
            new OA\Schema(schema: 'B', type: 'integer', exclusiveMaximum: 100),
            ['maximum' => 100, 'exclusiveMaximum' => true],
        ];

        yield '3.0 boolean exclusiveMinimum passthrough' => [
            new OpenApi30Compiler(),
            new OA\Schema(schema: 'B', type: 'integer', minimum: 0, exclusiveMinimum: true),
            ['minimum' => 0, 'exclusiveMinimum' => true],
        ];

        yield '3.0 minimum without exclusive stays plain' => [
            new OpenApi30Compiler(),
            new OA\Schema(schema: 'B', type: 'integer', minimum: 0),
            ['minimum' => 0],
            ['exclusiveMinimum'],
        ];

        yield '3.1 numeric exclusiveMinimum stays numeric' => [
            new OpenApi31Compiler(),
            new OA\Schema(schema: 'B', type: 'integer', exclusiveMinimum: 5),
            ['exclusiveMinimum' => 5],
            ['minimum'],
        ];

        yield '3.1 numeric exclusiveMaximum stays numeric' => [
            new OpenApi31Compiler(),
            new OA\Schema(schema: 'B', type: 'integer', exclusiveMaximum: 100),
            ['exclusiveMaximum' => 100],
            ['maximum'],
        ];
    }

    /**
     * @param list<string> $absent
     * @param array<mixed> $expected
     */
    #[DataProvider('exclusiveBoundsProvider')]
    public function testExclusiveBounds(CompilerInterface $compiler, OA\Schema $schema, array $expected, array $absent = []): void
    {
        $result = $this->compileSchemaArray($compiler, $schema);

        foreach ($expected as $key => $value) {
            $this->assertArrayHasKey($key, $result, "Expected key '{$key}' in output");
            $this->assertEquals($value, $result[$key]);
        }

        foreach ($absent as $key) {
            $this->assertArrayNotHasKey($key, $result, "Key '{$key}' should not be in output");
        }
    }

    // --- $ref siblings ---

    public function test30RefStripsDescription(): void
    {
        $result = $this->compileSchemaArray(
            new OpenApi30Compiler(),
            new OA\Schema(schema: 'Alias', description: 'Stripped', ref: '#/components/schemas/Original'),
        );

        $this->assertEquals('#/components/schemas/Original', $result['$ref']);
        $this->assertArrayNotHasKey('description', $result);
    }

    public function test31RefAllowsSiblings(): void
    {
        $result = $this->compileSchemaArray(
            new OpenApi31Compiler(),
            new OA\Schema(schema: 'Alias', description: 'Kept', ref: '#/components/schemas/Original'),
        );

        $this->assertEquals('#/components/schemas/Original', $result['$ref']);
        $this->assertEquals('Kept', $result['description']);
    }

    /**
     * @return iterable<string, array{CompilerInterface, bool}>
     */
    public static function referenceSiblingsProvider(): iterable
    {
        yield '3.0' => [new OpenApi30Compiler(), false];
        yield '3.1' => [new OpenApi31Compiler(), true];
        yield '3.2' => [new OpenApi32Compiler(), true];
    }

    #[DataProvider('referenceSiblingsProvider')]
    public function testReferenceObjectSiblings(CompilerInterface $compiler, bool $kept): void
    {
        $document = $compiler->compile($this->referencingSpecification($compiler->getVersion()));
        $operation = $document['paths']['/a']['post'];
        $created = $operation['responses'][201];

        $references = [
            'parameter' => [$operation['parameters'][0], ['summary' => 'summary', 'description' => 'parameter']],
            'request body' => [$operation['requestBody'], ['summary' => 'summary', 'description' => 'request body']],
            'response' => [$operation['responses'][200], ['summary' => 'summary', 'description' => 'response']],
            'header' => [$created['headers']['X-H'], ['summary' => 'summary', 'description' => 'header']],
            'example' => [$created['content']['application/json']['examples']['e'], ['summary' => 'summary', 'description' => 'example']],
            'link' => [$created['links']['l'], ['summary' => 'summary', 'description' => 'link']],
            'security scheme' => [$document['components']['securitySchemes']['shared'], ['summary' => 'summary', 'description' => 'security scheme']],
        ];

        foreach ($references as $position => [$compiled, $siblings]) {
            $expected = ['$ref' => $compiled['$ref']] + ($kept ? $siblings : []);
            $this->assertSame($expected, $compiled, $position);
        }
    }

    public function test30ReportsReferenceSiblings(): void
    {
        $messages = array_column((new OpenApi30Compiler())->validate($this->referencingSpecification('3.0.0')), 'message');
        $reported = array_values(array_filter($messages, fn (string $message): bool => str_contains($message, 'beside $ref')));

        $this->assertCount(7, $reported);
        $this->assertSame('OA\Parameter sets summary and description beside $ref "#/components/parameters/P", not supported in OpenAPI 3.0, omitted', $reported[0]);
        $this->assertNotEmpty(array_filter($reported, fn (string $message): bool => str_starts_with($message, 'OA\Example(example: "e") sets summary and description beside $ref "#/components/examples/E", ')));
    }

    /**
     * @return iterable<string, array{CompilerInterface, non-empty-string}>
     */
    public static function droppedSchemaSiblingsProvider(): iterable
    {
        yield '3.0' => [new OpenApi30Compiler(), 'OA\Schema(component: "Checkout") sets description, required, minProperties beside $ref "#/components/schemas/Cat", omitted'];
        yield '3.1' => [new OpenApi31Compiler(), 'OA\Schema(component: "Checkout") sets required, minProperties beside $ref "#/components/schemas/Cat", omitted'];
        yield '3.2' => [new OpenApi32Compiler(), 'OA\Schema(component: "Checkout") sets required, minProperties beside $ref "#/components/schemas/Cat", omitted'];
    }

    /**
     * @param non-empty-string $expected
     */
    #[DataProvider('droppedSchemaSiblingsProvider')]
    public function testReportsSchemaKeywordsDroppedBesideRef(CompilerInterface $compiler, string $expected): void
    {
        $specification = new Specification();
        $specification->add(new OA\Info(title: 'Siblings', version: '1.0.0'));
        $specification->add(new OA\Schema(type: 'object', component: 'Cat'));
        $specification->add(new OA\Schema(description: 'A checkout', ref: '#/components/schemas/Cat', required: ['name'], minProperties: 1, component: 'Checkout'));

        $messages = array_column($compiler->validate($specification), 'message');
        $reported = array_values(array_filter($messages, fn (string $message): bool => str_contains($message, 'beside $ref')));

        $this->assertCount(1, $reported);
        $this->assertStringStartsWith($expected, $reported[0]);
    }

    public function testADroppedSiblingIsReportedAtItsOwnersLocation(): void
    {
        $property = (new OA\Property(property: 'title', schema: new OA\Schema(description: 'A title', ref: '#/components/schemas/Cat')))
            ->setReflector(new \ReflectionProperty(OA\Info::class, 'title'));
        $specification = new Specification();
        $specification->add(new OA\Info(title: 'Siblings', version: '1.0.0'));
        $specification->add(new OA\Schema(type: 'object', component: 'Cat'));
        $specification->add(new OA\Schema(properties: [$property], component: 'Owner'));

        $messages = array_column((new OpenApi30Compiler())->validate($specification), 'message');

        $this->assertContains('OA\Schema sets description beside $ref "#/components/schemas/Cat", omitted in ' . OA\Info::class . '::$title in ' . (new \ReflectionClass(OA\Info::class))->getFileName(), $messages);
    }

    /**
     * @return iterable<string, array{CompilerInterface, OA\Schema, OA\Schema, list<string>}>
     */
    public static function repeatedSiblingProvider(): iterable
    {
        foreach (self::compilerProvider() as $version => [$compiler]) {
            // a compiler keeps what it logged, so each case gets its own
            yield "{$version}: the same type" => [new ($compiler::class)(), new OA\Schema(type: 'object', component: 'Cat'), new OA\Schema(ref: '#/components/schemas/Cat', type: 'object'), []];
            yield "{$version}: another type" => [new ($compiler::class)(), new OA\Schema(type: 'object', component: 'Cat'), new OA\Schema(ref: '#/components/schemas/Cat', type: 'array'), ['type']];
            yield "{$version}: a component without a type" => [new ($compiler::class)(), new OA\Schema(properties: [new OA\Property(property: 'name', schema: new OA\Schema(type: 'string'))], component: 'Cat'), new OA\Schema(ref: '#/components/schemas/Cat', type: 'object'), ['type']];
        }
        $flavoured = new class (flavour: 'sweet', ref: '#/components/schemas/Cat') extends OA\Schema {
            public ?string $flavour = null;

            public function __construct(?string $flavour = null, mixed ...$args)
            {
                // set before the parent constructor, which records the authored fields
                $this->flavour = $flavour;
                parent::__construct(...$args);
            }
        };
        yield '3.1: a field of a subclass the component does not have' => [new OpenApi31Compiler(), new OA\Schema(type: 'object', component: 'Cat'), $flavoured, ['flavour']];
        yield '3.0: the same type beside another keyword' => [new OpenApi30Compiler(), new OA\Schema(type: 'string', component: 'Cat'), new OA\Schema(ref: '#/components/schemas/Cat', type: 'string', example: 'tom'), ['example']];
    }

    /**
     * A keyword beside `$ref` is warned about only where it differs from the referenced component.
     *
     * One that says what the component says is dropped without a warning.
     *
     * @param list<string> $warned the keywords the warning names, none for no warning
     */
    #[DataProvider('repeatedSiblingProvider')]
    public function testASiblingIsWarnedAboutOnlyWhereItDiffersFromTheReferencedSchema(CompilerInterface $compiler, OA\Schema $referenced, OA\Schema $referencing, array $warned): void
    {
        $specification = new Specification();
        $specification->add(new OA\Info(title: 'Siblings', version: '1.0.0'));
        $specification->add($referenced);
        $specification->add(new OA\Schema(type: 'object', properties: [new OA\Property(property: 'cat', schema: $referencing)], component: 'Owner'));

        // a PHP warning, such as reading a field the component does not have, fails the test
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
        try {
            $entries = $compiler->validate($specification);
        } finally {
            restore_error_handler();
        }

        $siblings = array_values(array_filter(
            array_column($entries, 'message'),
            static fn (string $message): bool => str_contains($message, 'beside $ref'),
        ));

        $this->assertSame($warned === [] ? [] : ['OA\Schema sets ' . implode(', ', $warned) . ' beside $ref "#/components/schemas/Cat", omitted'], $siblings);
    }

    public function testADroppedSiblingInANestedSchemaIsReportedAtItsOwnersLocation(): void
    {
        $property = (new OA\Property(property: 'title', schema: new OA\Schema(
            type: 'array',
            items: new OA\Schema(description: 'A cat', ref: '#/components/schemas/Cat'),
        )))->setReflector(new \ReflectionProperty(OA\Info::class, 'title'));
        $specification = new Specification();
        $specification->add(new OA\Info(title: 'Siblings', version: '1.0.0'));
        $specification->add(new OA\Schema(type: 'object', component: 'Cat'));
        $specification->add(new OA\Schema(properties: [$property], component: 'Owner'));

        $messages = array_column((new OpenApi30Compiler())->validate($specification), 'message');

        $this->assertContains('OA\Schema sets description beside $ref "#/components/schemas/Cat", omitted in ' . OA\Info::class . '::$title in ' . (new \ReflectionClass(OA\Info::class))->getFileName(), $messages);
    }

    /**
     * An array schema without `items` is reported at its owner's location in 3.1 as in 3.0.
     */
    #[DataProvider('compilerProvider')]
    public function testAnArrayWithoutItemsIsReportedAtItsOwnersLocation(CompilerInterface $compiler, string $version): void
    {
        $property = (new OA\Property(property: 'title', schema: new OA\Schema(type: 'array')))
            ->setReflector(new \ReflectionProperty(OA\Info::class, 'title'));
        $specification = new Specification();
        $specification->add(new OA\Info(title: 'Arrays', version: '1.0.0'));
        $specification->add(new OA\Schema(properties: [$property], component: 'Owner'));

        $messages = array_column($compiler->validate($specification), 'message');

        $this->assertContains('OA\Schema has type "array" but no items in ' . OA\Info::class . '::$title in ' . (new \ReflectionClass(OA\Info::class))->getFileName(), $messages);
    }

    /**
     * @return iterable<string, array{CompilerInterface, \Closure(OA\Schema, OA\Operation): void, string, bool}>
     */
    public static function nestedWithoutALocationProvider(): iterable
    {
        yield 'an unknown type on a property without a location' => [
            new OpenApi31Compiler(),
            static function (OA\Schema $holder): void {
                $holder->properties = [new OA\Property(property: 'kind', schema: new OA\Schema(type: 'enum'))];
            },
            'OA\Schema has unknown type "enum", expecting one of string, number, integer, boolean, array, object, null',
            false,
        ];
        yield 'a property without a name' => [
            new OpenApi31Compiler(),
            static function (OA\Schema $holder): void {
                $holder->properties = [new OA\Property(schema: new OA\Schema(type: 'string'))];
            },
            'OA\Property is missing the key field property',
            false,
        ];
        yield "an Example object in a schema's examples" => [
            new OpenApi31Compiler(),
            static function (OA\Schema $holder): void {
                $holder->examples = [new OA\Example(value: 'x')];
            },
            'OA\Schema(component: "Owner") has Example objects in examples, which takes values',
            false,
        ];
        yield 'a path parameter that is not required' => [
            new OpenApi31Compiler(),
            static function (OA\Schema $holder, OA\Operation $operation): void {
                $operation->parameters = [new OA\Parameter(name: 'id', in: 'path', schema: new OA\Schema(type: 'string'))];
            },
            'OA\Parameter(name: "id") is a path parameter, which must be required; set required to true',
            true,
        ];
        yield 'a 3.2 example with a value and a serialized value' => [
            new OpenApi32Compiler(),
            static function (OA\Schema $holder, OA\Operation $operation): void {
                $operation->parameters = [new OA\Parameter(name: 'q', in: 'query', required: true, schema: new OA\Schema(type: 'string'), examples: [new OA\Example(example: 'both', value: 'a', serializedValue: 'a')])];
            },
            'OA\Example(example: "both") value is mutually exclusive with dataValue and serializedValue',
            true,
        ];
    }

    /**
     * A nested attribute without a location of its own is reported at the nearest attribute holding it.
     *
     * @param \Closure(OA\Schema, OA\Operation): void $nest
     * @param bool                                    $inOperation whether the operation holds it, rather than the schema
     */
    #[DataProvider('nestedWithoutALocationProvider')]
    public function testANestedAttributeIsReportedAtItsHoldersLocation(CompilerInterface $compiler, \Closure $nest, string $message, bool $inOperation): void
    {
        $holder = (new OA\Schema(type: 'object', component: 'Owner'))->setReflector(new \ReflectionClass(OA\Info::class));
        $operation = (new OA\Operation(path: '/items/{id}', method: 'get', operationId: 'getItem', responses: [new OA\Response(response: 200, description: 'ok')]))
            ->setReflector(new \ReflectionMethod(OA\Info::class, '__construct'));
        $nest($holder, $operation);
        $specification = new Specification();
        $specification->add(new OA\Info(title: 'Nested', version: '1.0.0'));
        $specification->add($holder);
        $specification->add($operation);

        $messages = array_column($compiler->validate($specification), 'message');
        $located = $inOperation ? $operation : $holder;

        $this->assertContains($message . ' in ' . $located->getSourceLocation(), $messages);
    }

    /**
     * An unknown schema type is reported at its owner's location for a schema without one of its own.
     */
    #[DataProvider('compilerProvider')]
    public function testAnUnknownTypeIsReportedAtItsOwnersLocation(CompilerInterface $compiler, string $version): void
    {
        $property = (new OA\Property(property: 'title', schema: new OA\Schema(type: 'enum')))
            ->setReflector(new \ReflectionProperty(OA\Info::class, 'title'));
        $specification = new Specification();
        $specification->add(new OA\Info(title: 'Types', version: '1.0.0'));
        $specification->add(new OA\Schema(properties: [$property], component: 'Owner'));

        $messages = array_column($compiler->validate($specification), 'message');

        $this->assertContains('OA\Schema has unknown type "enum", expecting one of string, number, integer, boolean, array, object, null in ' . OA\Info::class . '::$title in ' . (new \ReflectionClass(OA\Info::class))->getFileName(), $messages);
    }

    /**
     * 3.0 leaves out the 3.1 schema keywords with one warning each, at the owner's location for a
     * schema without one of its own.
     */
    public function test30ReportsUnsupportedSchemaKeywordsAtTheOwnersLocation(): void
    {
        $property = (new OA\Property(property: 'title', schema: new OA\Schema(
            type: 'array',
            items: new OA\Schema(type: 'string'),
            prefixItems: [new OA\Schema(type: 'string')],
            unevaluatedItems: false,
            if: new OA\Schema(minItems: 1),
            then: new OA\Schema(maxItems: 2),
        )))->setReflector(new \ReflectionProperty(OA\Info::class, 'title'));
        $specification = new Specification();
        $specification->add(new OA\Info(title: 'Keywords', version: '1.0.0'));
        $specification->add(new OA\Schema(properties: [$property], component: 'Owner'));

        $compiler = new OpenApi30Compiler();
        $entries = array_values(array_filter($compiler->validate($specification), fn (array $entry): bool => str_contains($entry['message'], 'not supported')));
        $compiled = $compiler->compile($specification)['components']['schemas']['Owner']['properties']['title'];

        $location = ' in ' . OA\Info::class . '::$title in ' . (new \ReflectionClass(OA\Info::class))->getFileName();
        $this->assertSame(array_map(fn (string $keyword): array => [
            'level' => 'warning',
            'message' => "OA\\Schema uses {$keyword}, not supported in OpenAPI 3.0, omitted{$location}",
        ], ['prefixItems', 'unevaluatedItems', 'if', 'then']), $entries);
        $this->assertSame(['type' => 'array', 'items' => ['type' => 'string']], $compiled);
    }

    public function testADroppedSiblingWithoutALocationIsReportedWithoutOne(): void
    {
        $specification = new Specification();
        $specification->add(new OA\Info(title: 'Siblings', version: '1.0.0'));
        $specification->add(new OA\Schema(type: 'object', component: 'Cat'));
        $specification->add(new OA\Schema(description: 'A checkout', ref: '#/components/schemas/Cat', component: 'Checkout'));

        $messages = array_column((new OpenApi30Compiler())->validate($specification), 'message');

        $this->assertContains('OA\Schema(component: "Checkout") sets description beside $ref "#/components/schemas/Cat", omitted', $messages);
    }

    public function testAKeywordSetAfterConstructionIsNotReported(): void
    {
        $specification = new Specification();
        $specification->add(new OA\Info(title: 'Siblings', version: '1.0.0'));
        $specification->add(new OA\Schema(type: 'object', component: 'Cat'));
        $checkout = new OA\Schema(ref: '#/components/schemas/Cat', minProperties: 1, component: 'Checkout');
        $checkout->description = 'From a docblock';
        $specification->add($checkout);

        $messages = array_column((new OpenApi30Compiler())->validate($specification), 'message');

        $this->assertContains('OA\Schema(component: "Checkout") sets minProperties beside $ref "#/components/schemas/Cat", omitted', $messages);
    }

    public function testADocblockBesideARefIsNotReported(): void
    {
        $logger = new CollectingLogger();

        (new Builder(logger: $logger))
            ->setMode(Mode::SPEC)
            ->setVersion('3.0.0')
            ->addSource(new \ReflectionClass(Fixtures\RefSiblings\Owner::class))
            ->addSource(new \ReflectionClass(Fixtures\RefSiblings\Pet::class))
            ->withSpecification(fn (Specification $specification): Specification => $specification->add(new OA\Info(title: 'Siblings', version: '1.0.0')))
            ->withAugmenters(fn (Pipeline $augmenters): Pipeline => $augmenters->remove(Augmenter\Cleanup::class))
            ->build();

        $reported = array_values(array_filter(array_column($logger->entries(), 'message'), fn (string $message): bool => str_contains($message, 'beside $ref')));

        $this->assertCount(1, $reported);
        $this->assertStringStartsWith('OA\Schema sets description beside $ref "#/components/schemas/Pet", omitted in ' . Fixtures\RefSiblings\Owner::class . '::$other ', $reported[0]);
    }

    public function test30SchemaWarningsNameTheirSource(): void
    {
        $specification = new Specification();
        $specification->add(new OA\Info(title: 'Const', version: '1.0.0'));
        $specification->add(new OA\Schema(
            properties: [
                'pet' => (new OA\Schema(const: 'a'))->setReflector(new \ReflectionProperty(Fixtures\RefSiblings\Owner::class, 'pet')),
                'other' => (new OA\Schema(const: 'b'))->setReflector(new \ReflectionProperty(Fixtures\RefSiblings\Owner::class, 'other')),
                'built' => new OA\Schema(const: 'c'),
            ],
            component: 'Owner',
        ));

        $messages = array_column((new OpenApi30Compiler())->validate($specification), 'message');
        $reported = array_values(array_filter($messages, fn (string $message): bool => str_contains($message, 'uses const, not supported')));

        $this->assertCount(3, $reported);
        $this->assertContains('OA\Schema uses const, not supported in OpenAPI 3.0, using enum fallback', $reported);
        foreach (['pet', 'other'] as $property) {
            $located = array_filter($reported, fn (string $message): bool => str_starts_with($message, 'OA\Schema uses const, not supported in OpenAPI 3.0, using enum fallback in ' . Fixtures\RefSiblings\Owner::class . '::$' . $property . ' '));
            $this->assertCount(1, $located, $property);
        }
    }

    public function test30SchemaWarningsInANestedSchemaNameTheMemberThatHoldsIt(): void
    {
        $outer = (new OA\Property(property: 'pet', schema: new OA\Schema(
            type: 'object',
            properties: [
                (new OA\Property(property: 'other', schema: new OA\Schema(oneOf: [new OA\Schema(const: 'b')])))
                    ->setReflector(new \ReflectionProperty(Fixtures\RefSiblings\Owner::class, 'other')),
            ],
            not: new OA\Schema(const: 'a'),
        )))->setReflector(new \ReflectionProperty(Fixtures\RefSiblings\Owner::class, 'pet'));
        $specification = new Specification();
        $specification->add(new OA\Info(title: 'Const', version: '1.0.0'));
        $specification->add(new OA\Schema(properties: [$outer], component: 'Owner'));

        $messages = array_column((new OpenApi30Compiler())->validate($specification), 'message');
        $reported = array_values(array_filter($messages, fn (string $message): bool => str_contains($message, 'uses const, not supported')));

        $this->assertCount(2, $reported);
        foreach (['pet', 'other'] as $property) {
            $located = array_filter($reported, fn (string $message): bool => str_starts_with($message, 'OA\Schema uses const, not supported in OpenAPI 3.0, using enum fallback in ' . Fixtures\RefSiblings\Owner::class . '::$' . $property . ' '));
            $this->assertCount(1, $located, $property);
        }
    }

    public function testAFalseThatMeansNothingIsNotReported(): void
    {
        $specification = new Specification();
        $specification->add(new OA\Info(title: 'Siblings', version: '1.0.0'));
        $specification->add(new OA\Schema(type: 'object', component: 'Cat'));
        $specification->add(new OA\Schema(ref: '#/components/schemas/Cat', deprecated: false, readOnly: false, writeOnly: false, component: 'Checkout'));

        $messages = array_column((new OpenApi30Compiler())->validate($specification), 'message');

        $this->assertSame([], array_values(array_filter($messages, fn (string $message): bool => str_contains($message, 'beside $ref'))));
    }

    /**
     * Each version reports what its compile methods leave out, and 3.2 leaves none of these out.
     */
    #[DataProvider('compilerProvider')]
    public function testReportsUnsupportedProperties(CompilerInterface $compiler, string $version): void
    {
        $spec = $this->createSpecification($version);
        $spec->tags[] = new OA\Tag(name: 'pets', summary: 'All about pets');
        $spec->schemas[] = new OA\Schema(
            type: 'object',
            patternProperties: ['^x-' => new OA\Schema(type: 'string')],
            propertyNames: new OA\Schema(pattern: '^[a-z-]+$'),
            component: 'Pet',
        );

        $messages = array_column($compiler->validate($spec), 'message');

        $expected = match ($version) {
            '3.0.0' => [
                'OA\Tag(name: "pets") uses summary, not supported in OpenAPI 3.0, omitted',
                'OA\Schema(component: "Pet") uses patternProperties, not supported in OpenAPI 3.0, omitted',
                'OA\Schema(component: "Pet") uses propertyNames, not supported in OpenAPI 3.0, omitted',
            ],
            '3.1.0' => ['OA\Tag(name: "pets") uses summary, not supported in OpenAPI 3.1, omitted'],
            default => [],
        };
        $this->assertEqualsCanonicalizing($expected, array_values(array_filter($messages, fn (string $message): bool => str_contains($message, 'not supported in OpenAPI'))));
    }

    /**
     * A device authorization flow and the cookie style are new in 3.2. Before, the flow is left
     * out whole and the style falls back to the default, each with a warning.
     */
    #[DataProvider('compilerProvider')]
    public function testLeavesOutValuesNewIn32(CompilerInterface $compiler, string $version): void
    {
        $spec = $this->createSpecification($version);
        $spec->securitySchemes[] = new OA\Security\Scheme\OAuth2(
            flows: [
                new OA\Flow\ClientCredentials(tokenUrl: 'https://example.com/token', scopes: []),
                new OA\Flow\DeviceAuthorization(deviceAuthorizationUrl: 'https://example.com/device', tokenUrl: 'https://example.com/token', scopes: []),
            ],
            component: 'oauth',
        );
        $spec->parameters[] = new OA\Parameter\Cookie(name: 'session', schema: new OA\Schema(type: 'string'), component: 'Session', style: OA\ParameterStyle::Cookie);

        $messages = array_column($compiler->validate($spec), 'message');
        $output = $compiler->compile($spec);
        $flows = $output['components']['securitySchemes']['oauth']['flows'];
        $parameter = $output['components']['parameters']['Session'];

        if ($version === '3.2.0') {
            $this->assertSame(['clientCredentials', 'deviceAuthorization'], array_keys($flows));
            $this->assertSame('https://example.com/device', $flows['deviceAuthorization']['deviceAuthorizationUrl']);
            $this->assertSame('cookie', $parameter['style']);
            $this->assertSame([], array_values(array_filter($messages, fn (string $message): bool => str_contains($message, 'not supported in OpenAPI'))));
        } else {
            $short = substr($version, 0, 3);
            $this->assertSame(['clientCredentials'], array_keys($flows));
            $this->assertArrayNotHasKey('style', $parameter);
            $this->assertEqualsCanonicalizing([
                "OA\\Flow\\DeviceAuthorization uses flow \"deviceAuthorization\", not supported in OpenAPI {$short}, omitted",
                "OA\\Flow\\DeviceAuthorization uses deviceAuthorizationUrl, not supported in OpenAPI {$short}, omitted",
                "OA\\Parameter\\Cookie(component: \"Session\") uses style \"cookie\", not supported in OpenAPI {$short}, omitted",
            ], array_values(array_filter($messages, fn (string $message): bool => str_contains($message, 'not supported in OpenAPI'))));
        }
    }

    /**
     * A querystring parameter is new in 3.2. Before, it is left out whole, inline, by reference
     * and in `components`, each with a warning.
     */
    #[DataProvider('compilerProvider')]
    public function testLeavesOutQuerystringParametersBefore32(CompilerInterface $compiler, string $version): void
    {
        $content = fn (): OA\MediaType => new OA\MediaType(mediaType: 'application/x-www-form-urlencoded', schema: new OA\Schema(type: 'object'));
        $spec = $this->createSpecification($version);
        $spec->parameters[] = new OA\Parameter\Querystring(name: 'filter', content: $content(), component: 'Filter');
        $spec->operations[] = new OA\Operation\Get(path: '/pets', parameters: [
            new OA\Parameter\Querystring(name: 'search', content: $content()),
            new OA\Parameter\Header(name: 'X-Trace', schema: new OA\Schema(type: 'string')),
        ], responses: [new OA\Response(response: 200, description: 'ok')]);
        // a reference has its component's location, from Augmenter\Parameters
        $spec->operations[] = new OA\Operation\Get(path: '/owners', parameters: [
            new OA\Parameter(name: 'filter', in: 'querystring', ref: '#/components/parameters/Filter'),
        ], responses: [new OA\Response(response: 200, description: 'ok')]);

        $messages = array_values(array_filter(array_column($compiler->validate($spec), 'message'), fn (string $message): bool => str_contains($message, 'not supported in OpenAPI')));
        $output = $compiler->compile($spec);

        if ($version === '3.2.0') {
            $this->assertSame(['Filter'], array_keys($output['components']['parameters']));
            $this->assertSame(['search', 'X-Trace'], array_column($output['paths']['/pets']['get']['parameters'], 'name'));
            $this->assertSame([['$ref' => '#/components/parameters/Filter']], $output['paths']['/owners']['get']['parameters']);
            $this->assertSame([], $messages);
        } else {
            $short = substr($version, 0, 3);
            $this->assertArrayNotHasKey('parameters', $output['components'] ?? []);
            $this->assertSame(['X-Trace'], array_column($output['paths']['/pets']['get']['parameters'], 'name'));
            $this->assertArrayNotHasKey('parameters', $output['paths']['/owners']['get']);
            $this->assertEqualsCanonicalizing([
                "OA\\Parameter\\Querystring(component: \"Filter\") uses in \"querystring\", not supported in OpenAPI {$short}, omitted",
                "OA\\Parameter\\Querystring(name: \"search\") uses in \"querystring\", not supported in OpenAPI {$short}, omitted",
                "OA\\Parameter(name: \"filter\") uses in \"querystring\", not supported in OpenAPI {$short}, omitted",
            ], $messages);
        }
    }

    /**
     * What a schema with an XML node type gives before 3.2: its xml fields, and how it is reported.
     *
     * @return iterable<string, array{OA\Schema, array<string,bool>, string|null}>
     */
    public static function xmlNodeTypeProvider(): iterable
    {
        $string = fn (string $nodeType): OA\Schema => new OA\Schema(schema: 'Node', type: 'string', xml: new OA\Xml(nodeType: $nodeType));
        $array = fn (string $nodeType): OA\Schema => new OA\Schema(schema: 'Node', type: 'array', items: new OA\Schema(type: 'string'), xml: new OA\Xml(nodeType: $nodeType));

        yield 'attribute' => [$string('attribute'), ['attribute' => true], 'written as attribute'];
        yield 'element on an array' => [$array('element'), ['wrapped' => true], 'written as wrapped'];
        yield 'element by default' => [$string('element'), [], null];
        yield 'none on an array by default' => [$array('none'), [], null];
        yield 'none on a string' => [$string('none'), [], 'omitted'];
        yield 'text' => [$string('text'), [], 'omitted'];
        yield 'cdata' => [$string('cdata'), [], 'omitted'];
        yield 'element on a reference' => [new OA\Schema(schema: 'Node', ref: '#/components/schemas/Other', xml: new OA\Xml(nodeType: 'element')), [], 'omitted'];
        yield 'beside attribute set by hand' => [new OA\Schema(schema: 'Node', type: 'string', xml: new OA\Xml(attribute: false, nodeType: 'attribute')), ['attribute' => false], 'omitted'];
    }

    /**
     * `nodeType` is new in 3.2. Before, `attribute` and `wrapped` say what it says where they can.
     *
     * @param array<string,bool> $xml
     */
    #[DataProvider('xmlNodeTypeProvider')]
    public function testWritesXmlNodeTypesBefore32(OA\Schema $schema, array $xml, ?string $action): void
    {
        foreach ([new OpenApi30Compiler(), new OpenApi31Compiler()] as $compiler) {
            $spec = $this->createSpecification($compiler->getVersion());
            $spec->schemas[] = $schema;

            $messages = array_values(array_filter(array_column($compiler->validate($spec), 'message'), fn (string $message): bool => str_contains($message, 'nodeType')));
            $output = $compiler->compile($spec)['components']['schemas']['Node'];

            $this->assertSame($xml, $output['xml'] ?? [], $compiler->getVersion());
            $expected = $action === null ? [] : ["OA\Xml uses nodeType \"{$schema->xml?->nodeType}\", not supported in OpenAPI " . substr($compiler->getVersion(), 0, 3) . ", {$action}"];
            $this->assertSame($expected, $messages, $compiler->getVersion());
        }
    }

    /**
     * A querystring parameter takes `content` and no `schema`, and an operation has at most one,
     * and none beside a query parameter, its path item's included.
     */
    public function testReportsInvalidQuerystringParameters(): void
    {
        $content = fn (): OA\MediaType => new OA\MediaType(mediaType: 'application/x-www-form-urlencoded', schema: new OA\Schema(type: 'object'));
        $spec = $this->createSpecification('3.2.0');
        $pathItem = new OA\PathItem(parameters: [new OA\Parameter\Query(name: 'page', schema: new OA\Schema(type: 'integer'))]);
        $pathItem->path = '/pets';
        $spec->pathItems[] = $pathItem;
        $spec->operations[] = new OA\Operation\Get(path: '/pets', operationId: 'listPets', parameters: [
            new OA\Parameter\Querystring(name: 'search', content: $content()),
        ], responses: [new OA\Response(response: 200, description: 'ok')]);
        $spec->operations[] = new OA\Operation\Get(path: '/owners', operationId: 'findOwners', parameters: [
            new OA\Parameter\Querystring(name: 'search', content: $content()),
            new OA\Parameter(name: 'filter', in: 'querystring', style: 'form', schema: new OA\Schema(type: 'string')),
        ], responses: [new OA\Response(response: 200, description: 'ok')]);

        $errors = array_filter((new OpenApi32Compiler())->validate($spec), fn (array $entry): bool => $entry['level'] === 'error');

        $this->assertEqualsCanonicalizing([
            'OA\Parameter(name: "filter") is a querystring parameter without content',
            'OA\Parameter(name: "filter") is a querystring parameter and must not use schema, style',
            'OA\Operation\Get(operationId: "findOwners") has more than one querystring parameter',
            'OA\Operation\Get(operationId: "listPets") has a querystring parameter beside query parameters',
        ], array_map(fn (array $entry): string => (string) preg_replace('/ in .*$/', '', $entry['message']), array_values($errors)));
    }

    /**
     * 3.2 writes `nodeType` as declared, and reports `attribute` or `wrapped` beside it.
     */
    public function test32WritesXmlNodeTypes(): void
    {
        $spec = $this->createSpecification('3.2.0');
        $spec->schemas[] = new OA\Schema(schema: 'Id', type: 'string', xml: new OA\Xml(name: 'id', nodeType: OA\XmlNodeType::Attribute));
        $spec->schemas[] = new OA\Schema(schema: 'Tags', type: 'array', items: new OA\Schema(type: 'string'), xml: new OA\Xml(wrapped: true, nodeType: 'element'));

        $compiler = new OpenApi32Compiler();
        $diagnostics = array_values(array_filter($compiler->validate($spec), fn (array $entry): bool => str_contains($entry['message'], 'nodeType')));
        $schemas = $compiler->compile($spec)['components']['schemas'];

        $this->assertSame(['nodeType' => 'attribute', 'name' => 'id'], $schemas['Id']['xml']);
        $this->assertSame(['nodeType' => 'element', 'wrapped' => true], $schemas['Tags']['xml']);
        $this->assertSame([['level' => 'error', 'message' => 'OA\Xml uses nodeType beside wrapped, which it replaces']], $diagnostics);
    }

    /**
     * 3.2 leaves out a tag `parent` that names no tag, whether or not `validate()` ran first,
     * and `validate()` reports it without changing the tag.
     */
    public function test32LeavesOutAnUnknownTagParent(): void
    {
        $spec = $this->createSpecification('3.2.0');
        $spec->tags[] = new OA\Tag(name: 'pets');
        $spec->tags[] = new OA\Tag(name: 'cats', parent: 'pets');
        $spec->tags[] = new OA\Tag(name: 'dogs', parent: 'animals');

        $compiler = new OpenApi32Compiler();
        $unvalidated = $compiler->compile($spec)['tags'];
        $diagnostics = array_values(array_filter($compiler->validate($spec), fn (array $entry): bool => str_contains($entry['message'], 'parent')));

        $this->assertSame([['name' => 'pets'], ['name' => 'cats', 'parent' => 'pets'], ['name' => 'dogs']], $unvalidated);
        $this->assertSame($unvalidated, $compiler->compile($spec)['tags']);
        $this->assertSame('animals', $spec->tags[2]->parent);
        $this->assertSame(['OA\Tag(name: "dogs") names parent "animals", which does not exist'], array_map(fn (array $entry): string => (string) preg_replace('/ in .*$/', '', $entry['message']), $diagnostics));
    }

    /**
     * `components` takes the extensions of a `Components` holder, and a property's go on its schema.
     */
    #[DataProvider('compilerProvider')]
    public function testWritesComponentsAndPropertyExtensions(CompilerInterface $compiler, string $version): void
    {
        $spec = $this->createSpecification($version);
        $spec->add(new OA\Components(
            schemas: [new OA\Schema(
                type: 'object',
                properties: [
                    new OA\Property(property: 'name', schema: new OA\Schema(type: 'string'), x: ['label' => 'Name']),
                    new OA\Property(property: 'any', x: ['label' => 'Any']),
                ],
                component: 'Pet',
            )],
            x: ['owner' => 'pets'],
        ));

        $components = $compiler->compile($spec)['components'];

        $this->assertSame('pets', $components['x-owner']);
        $this->assertSame(['type' => 'string', 'x-label' => 'Name'], $components['schemas']['Pet']['properties']['name']);
        $this->assertSame(['x-label' => 'Any'], $components['schemas']['Pet']['properties']['any']);
    }

    /**
     * A Security Requirement Object has no extensions, so `x` on a requirement is reported, not written.
     */
    #[DataProvider('compilerProvider')]
    public function testReportsRequirementExtensions(CompilerInterface $compiler, string $version): void
    {
        $spec = $this->createSpecification($version);
        $spec->openapi = new OA\OpenApi(version: $version, security: [new OA\Security\Requirement(scheme: 'apiKey', x: ['note' => 'n'])]);

        $messages = array_column($compiler->validate($spec), 'message');

        $this->assertContains('OA\Security\Requirement uses x, not supported in OpenAPI, omitted; the argument is removed in 8.0', $messages);
        $this->assertSame([['apiKey' => []]], $compiler->compile($spec)['security']);
    }

    #[DataProvider('compilerProvider')]
    public function testReportsSummaryWithoutRef(CompilerInterface $compiler, string $version): void
    {
        $spec = $this->createSpecification($version);
        $spec->operations[] = new OA\Operation(
            path: '/a',
            method: 'get',
            parameters: [
                new OA\Parameter\Query(name: 'q', schema: new OA\Schema(type: 'string'), summary: 'Inline'),
                new OA\Parameter\Query(ref: '#/components/parameters/P', summary: 'Referenced'),
            ],
            responses: [new OA\Response(response: 200, description: 'OK', links: [new OA\Link(link: 'l', operationId: 'a', summary: 'Inline')], summary: 'Inline')],
        );
        $spec->requestBodies[] = new OA\RequestBody(component: 'Body', summary: 'Inline');

        $messages = array_column(array_filter($compiler->validate($spec), fn (array $entry): bool => $entry['level'] === 'error'), 'message');
        $document = $compiler->compile($spec);

        // a response has a summary of its own from 3.2 on; its links still do not
        $hasResponseSummary = $version === '3.2.0';

        $this->assertSame([
            'OA\RequestBody(component: "Body") summary is written only beside $ref, omitted',
            'OA\Parameter\Query(name: "q") summary is written only beside $ref, omitted',
            ...$hasResponseSummary ? [] : ['OA\Response(response: 200) summary is written only beside $ref, omitted'],
            'OA\Link(link: "l") summary is written only beside $ref, omitted',
        ], array_values(array_filter($messages, fn (string $message): bool => str_contains($message, 'summary'))));
        $this->assertArrayNotHasKey('summary', $document['paths']['/a']['get']['parameters'][0]);
        $this->assertSame($hasResponseSummary, isset($document['paths']['/a']['get']['responses'][200]['summary']));
    }

    public function testReportsSummaryWithoutRefOncePerDeclaration(): void
    {
        $logger = new CollectingLogger();

        (new Builder(logger: $logger))
            ->setMode(Mode::SPEC)
            ->setVersion('3.1.0')
            ->addSource(new \ReflectionClass(Fixtures\RefSummaries\OrderController::class))
            ->withSpecification(fn (Specification $specification): Specification => $specification->add(new OA\Info(title: 'Summaries', version: '1.0.0')))
            ->build();

        $reported = array_values(array_filter(array_column($logger->entries(), 'message'), fn (string $message): bool => str_contains($message, 'summary is written only beside $ref')));
        $controller = Fixtures\RefSummaries\OrderController::class;

        $this->assertCount(4, $reported);
        $this->assertStringStartsWith("OA\\Response(response: \"default\") summary is written only beside \$ref, omitted in {$controller}::list() ", $reported[0]);
        $this->assertStringStartsWith("OA\\Parameter\\Path(name: \"id\") summary is written only beside \$ref, omitted in {$controller}::show() ", $reported[1]);
        $this->assertStringStartsWith("OA\\Header(header: \"X-Rate\") summary is written only beside \$ref, omitted in {$controller}::show() ", $reported[2]);
        $this->assertStringStartsWith("OA\\Response(response: \"default\") summary is written only beside \$ref, omitted in {$controller}::show() ", $reported[3]);
    }

    public function test31ReportsNoReferenceSiblings(): void
    {
        $messages = array_column((new OpenApi31Compiler())->validate($this->referencingSpecification('3.1.0')), 'message');

        $this->assertSame([], array_filter($messages, fn (string $message): bool => str_contains($message, 'beside $ref')));
    }

    // --- Schema features: 3.0 omits, 3.1 includes ---

    /**
     * @return iterable<mixed>
     */
    public static function schemaFeatureProvider(): iterable
    {
        yield 'const' => [
            new OA\Schema(schema: 'F', type: 'string', const: 'only'),
            'const',
            'only',
        ];

        // The JSON Schema keyword: a list of values, so it compiles through untouched.
        yield 'examples array' => [
            new OA\Schema(schema: 'F', type: 'string', examples: [false, 'foo']),
            'examples',
            [false, 'foo'],
        ];

        yield 'unevaluatedProperties false' => [
            new OA\Schema(schema: 'F', type: 'object', unevaluatedProperties: false),
            'unevaluatedProperties',
            false,
        ];

        yield 'unevaluatedProperties schema' => [
            new OA\Schema(schema: 'F', type: 'object', unevaluatedProperties: new OA\Schema(type: 'string')),
            'unevaluatedProperties',
            ['type' => 'string'],
        ];

        yield 'prefixItems' => [
            new OA\Schema(schema: 'F', type: 'array', items: new OA\Schema(type: 'integer'), prefixItems: [new OA\Schema(type: 'string')]),
            'prefixItems',
            [['type' => 'string']],
        ];
    }

    #[DataProvider('schemaFeatureProvider')]
    public function test30OmitsSchemaFeature(OA\Schema $schema, string $key, mixed $expectedIn31): void
    {
        $result = $this->compileSchemaArray(new OpenApi30Compiler(), $schema);

        $this->assertArrayNotHasKey($key, $result);
    }

    #[DataProvider('schemaFeatureProvider')]
    public function test31IncludesSchemaFeature(OA\Schema $schema, string $key, mixed $expectedIn31): void
    {
        $result = $this->compileSchemaArray(new OpenApi31Compiler(), $schema);

        $this->assertArrayHasKey($key, $result);
        $this->assertEquals($expectedIn31, $result[$key]);
    }

    public function test30OmitsIfThenElse(): void
    {
        $result = $this->compileSchema(
            new OpenApi30Compiler(),
            new OA\Schema(
                schema: 'Cond',
                if: new OA\Schema(properties: [new OA\Property(property: 'type')]),
                then: new OA\Schema(required: ['value']),
                else: new OA\Schema(required: ['other']),
            ),
        );

        $this->assertEquals(new \stdClass(), $result);
    }

    public function test31IncludesIfThenElse(): void
    {
        $result = $this->compileSchemaArray(
            new OpenApi31Compiler(),
            new OA\Schema(
                schema: 'Cond',
                if: new OA\Schema(properties: [new OA\Property(property: 'type')]),
                then: new OA\Schema(required: ['value']),
            ),
        );

        $this->assertArrayHasKey('if', $result);
        $this->assertArrayHasKey('then', $result);
    }

    // --- Webhooks ---

    public function test30OmitsWebhooks(): void
    {
        $spec = $this->createSpecification('3.0.0');
        $spec->operations[] = new OA\Operation(webhook: 'onEvent', method: 'post', operationId: 'onEvent');

        $output = (new OpenApi30Compiler())->compile($spec);

        $this->assertArrayNotHasKey('webhooks', $output);
    }

    public function test31IncludesWebhooks(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->operations[] = new OA\Operation(webhook: 'onEvent', method: 'post', operationId: 'onEvent');

        $output = (new OpenApi31Compiler())->compile($spec);

        $this->assertArrayHasKey('webhooks', $output);
        $this->assertArrayHasKey('onEvent', $output['webhooks']);
    }

    // --- License ---

    public function test30LicenseStripsIdentifier(): void
    {
        $spec = $this->createSpecification('3.0.0');
        $spec->info = new OA\Info(
            title: 'Test',
            version: '1.0',
            license: new OA\License(name: 'MIT', identifier: 'MIT', url: 'https://mit.edu'),
        );

        $output = (new OpenApi30Compiler())->compile($spec);

        $this->assertEquals('MIT', $output['info']['license']['name']);
        $this->assertEquals('https://mit.edu', $output['info']['license']['url']);
        $this->assertArrayNotHasKey('identifier', $output['info']['license']);
    }

    public function test31LicenseIncludesIdentifier(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->info = new OA\Info(
            title: 'Test',
            version: '1.0',
            license: new OA\License(name: 'MIT', identifier: 'MIT'),
        );

        $output = (new OpenApi31Compiler())->compile($spec);

        $this->assertEquals('MIT', $output['info']['license']['identifier']);
    }

    // --- Default and example values ---

    /**
     * @return iterable<mixed>
     */
    public static function defaultAndExampleProvider(): iterable
    {
        yield 'string default emitted' => [
            new OA\Schema(schema: 'D', type: 'string', default: 'hello'),
            'default', 'hello',
        ];

        yield 'null default emitted' => [
            new OA\Schema(schema: 'D', type: ['string', 'null'], default: null),
            'default', null,
        ];

        yield 'false default emitted' => [
            new OA\Schema(schema: 'D', type: 'boolean', default: false),
            'default', false,
        ];

        yield 'example emitted' => [
            new OA\Schema(schema: 'D', type: 'string', example: 'sample'),
            'example', 'sample',
        ];
    }

    #[DataProvider('defaultAndExampleProvider')]
    public function testDefaultAndExampleEmitted(OA\Schema $schema, string $key, mixed $expected): void
    {
        $result = $this->compileSchemaArray(new OpenApi31Compiler(), $schema);

        $this->assertArrayHasKey($key, $result);
        $this->assertSame($expected, $result[$key]);
    }

    public function testUndefinedDefaultNotEmitted(): void
    {
        $result = $this->compileSchemaArray(new OpenApi31Compiler(), new OA\Schema(schema: 'X', type: 'string'));

        $this->assertArrayNotHasKey('default', $result);
        $this->assertArrayNotHasKey('example', $result);
        $this->assertArrayNotHasKey('const', $result);
    }

    // --- Version output ---

    public function test32SetsVersionInOutput(): void
    {
        $spec = $this->createSpecification('3.2.0');

        $output = (new OpenApi32Compiler())->compile($spec);

        $this->assertEquals('3.2.0', $output['openapi']);
    }

    // --- Operations and paths ---

    public function testOperationsGroupedByPath(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->operations[] = new OA\Operation(path: '/users', method: 'get', operationId: 'listUsers');
        $spec->operations[] = new OA\Operation(path: '/users', method: 'post', operationId: 'createUser');
        $spec->operations[] = new OA\Operation(path: '/users/{id}', method: 'get', operationId: 'getUser');

        $output = (new OpenApi31Compiler())->compile($spec);

        $this->assertCount(2, $output['paths']);
        $this->assertArrayHasKey('get', $output['paths']['/users']);
        $this->assertArrayHasKey('post', $output['paths']['/users']);
        $this->assertArrayHasKey('get', $output['paths']['/users/{id}']);
    }

    // --- Components ---

    public function testSecuritySchemeCompiled(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->securitySchemes[] = new OA\Security\Scheme\Http(
            securityScheme: 'bearer',
            scheme: 'bearer',
            bearerFormat: 'JWT',
        );

        $output = (new OpenApi31Compiler())->compile($spec);
        $scheme = $output['components']['securitySchemes']['bearer'];

        $this->assertEquals('http', $scheme['type']);
        $this->assertEquals('bearer', $scheme['scheme']);
        $this->assertEquals('JWT', $scheme['bearerFormat']);
    }

    // --- Validation ---

    public function testMutualTlsIsOmittedFrom30ButKeptIn31(): void
    {
        $build = function (): Specification {
            $specification = new Specification();
            $specification->info = new OA\Info(title: 'T', version: '1.0');

            return $specification->add(
                new OA\Security\Scheme\MutualTls(securityScheme: 'mtls'),
                new OA\Security\Scheme\Http(securityScheme: 'basic', scheme: 'basic'),
            );
        };

        $compiled30 = (new OpenApi30Compiler())->compile($build());
        $compiled31 = (new OpenApi31Compiler())->compile($build());

        $this->assertSame(['basic'], array_keys($compiled30['components']['securitySchemes']));
        $this->assertSame(['mtls', 'basic'], array_keys($compiled31['components']['securitySchemes']));
    }

    /**
     * @return iterable<mixed>
     */
    public static function validationProvider(): iterable
    {
        $specWithWebhook = new Specification();
        $specWithWebhook->openapi = new OA\OpenApi(version: '3.0.0');
        $specWithWebhook->info = new OA\Info(title: 'T', version: '1.0');
        $specWithWebhook->operations[] = new OA\Operation(webhook: 'ev', method: 'post');

        yield '3.0 webhooks unsupported' => [
            new OpenApi30Compiler(),
            $specWithWebhook,
            'Webhooks are not supported in OpenAPI 3.0, omitted',
        ];

        $specWithIdentifier = new Specification();
        $specWithIdentifier->openapi = new OA\OpenApi(version: '3.0.0');
        $specWithIdentifier->info = new OA\Info(title: 'T', version: '1.0', license: new OA\License(name: 'MIT', identifier: 'MIT'));

        $specWithMutualTls = new Specification();
        $specWithMutualTls->openapi = new OA\OpenApi(version: '3.0.0');
        $specWithMutualTls->info = new OA\Info(title: 'T', version: '1.0');
        $specWithMutualTls->securitySchemes[] = new OA\Security\Scheme\MutualTls(securityScheme: 'mtls');

        yield '3.0 mutualTLS unsupported' => [
            new OpenApi30Compiler(),
            $specWithMutualTls,
            'Security schemes of type mutualTLS are not supported in OpenAPI 3.0, omitted',
        ];

        yield '3.0 license identifier' => [
            new OpenApi30Compiler(),
            $specWithIdentifier,
            'OA\License uses identifier, not supported in OpenAPI 3.0, omitted; use url instead',
        ];

        $specNoInfo = new Specification();
        $specNoInfo->openapi = new OA\OpenApi(version: '3.1.0');

        yield '3.1 missing info' => [
            new OpenApi31Compiler(),
            $specNoInfo,
            'Document is missing info',
        ];

        $specArrayNoItems = new Specification();
        $specArrayNoItems->openapi = new OA\OpenApi(version: '3.0.0');
        $specArrayNoItems->info = new OA\Info(title: 'T', version: '1.0');
        $specArrayNoItems->schemas[] = new OA\Schema(schema: 'Bad', type: 'array');

        yield '3.0 array without items' => [
            new OpenApi30Compiler(),
            $specArrayNoItems,
            'OA\Schema(component: "Bad") has type "array" but no items',
        ];

        $specUnnamedSchema = new Specification();
        $specUnnamedSchema->openapi = new OA\OpenApi(version: '3.1.0');
        $specUnnamedSchema->info = new OA\Info(title: 'T', version: '1.0');
        $specUnnamedSchema->schemas[] = new OA\Schema(type: 'string');

        yield 'component schema without a name' => [
            new OpenApi31Compiler(),
            $specUnnamedSchema,
            'OA\Schema is missing the key field component',
        ];

        $specUnnamedProperty = new Specification();
        $specUnnamedProperty->openapi = new OA\OpenApi(version: '3.1.0');
        $specUnnamedProperty->info = new OA\Info(title: 'T', version: '1.0');
        $specUnnamedProperty->schemas[] = new OA\Schema(schema: 'Thing', properties: [new OA\Property()]);

        yield 'schema property without a name' => [
            new OpenApi31Compiler(),
            $specUnnamedProperty,
            'OA\Property is missing the key field property',
        ];

        $specUnnamedHeader = new Specification();
        $specUnnamedHeader->openapi = new OA\OpenApi(version: '3.1.0');
        $specUnnamedHeader->info = new OA\Info(title: 'T', version: '1.0');
        $specUnnamedHeader->headers[] = new OA\Header(description: 'nameless');

        yield 'component header without a name' => [
            new OpenApi31Compiler(),
            $specUnnamedHeader,
            'OA\Header is missing the key field component',
        ];

        $specNestedUnnamed = new Specification();
        $specNestedUnnamed->openapi = new OA\OpenApi(version: '3.1.0');
        $specNestedUnnamed->info = new OA\Info(title: 'T', version: '1.0');
        $specNestedUnnamed->operations[] = new OA\Operation(path: '/p', method: 'get', responses: [
            new OA\Response(response: 200, description: 'ok', headers: [new OA\Header(description: 'nameless')]),
        ]);

        yield 'nested header without a name' => [
            new OpenApi31Compiler(),
            $specNestedUnnamed,
            'OA\Header is missing the key field header, omitted',
        ];

        $specDuplicateResponse = new Specification();
        $specDuplicateResponse->openapi = new OA\OpenApi(version: '3.1.0');
        $specDuplicateResponse->info = new OA\Info(title: 'T', version: '1.0');
        $specDuplicateResponse->responses[] = new OA\Response(response: 'Dup', description: 'first');
        $specDuplicateResponse->responses[] = new OA\Response(response: 'Dup', description: 'second');

        $specOptionalPath = new Specification();
        $specOptionalPath->openapi = new OA\OpenApi(version: '3.1.0');
        $specOptionalPath->info = new OA\Info(title: 'T', version: '1.0');
        $specOptionalPath->parameters[] = new OA\Parameter(parameter: 'id', name: 'id', in: 'path', required: false);

        yield 'path parameter not required' => [
            new OpenApi31Compiler(),
            $specOptionalPath,
            'OA\Parameter(component: "id") sets required to false, but a path parameter is always required; remove it',
        ];

        yield 'component name claimed twice' => [
            new OpenApi31Compiler(),
            $specDuplicateResponse,
            'OA\Response(response: "Dup") is declared more than once, the last one kept',
        ];

        $specDuplicateOperationId = new Specification();
        $specDuplicateOperationId->openapi = new OA\OpenApi(version: '3.1.0');
        $specDuplicateOperationId->info = new OA\Info(title: 'T', version: '1.0');
        $specDuplicateOperationId->operations[] = new OA\Operation(path: '/a', method: 'get', operationId: 'getItem');
        $specDuplicateOperationId->operations[] = new OA\Operation(path: '/b', method: 'get', operationId: 'getItem');

        yield 'duplicate operationId' => [
            new OpenApi31Compiler(),
            $specDuplicateOperationId,
            'OA\Operation(method: "get", operationId: "getItem") shares its operationId with another operation; operationId must be unique',
        ];

        $specBadResponseKey = new Specification();
        $specBadResponseKey->openapi = new OA\OpenApi(version: '3.1.0');
        $specBadResponseKey->info = new OA\Info(title: 'T', version: '1.0');
        $specBadResponseKey->operations[] = new OA\Operation(path: '/a', method: 'get', responses: [
            new OA\Response(response: 'Default', description: 'misspelled'),
        ]);

        yield 'invalid response key' => [
            new OpenApi31Compiler(),
            $specBadResponseKey,
            'OA\Response(response: "Default") is not "default", an HTTP status code or a range such as "2XX"',
        ];

        $specBadSchemaType = new Specification();
        $specBadSchemaType->openapi = new OA\OpenApi(version: '3.1.0');
        $specBadSchemaType->info = new OA\Info(title: 'T', version: '1.0');
        $specBadSchemaType->schemas[] = new OA\Schema(schema: 'Typo', type: 'strig');

        yield 'unknown schema type' => [
            new OpenApi31Compiler(),
            $specBadSchemaType,
            'OA\Schema(component: "Typo") has unknown type "strig", expecting one of string, number, integer, boolean, array, object, null',
        ];
    }

    // --- input validation ---

    /**
     * In the `responses` bucket `Response::$response` is the component name, so
     * `components.responses.product` is a name rather than a malformed status code. Position
     * is the only thing that distinguishes the two — `isRoot()` is true for both.
     */
    public function testComponentResponseKeyIsNotValidatedAsStatusCode(): void
    {
        $spec = new Specification();
        $spec->openapi = new OA\OpenApi(version: '3.1.0');
        $spec->info = new OA\Info(title: 'T', version: '1.0');
        $spec->responses[] = new OA\Response(response: 'product', description: 'a reusable response');

        $messages = array_column((new OpenApi31Compiler())->validate($spec), 'message');

        $this->assertEmpty(array_filter($messages, fn (string $m): bool => str_contains($m, 'Invalid response')));
    }

    /**
     * An operation with neither a path nor a webhook reaches no document, so its id takes no
     * part in uniqueness. Hybrid mode produces exactly one of these per webhook.
     */
    public function testUnemittedOperationDoesNotCollide(): void
    {
        $spec = new Specification();
        $spec->openapi = new OA\OpenApi(version: '3.1.0');
        $spec->info = new OA\Info(title: 'T', version: '1.0');
        $spec->operations[] = new OA\Operation(webhook: 'ev', method: 'post', operationId: 'new-pet');
        $spec->operations[] = new OA\Operation(method: 'post', operationId: 'new-pet');

        $messages = array_column((new OpenApi31Compiler())->validate($spec), 'message');

        $this->assertEmpty(array_filter($messages, fn (string $m): bool => str_contains($m, 'operationId must be unique')));
    }

    public function testValidSchemaTypesAreAccepted(): void
    {
        $spec = new Specification();
        $spec->openapi = new OA\OpenApi(version: '3.1.0');
        $spec->info = new OA\Info(title: 'T', version: '1.0');
        $spec->schemas[] = new OA\Schema(schema: 'Ok', type: ['string', 'null']);

        $messages = array_column((new OpenApi31Compiler())->validate($spec), 'message');

        $this->assertEmpty(array_filter($messages, fn (string $m): bool => str_contains($m, 'unknown type')));
    }

    public function testARequiredPathParameterIsNotReported(): void
    {
        $spec = $this->createSpecification();
        $spec->parameters[] = new OA\Parameter\Path(parameter: 'id', name: 'id');
        $spec->parameters[] = new OA\Parameter(parameter: 'q', name: 'q', in: 'query', required: false);

        $messages = array_column((new OpenApi31Compiler())->validate($spec), 'message');

        $this->assertEmpty(array_filter($messages, static fn (string $message): bool => str_starts_with($message, 'Path parameter')));
    }

    public function test30ReportsSchemaDiagnosticsOnce(): void
    {
        $spec = new Specification();
        $spec->openapi = new OA\OpenApi(version: '3.0.0');
        $spec->info = new OA\Info(title: 'T', version: '1.0');
        $spec->operations[] = new OA\Operation(path: '/p', method: 'get');
        $spec->schemas[] = new OA\Schema(schema: 'Bad', type: 'array');

        $messages = array_column((new OpenApi30Compiler())->validate($spec), 'message');

        $this->assertCount(1, array_filter($messages, fn (string $m): bool => str_contains($m, 'has type "array" but no items')));
    }

    /**
     * The keys an operation is written under in its path item, or null where it is left out.
     *
     * @return iterable<string, array{CompilerInterface, string, list<string>|null}>
     */
    public static function operationMethodProvider(): iterable
    {
        foreach (['3.0' => new OpenApi30Compiler(), '3.1' => new OpenApi31Compiler(), '3.2' => new OpenApi32Compiler()] as $version => $compiler) {
            yield "{$version} trace" => [$compiler, 'trace', ['trace']];
            yield "{$version} query" => [$compiler, 'query', $version === '3.2' ? ['query'] : null];
            yield "{$version} unknown" => [$compiler, 'frobnicate', $version === '3.2' ? ['additionalOperations', 'FROBNICATE'] : null];
            yield "{$version} not a token" => [$compiler, 'not a method', null];
        }
    }

    /**
     * @param list<string>|null $keys
     */
    #[DataProvider('operationMethodProvider')]
    public function testOperationMethodsPerVersion(CompilerInterface $compiler, string $method, ?array $keys): void
    {
        $spec = $this->createSpecification($compiler->getVersion());
        $spec->operations[] = new OA\Operation(path: '/p', method: $method, responses: [new OA\Response(response: 200, description: 'ok')]);
        $spec->operations[] = new OA\Operation(webhook: 'hook', method: $method, responses: [new OA\Response(response: 200, description: 'ok')]);

        $messages = array_column($compiler->validate($spec), 'message');
        $document = $compiler->compile($spec);
        $warning = "uses method \"{$method}\", not supported in OpenAPI " . substr($compiler->getVersion(), 0, 3) . ', omitted';
        $at = fn (array $item): mixed => array_reduce($keys ?? [], fn (mixed $carry, string $key): mixed => is_array($carry) ? $carry[$key] ?? null : null, $item);

        if ($keys === null) {
            $this->assertArrayNotHasKey('/p', (array) ($document['paths'] ?? []));
            $this->assertArrayNotHasKey('hook', (array) ($document['webhooks'] ?? []));
        } else {
            $this->assertIsArray($at($document['paths']['/p']));
            if (!$compiler instanceof OpenApi30Compiler) {
                $this->assertIsArray($at($document['webhooks']['hook']));
            }
        }
        $this->assertCount($keys === null ? 2 : 0, array_filter($messages, fn (string $m): bool => str_contains($m, $warning)));
    }

    /**
     * 3.2 keeps the request body of a method without a field of its own, since HTTP leaves it to the
     * method. Earlier versions leave out the whole operation.
     */
    public function test32KeepsTheRequestBodyOfAnAdditionalOperation(): void
    {
        $spec = $this->createSpecification('3.2.0');
        $spec->operations[] = new OA\Operation(
            path: '/files/{name}',
            method: 'COPY',
            requestBody: new OA\RequestBody(content: [new OA\MediaType\Json(schema: new OA\Schema(type: 'object'))]),
            responses: [new OA\Response(response: 201, description: 'copied')],
        );

        $compiler = new OpenApi32Compiler();
        $messages = array_column($compiler->validate($spec), 'message');
        $item = $compiler->compile($spec)['paths']['/files/{name}'];

        $this->assertSame(['additionalOperations'], array_keys($item));
        $this->assertArrayHasKey('requestBody', $item['additionalOperations']['COPY']);
        $this->assertSame([], array_filter($messages, fn (string $message): bool => str_contains($message, 'COPY') || str_contains($message, 'copy')));
    }

    public function test32KeepsTheRequestBodyOfAQueryOperation(): void
    {
        $spec = $this->createSpecification('3.2.0');
        $spec->operations[] = new OA\Operation(
            path: '/search',
            method: OA\HttpMethod::Query,
            requestBody: new OA\RequestBody(content: [new OA\MediaType\Json(schema: new OA\Schema(type: 'object'))]),
            responses: [new OA\Response(response: 200, description: 'ok')],
        );

        $compiler = new OpenApi32Compiler();
        $messages = array_column($compiler->validate($spec), 'message');

        $this->assertArrayHasKey('requestBody', $compiler->compile($spec)['paths']['/search']['query']);
        $this->assertSame([], array_filter($messages, fn (string $m): bool => str_starts_with($m, 'Request body not supported')));
    }

    /**
     * 3.2 writes the media type's items and the encodings by position, nested ones included;
     * earlier versions leave them out with a warning each.
     */
    #[DataProvider('compilerProvider')]
    public function testWritesMediaTypesByItem(CompilerInterface $compiler, string $version): void
    {
        $spec = $this->createSpecification($version);
        $spec->operations[] = new OA\Operation(
            path: '/batch',
            method: 'post',
            requestBody: new OA\RequestBody(content: [
                new OA\MediaType(
                    mediaType: 'multipart/mixed',
                    schema: new OA\Schema(type: 'array', items: new OA\Schema(type: 'string', format: 'binary'), prefixItems: [new OA\Schema(type: 'object')]),
                    prefixEncoding: [new OA\Encoding(contentType: 'application/json')],
                    itemEncoding: new OA\Encoding(),
                ),
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    encoding: [new OA\Encoding(encoding: 'album', contentType: 'multipart/mixed', encodings: [new OA\Encoding(encoding: 'cover', contentType: 'image/png')])],
                ),
                new OA\MediaType(mediaType: 'application/jsonl', itemSchema: new OA\Schema(type: 'object')),
            ]),
            responses: [new OA\Response(response: 200, description: 'ok')],
        );

        $messages = array_column($compiler->validate($spec), 'message');
        $content = $compiler->compile($spec)['paths']['/batch']['post']['requestBody']['content'];

        if ($version === '3.2.0') {
            $this->assertEquals([['contentType' => 'application/json']], $content['multipart/mixed']['prefixEncoding']);
            $this->assertEquals(new \stdClass(), $content['multipart/mixed']['itemEncoding']);
            $this->assertSame(['cover' => ['contentType' => 'image/png']], $content['multipart/form-data']['encoding']['album']['encoding']);
            $this->assertSame(['type' => 'object'], $content['application/jsonl']['itemSchema']);
            $this->assertSame([], array_values(array_filter($messages, fn (string $message): bool => str_contains($message, 'not supported in OpenAPI'))));

            return;
        }

        $short = substr($version, 0, 3);
        $this->assertSame(['schema'], array_keys($content['multipart/mixed']));
        $this->assertSame(['contentType' => 'multipart/mixed'], $content['multipart/form-data']['encoding']['album']);
        $this->assertEquals(new \stdClass(), $content['application/jsonl']);
        $this->assertEqualsCanonicalizing([
            "OA\\MediaType(mediaType: \"multipart/mixed\") uses prefixEncoding, not supported in OpenAPI {$short}, omitted",
            "OA\\MediaType(mediaType: \"multipart/mixed\") uses itemEncoding, not supported in OpenAPI {$short}, omitted",
            "OA\\Encoding(encoding: \"album\") uses encodings, not supported in OpenAPI {$short}, omitted",
            "OA\\MediaType(mediaType: \"application/jsonl\") uses itemSchema, not supported in OpenAPI {$short}, omitted",
        ], array_values(array_filter($messages, fn (string $message): bool => str_starts_with($message, 'OA\\MediaType') || str_starts_with($message, 'OA\\Encoding'))));
    }

    /**
     * Encodings by position exclude `encoding` by name and need items to address; a name on one is
     * not written.
     */
    public function test32ChecksEncodingsByPosition(): void
    {
        $spec = $this->createSpecification('3.2.0');
        $spec->operations[] = new OA\Operation(
            path: '/upload',
            method: 'post',
            requestBody: new OA\RequestBody(content: [
                new OA\MediaType(
                    mediaType: 'multipart/related',
                    schema: new OA\Schema(type: 'object'),
                    encoding: [new OA\Encoding(encoding: 'meta', contentType: 'application/json')],
                    itemEncoding: new OA\Encoding(encoding: 'part', contentType: 'image/png'),
                ),
                new OA\MediaType(mediaType: 'multipart/mixed', schema: new OA\Schema(ref: '#/components/schemas/Parts'), prefixEncoding: [new OA\Encoding()]),
                new OA\MediaType(mediaType: 'multipart/byteranges', itemSchema: new OA\Schema(type: 'string'), itemEncoding: new OA\Encoding()),
            ]),
            responses: [new OA\Response(response: 200, description: 'ok')],
        );

        $compiler = new OpenApi32Compiler();
        $diagnostics = $compiler->validate($spec);

        $this->assertSame([
            ['level' => 'error', 'message' => 'OA\MediaType(mediaType: "multipart/related") uses encoding beside prefixEncoding or itemEncoding, which exclude each other'],
            ['level' => 'error', 'message' => 'OA\MediaType(mediaType: "multipart/related") uses prefixEncoding or itemEncoding without itemSchema or an array schema'],
            ['level' => 'warning', 'message' => 'OA\Encoding(encoding: "part") is addressed by position in OA\MediaType(mediaType: "multipart/related"), its name ignored'],
        ], array_values(array_filter($diagnostics, fn (array $entry): bool => str_contains($entry['message'], 'MediaType(mediaType: "multipart/') || str_contains($entry['message'], 'Encoding "'))));
        $this->assertSame(['contentType' => 'image/png'], $compiler->compile($spec)['paths']['/upload']['post']['requestBody']['content']['multipart/related']['itemEncoding']);
    }

    #[DataProvider('validationProvider')]
    public function testValidation(CompilerInterface $compiler, Specification $specification, string $expectedMessage): void
    {
        $diagnostics = $compiler->validate($specification);
        $messages = array_column($diagnostics, 'message');

        $this->assertContains($expectedMessage, $messages);
    }

    /**
     * @return iterable<string, array{\Closure(): array{OA\AbstractAttribute, list<int|string>}}>
     */
    public static function unnamedEncodingProvider(): iterable
    {
        $content = static fn (): array => [new OA\MediaType(mediaType: 'multipart/form-data', encoding: [
            new OA\Encoding(encoding: 'avatar', contentType: 'image/png'),
            new OA\Encoding(contentType: 'text/plain'),
        ])];
        $operation = static fn (array $arguments): OA\Operation => (new OA\Operation(...['path' => '/upload', 'method' => 'post', 'operationId' => 'upload', ...$arguments]))
            ->setReflector(new \ReflectionClass(OA\Info::class));
        $ok = static fn (array $arguments = []): OA\Response => new OA\Response(...['response' => 200, 'description' => 'ok', ...$arguments]);

        yield "an operation's request body" => [static function () use ($operation, $content, $ok): array {
            $holder = $operation(['requestBody' => new OA\RequestBody(content: $content()), 'responses' => [$ok()]]);

            return [
                $holder,
                ['paths', '/upload', 'post', 'requestBody', 'content', 'multipart/form-data'],
            ];
        }];
        yield 'a request body component' => [static function () use ($content): array {
            $holder = (new OA\RequestBody(content: $content(), component: 'Upload'))->setReflector(new \ReflectionClass(OA\Info::class));

            return [
                $holder,
                ['components', 'requestBodies', 'Upload', 'content', 'multipart/form-data'],
            ];
        }];
        yield "a header's content" => [static function () use ($operation, $content, $ok): array {
            $holder = $operation(['responses' => [$ok(['headers' => [new OA\Header(header: 'X-Part', content: $content())]])]]);

            return [
                $holder,
                ['paths', '/upload', 'post', 'responses', 200, 'headers', 'X-Part', 'content', 'multipart/form-data'],
            ];
        }];
    }

    /**
     * An encoding without a name is reported at the declared attribute that holds it, wherever its
     * media type sits, and left out beside the named ones.
     *
     * @param \Closure(): array{OA\AbstractAttribute, list<int|string>} $place the holder, and the path to the media type in the document
     */
    #[DataProvider('unnamedEncodingProvider')]
    public function testAnUnnamedEncodingIsReportedAtItsHolder(\Closure $place): void
    {
        [$holder, $path] = $place();
        $spec = $this->createSpecification('3.1.0');
        $spec->add($holder);

        $compiler = new OpenApi31Compiler();
        $errors = array_values(array_filter($compiler->validate($spec), fn (array $entry): bool => str_contains($entry['message'], 'key field encoding')));
        $mediaType = $compiler->compile($spec);
        foreach ($path as $key) {
            $mediaType = $mediaType[$key];
        }

        $this->assertSame([['level' => 'error', 'message' => 'OA\Encoding is missing the key field encoding, omitted in ' . $holder->getSourceLocation()]], $errors);
        $this->assertSame(['avatar' => ['contentType' => 'image/png']], $mediaType['encoding']);
    }

    /**
     * The augmenter sets it; a `Specification` that skips the augmenter has nothing to key it by.
     */
    public function testAMediaTypeWithoutATypeIsReportedAndOmitted(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->operations[] = new OA\Operation(path: '/p', method: 'get', responses: [new OA\Response(response: 200, description: 'ok', content: [
            new OA\MediaType(schema: new OA\Schema(type: 'string')),
            new OA\MediaType\Xml(schema: new OA\Schema(type: 'string')),
        ])]);

        $compiler = new OpenApi31Compiler();
        $messages = array_column($compiler->validate($spec), 'message');

        $this->assertCount(1, array_filter($messages, static fn (string $message): bool => str_starts_with($message, 'OA\MediaType is missing the key field mediaType')));
        $this->assertSame(['application/xml'], array_keys($compiler->compile($spec)['paths']['/p']['get']['responses'][200]['content']));
    }

    public function testARepeatedMediaTypeKeepsTheLastWithAWarning(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->operations[] = new OA\Operation(path: '/p', method: 'post', requestBody: new OA\RequestBody(content: [
            new OA\MediaType\Json(schema: new OA\Schema(type: 'string')),
            new OA\MediaType\Json(schema: new OA\Schema(type: 'integer')),
        ]), responses: [new OA\Response(response: 204, description: 'done')]);

        $compiler = new OpenApi31Compiler();
        $messages = array_column($compiler->validate($spec), 'message');

        $this->assertCount(1, array_filter($messages, static fn (string $message): bool => str_starts_with($message, 'OA\MediaType\Json(mediaType: "application/json") is declared more than once in one content, the last one kept')));
        $this->assertSame('integer', $compiler->compile($spec)['paths']['/p']['post']['requestBody']['content']['application/json']['schema']['type']);
    }

    public function testOperationWithoutAMethodIsReportedAndOmitted(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->operations[] = new OA\Operation(path: '/p', requestBody: new OA\RequestBody(description: 'body'), responses: [new OA\Response(response: 200, description: 'ok')]);
        $spec->operations[] = new OA\Operation(webhook: 'hook', responses: [new OA\Response(response: 200, description: 'ok')]);

        $compiler = new OpenApi31Compiler();
        $messages = array_column($compiler->validate($spec), 'message');
        $document = $compiler->compile($spec);

        $this->assertNull($spec->operations[0]->method);
        $this->assertArrayNotHasKey('paths', $document);
        $this->assertArrayNotHasKey('webhooks', $document);
        $this->assertCount(2, array_filter($messages, fn (string $m): bool => str_starts_with($m, 'OA\Operation(') && str_ends_with($m, ') has no method, omitted')));
        $this->assertSame([], array_filter($messages, fn (string $m): bool => str_starts_with($m, 'Request body not supported')));
    }

    public function testACallbackOperationWithoutAMethodIsReportedAndOmitted(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->operations[] = new OA\Operation\Post(path: '/p', responses: [new OA\Response(response: 200, description: 'ok')], callbacks: [
            'onEvent' => new OA\Callback(expression: '{$request.body#/url}', operations: [
                new OA\Operation(responses: [new OA\Response(response: 200, description: 'ok')]),
                new OA\Operation\Post(responses: [new OA\Response(response: 200, description: 'received')]),
            ]),
        ]);

        $compiler = new OpenApi31Compiler();
        $messages = array_column($compiler->validate($spec), 'message');

        $this->assertCount(1, array_filter($messages, static fn (string $message): bool => str_ends_with($message, ' in a callback has no method, omitted')));
        $this->assertSame(['post'], array_keys($compiler->compile($spec)['paths']['/p']['post']['callbacks']['onEvent']['{$request.body#/url}']));
    }

    public function testACallbackWithoutAnExpressionIsReportedAndOmitted(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->callbacks[] = new OA\Callback(component: 'onEvent');
        $spec->operations[] = new OA\Operation\Post(path: '/p', responses: [new OA\Response(response: 200, description: 'ok')], callbacks: [
            'onEvent' => new OA\Callback(operations: [new OA\Operation\Post()]),
        ]);

        $compiler = new OpenApi31Compiler();
        $messages = array_column($compiler->validate($spec), 'message');
        $document = $compiler->compile($spec);

        $this->assertCount(2, array_filter($messages, static fn (string $message): bool => str_starts_with($message, 'OA\Callback') && str_contains($message, ' is missing the key field expression, omitted')));
        $this->assertArrayNotHasKey('callbacks', $document['paths']['/p']['post']);
        $this->assertArrayNotHasKey('callbacks', $document['components'] ?? []);
    }

    /**
     * @return iterable<string, array{CompilerInterface, array<string, mixed>, int}>
     */
    public static function callbackMethods(): iterable
    {
        yield '3.1' => [new OpenApi31Compiler(), [], 1];
        yield '3.2' => [new OpenApi32Compiler(), ['additionalOperations' => ['COPY' => ['responses' => ['200' => ['description' => 'copied']]]]], 0];
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[DataProvider('callbackMethods')]
    public function testACallbackOperationIsWrittenAsAPathsIs(CompilerInterface $compiler, array $expected, int $warnings): void
    {
        $spec = $this->createSpecification($compiler->getVersion());
        $spec->callbacks[] = new OA\Callback(expression: '{$request.body#/url}', operations: [
            new OA\Operation(method: 'COPY', responses: [new OA\Response(response: 200, description: 'copied')]),
        ], component: 'onCopy');

        $messages = array_column($compiler->validate($spec), 'message');

        // once, as a callback's: the operation has no path to be reported under
        $this->assertCount($warnings, array_filter($messages, static fn (string $message): bool => str_contains($message, 'uses method "copy", not supported')));
        $this->assertCount($warnings, array_filter($messages, static fn (string $message): bool => str_contains($message, ' in a callback uses method "copy", not supported')));
        $this->assertEquals($expected ?: new \stdClass(), $compiler->compile($spec)['components']['callbacks']['onCopy']['{$request.body#/url}']);
    }

    public function testExtensionsBesideACallbackRefAreReportedAndOmitted(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->operations[] = new OA\Operation\Post(path: '/p', responses: [new OA\Response(response: 200, description: 'ok')], callbacks: [
            'onEvent' => new OA\Callback(ref: '#/components/callbacks/onEvent', x: ['internal' => true]),
        ]);

        $compiler = new OpenApi31Compiler();
        $messages = array_column($compiler->validate($spec), 'message');

        $this->assertCount(1, array_filter($messages, static fn (string $message): bool => str_starts_with($message, 'OA\Callback extensions are not written beside $ref, omitted')));
        $this->assertSame(['$ref' => '#/components/callbacks/onEvent'], $compiler->compile($spec)['paths']['/p']['post']['callbacks']['onEvent']);
    }

    // --- x- extensions ---

    public function testExtensionsEmitted(): void
    {
        $result = $this->compileSchemaArray(
            new OpenApi31Compiler(),
            new OA\Schema(schema: 'Ext', type: 'object', x: ['custom' => 'value', 'flag' => true]),
        );

        $this->assertEquals('value', $result['x-custom']);
        $this->assertTrue($result['x-flag']);
    }

    // --- Composition ---

    public function testAllOfCompiled(): void
    {
        $result = $this->compileSchemaArray(
            new OpenApi31Compiler(),
            new OA\Schema(
                schema: 'Dog',
                allOf: [
                    new OA\Schema(ref: '#/components/schemas/Pet'),
                    new OA\Schema(type: 'object', properties: [new OA\Property(property: 'breed', schema: new OA\Schema(type: 'string'))]),
                ],
            ),
        );

        $this->assertCount(2, $result['allOf']);
        $this->assertEquals('#/components/schemas/Pet', $result['allOf'][0]['$ref']);
        $this->assertArrayHasKey('properties', $result['allOf'][1]);
    }

    // --- Discriminator ---

    public function testDiscriminatorCompiled(): void
    {
        $result = $this->compileSchemaArray(
            new OpenApi31Compiler(),
            new OA\Schema(
                schema: 'Pet',
                oneOf: [
                    new OA\Schema(ref: '#/components/schemas/Dog'),
                    new OA\Schema(ref: '#/components/schemas/Cat'),
                ],
                discriminator: new OA\Discriminator(propertyName: 'petType', mapping: ['dog' => '#/components/schemas/Dog']),
            ),
        );

        $this->assertEquals('petType', $result['discriminator']['propertyName']);
        $this->assertEquals(['dog' => '#/components/schemas/Dog'], $result['discriminator']['mapping']);
    }

    // --- Security (raw array BC) ---

    public function testSecurityWithRequirementDto(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->openapi->security = [
            new OA\Security\Requirement(scheme: 'bearerAuth'),
            new OA\Security\Requirement(schemes: ['oauth2' => ['read', 'write'], 'apiKey' => []]),
        ];

        $output = (new OpenApi31Compiler())->compile($spec);

        $this->assertCount(2, $output['security']);
        $this->assertEquals(['bearerAuth' => []], $output['security'][0]);
        $this->assertEquals(['oauth2' => ['read', 'write'], 'apiKey' => []], $output['security'][1]);
    }

    public function testSecurityWithRawArrayBc(): void
    {
        $spec = $this->createSpecification('3.1.0');
        /* @phpstan-ignore assign.propertyType (intentionally testing BC with raw arrays) */
        $spec->openapi->security = [
            new OA\Security\Requirement(scheme: 'bearerAuth'),
            ['oauth2' => ['read', 'write']],
        ];

        $output = (new OpenApi31Compiler())->compile($spec);

        $this->assertCount(2, $output['security']);
        $this->assertEquals(['bearerAuth' => []], $output['security'][0]);
        $this->assertEquals(['oauth2' => ['read', 'write']], $output['security'][1]);
    }

    /**
     * The "no authentication" option is a requirement naming no scheme, and still an object.
     */
    public function testAnEmptySecurityRequirementIsAnObject(): void
    {
        $spec = $this->createSpecification('3.1.0');
        /* @phpstan-ignore assign.propertyType (intentionally testing BC with raw arrays) */
        $spec->openapi->security = [
            new OA\Security\Requirement(scheme: 'bearerAuth'),
            new OA\Security\Requirement(),
            [],
        ];

        $output = (new OpenApi31Compiler())->compile($spec);

        $this->assertEquals([['bearerAuth' => []], new \stdClass(), new \stdClass()], $output['security']);
    }

    /**
     * @return iterable<string, array{CompilerInterface, string}>
     */
    public static function compilerProvider(): iterable
    {
        yield '3.0' => [new OpenApi30Compiler(), '3.0.0'];
        yield '3.1' => [new OpenApi31Compiler(), '3.1.0'];
        yield '3.2' => [new OpenApi32Compiler(), '3.2.0'];
    }

    /**
     * A media type with nothing but its type is `application/json: {}`, not a list.
     */
    #[DataProvider('compilerProvider')]
    public function testAnEmptyMediaTypeIsAnObject(CompilerInterface $compiler, string $version): void
    {
        $spec = $this->createSpecification($version);
        $spec->operations[] = new OA\Operation\Get(path: '/ping', responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\MediaType(mediaType: 'application/json')),
        ]);

        $output = $compiler->compile($spec);

        $this->assertEquals(new \stdClass(), $output['paths']['/ping']['get']['responses'][200]['content']['application/json']);
    }

    // --- Undefined vs null on mixed properties ---

    public function testUnnamedSchemaIsOmittedFromComponents(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->schemas[] = new OA\Schema(schema: 'Thing');
        $spec->schemas[] = new OA\Schema(type: 'string');

        $output = (new OpenApi31Compiler())->compile($spec);

        $this->assertSame(['Thing'], array_keys($output['components']['schemas']));
    }

    /**
     * A positional fallback would key the bucket by integer, which serializes as a JSON array
     * where OpenAPI requires a map — and nothing could reference the entry anyway.
     */
    public function testUnnamedComponentsAreOmittedFromEveryBucket(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->responses[] = new OA\Response(response: 'Named', description: 'ok');
        $spec->responses[] = new OA\Response(description: 'nameless');
        $spec->headers[] = new OA\Header(header: 'Named', description: 'ok');
        $spec->headers[] = new OA\Header(description: 'nameless');
        $spec->examples[] = new OA\Example(example: 'Named', value: 'ok');
        $spec->examples[] = new OA\Example(value: 'nameless');
        $spec->links[] = new OA\Link(link: 'Named', operationId: 'getThing');
        $spec->links[] = new OA\Link(operationId: 'getThing');

        $components = (new OpenApi31Compiler())->compile($spec)['components'];

        foreach (['responses', 'headers', 'examples', 'links'] as $bucket) {
            $this->assertSame(['Named'], array_keys($components[$bucket]), $bucket);
        }
    }

    /**
     * The same rule one level down: an integer key would serialize the map as a JSON array,
     * which OpenAPI allows in none of these positions.
     */
    public function testUnnamedNestedEntriesAreOmittedFromEveryMap(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->operations[] = new OA\Operation(path: '/p', method: 'get', responses: [
            new OA\Response(response: 200, description: 'ok', headers: [
                new OA\Header(header: 'Named', description: 'kept'),
                new OA\Header(description: 'nameless'),
            ], content: [
                new OA\MediaType(mediaType: 'application/json', examples: [
                    new OA\Example(example: 'Named', value: 'kept'),
                    new OA\Example(value: 'nameless'),
                ], encoding: [
                    new OA\Encoding(encoding: 'Named'),
                    new OA\Encoding(),
                ]),
            ], links: [
                new OA\Link(link: 'Named', operationId: 'other'),
                new OA\Link(operationId: 'other'),
            ]),
        ]);

        $response = (new OpenApi31Compiler())->compile($spec)['paths']['/p']['get']['responses'][200];
        $mediaType = $response['content']['application/json'];

        $this->assertSame(['Named'], array_keys($response['headers']), 'headers');
        $this->assertSame(['Named'], array_keys($response['links']), 'links');
        $this->assertSame(['Named'], array_keys($mediaType['examples']), 'examples');
        $this->assertSame(['Named'], array_keys($mediaType['encoding']), 'encoding');
    }

    /**
     * A link used to fall back to the id of the operation it points at, which names it after
     * its target and collides as soon as two links share one.
     */
    public function testNestedLinkIsNotNamedAfterItsOperationId(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->operations[] = new OA\Operation(path: '/p', method: 'get', responses: [
            new OA\Response(response: 200, description: 'ok', links: [
                new OA\Link(operationId: 'getThing'),
            ]),
        ]);

        $response = (new OpenApi31Compiler())->compile($spec)['paths']['/p']['get']['responses'][200];

        $this->assertArrayNotHasKey('links', $response);
    }

    /**
     * The second wins, as a map key must. Silently is what makes it worth reporting.
     */
    public function testDuplicateComponentKeyKeepsTheLast(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->responses[] = new OA\Response(response: 'Dup', description: 'first');
        $spec->responses[] = new OA\Response(response: 'Dup', description: 'second');

        $compiler = new OpenApi31Compiler();
        $components = $compiler->compile($spec)['components'];

        $this->assertSame(['Dup'], array_keys($components['responses']));
        $this->assertSame('second', $components['responses']['Dup']['description']);
    }

    public function testUnnamedPropertyIsOmittedFromSchema(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->schemas[] = new OA\Schema(schema: 'Thing', properties: [
            new OA\Property(property: 'ok', schema: new OA\Schema(type: 'string')),
            new OA\Property(schema: new OA\Schema(type: 'integer')),
        ]);

        $output = (new OpenApi31Compiler())->compile($spec);

        $this->assertSame(['ok'], array_keys($output['components']['schemas']['Thing']['properties']));
    }

    /**
     * @return iterable<string, array{0: \Closure(Specification, mixed): void, 1: \Closure(array<string, mixed>): array<string, mixed>, 2: string}>
     */
    public static function nullableValueProvider(): iterable
    {
        yield 'Example' => [
            function (Specification $spec, mixed $value): void {
                $spec->examples[] = new OA\Example(example: 'nothing', summary: 'No value', value: $value);
            },
            fn (array $output) => $output['components']['examples']['nothing'],
            'value',
        ];

        yield 'Link' => [
            function (Specification $spec, mixed $value): void {
                $spec->links[] = new OA\Link(link: 'empty', operationId: 'getUser', requestBody: $value);
            },
            fn (array $output) => $output['components']['links']['empty'],
            'requestBody',
        ];
    }

    #[DataProvider('nullableValueProvider')]
    public function testNullValueIsEmitted(\Closure $build, \Closure $extract, string $key): void
    {
        $spec = $this->createSpecification('3.1.0');
        $build($spec, null);

        $result = $extract((new OpenApi31Compiler())->compile($spec));

        $this->assertArrayHasKey($key, $result);
        $this->assertNull($result[$key]);
    }

    #[DataProvider('nullableValueProvider')]
    public function testUnsetValueIsOmitted(\Closure $build, \Closure $extract, string $key): void
    {
        $spec = $this->createSpecification('3.1.0');
        $build($spec, Undefined::UNDEFINED);

        $result = $extract((new OpenApi31Compiler())->compile($spec));

        $this->assertArrayNotHasKey($key, $result);
    }

    /**
     * @return iterable<string, array{0: \Closure(Specification, mixed): void, 1: \Closure(array<string, mixed>): array<string, mixed>}>
     */
    public static function exampleValueProvider(): iterable
    {
        yield 'MediaType' => [
            function (Specification $spec, mixed $example): void {
                $spec->responses[] = new OA\Response(
                    response: 'Empty',
                    description: 'No results',
                    content: [new OA\MediaType(mediaType: 'application/json', example: $example)],
                );
            },
            fn (array $output) => $output['components']['responses']['Empty']['content']['application/json'],
        ];

        yield 'Parameter' => [
            function (Specification $spec, mixed $example): void {
                $spec->parameters[] = new OA\Parameter(parameter: 'q', name: 'q', in: 'query', example: $example);
            },
            fn (array $output) => $output['components']['parameters']['q'],
        ];

        yield 'Header' => [
            function (Specification $spec, mixed $example): void {
                $spec->headers[] = new OA\Header(header: 'X-Empty', example: $example);
            },
            fn (array $output) => $output['components']['headers']['X-Empty'],
        ];
    }

    /**
     * An explicitly declared `example: []` is a real, meaningful value — "the example is an
     * empty list" — and must survive compilation distinctly from not declaring an example at
     * all. filter() drops `[]` because that's the right call for the *derived* collections
     * (examples/encoding/headers/...) it shares this array with, so `example` itself has to
     * bypass it via withDefined() instead of going through the same array_filter() pass.
     */
    #[DataProvider('exampleValueProvider')]
    public function testExampleEmptyArrayIsEmitted(\Closure $build, \Closure $extract): void
    {
        $spec = $this->createSpecification('3.1.0');
        $build($spec, []);

        $result = $extract((new OpenApi31Compiler())->compile($spec));

        $this->assertArrayHasKey('example', $result);
        $this->assertSame([], $result['example']);
    }

    #[DataProvider('exampleValueProvider')]
    public function testExampleUnsetIsOmitted(\Closure $build, \Closure $extract): void
    {
        $spec = $this->createSpecification('3.1.0');
        $build($spec, Undefined::UNDEFINED);

        $result = $extract((new OpenApi31Compiler())->compile($spec));

        // a media type with nothing else set compiles to an object
        $this->assertArrayNotHasKey('example', (array) $result);
    }

    // --- 3.2 fields the Spec32 fixture cannot assert ---

    /**
     * `assertSpecEquals` compares maps order-independently, so the fixture cannot show that
     * `$self` sits directly below `openapi` the way the spec lists it.
     */
    public function test32SelfFollowsOpenapi(): void
    {
        $spec = $this->createSpecification('3.2.0');
        $spec->openapi->self = 'https://example.com/openapi.yaml';

        $output = (new OpenApi32Compiler())->compile($spec);

        $this->assertSame(['openapi', '$self'], array_slice(array_keys($output), 0, 2));
    }

    /**
     * Provoking these needs a document the 3.2 schema rejects, and `composer redocly` lints
     * every scratch fixture, so this one cannot become fixture material.
     */
    public function test32RejectsMutuallyExclusiveExampleValues(): void
    {
        $spec = $this->createSpecification('3.2.0');
        $spec->examples[] = new OA\Example(example: 'pet', value: 'Milo', dataValue: ['name' => 'Milo']);
        $spec->examples[] = new OA\Example(example: 'other', externalValue: 'https://example.com/milo.json', serializedValue: 'Milo');

        $entries = (new OpenApi32Compiler())->validate($spec);
        $messages = array_column($entries, 'message');

        $this->assertCount(2, $messages);
        $this->assertStringContainsString('value is mutually exclusive with dataValue and serializedValue', $messages[0]);
        $this->assertStringContainsString('serializedValue and externalValue are mutually exclusive', $messages[1]);
    }

    /**
     * Before 3.2, `dataValue` stands in for `value` only where neither `value` nor
     * `externalValue` is set. The fixture covers the case where it does.
     */
    public function test31KeepsValueOverDataValue(): void
    {
        $spec = $this->createSpecification('3.1.0');
        $spec->examples[] = new OA\Example(example: 'pet', value: 'Milo', dataValue: ['name' => 'Milo']);
        $spec->examples[] = new OA\Example(example: 'other', externalValue: 'https://example.com/milo.json', dataValue: ['name' => 'Milo']);

        $compiler = new OpenApi31Compiler();
        $messages = array_column($compiler->validate($spec), 'message');
        $examples = $compiler->compile($spec)['components']['examples'];

        $this->assertSame(['OA\Example(example: "pet") uses dataValue, not supported in OpenAPI 3.1, omitted', 'OA\Example(example: "other") uses dataValue, not supported in OpenAPI 3.1, omitted'], $messages);
        $this->assertSame('Milo', $examples['pet']['value']);
        $this->assertArrayNotHasKey('value', $examples['other']);
    }

    protected function createSpecification(string $version = '3.1.0'): Specification
    {
        $spec = new Specification();
        $spec->openapi = new OA\OpenApi(version: $version);
        $spec->info = new OA\Info(title: 'Test API', version: '1.0.0');

        return $spec;
    }

    /**
     * One Reference Object, with siblings, in each position that takes one.
     */
    protected function referencingSpecification(string $version): Specification
    {
        $spec = $this->createSpecification($version);
        $spec->operations[] = new OA\Operation(
            path: '/a',
            method: 'post',
            parameters: [new OA\Parameter(description: 'parameter', ref: '#/components/parameters/P', summary: 'summary')],
            requestBody: new OA\RequestBody(description: 'request body', ref: '#/components/requestBodies/B', summary: 'summary'),
            responses: [
                new OA\Response(response: 200, description: 'response', ref: '#/components/responses/R', summary: 'summary'),
                new OA\Response(
                    response: 201,
                    description: 'Created',
                    headers: [new OA\Header(header: 'X-H', description: 'header', ref: '#/components/headers/H', summary: 'summary')],
                    content: [new OA\MediaType\Json(examples: [new OA\Example(example: 'e', summary: 'summary', description: 'example', ref: '#/components/examples/E')])],
                    links: [new OA\Link(link: 'l', description: 'link', ref: '#/components/links/L', summary: 'summary')],
                ),
            ],
        );

        $spec->securitySchemes[] = new OA\Security\Scheme(description: 'security scheme', ref: 'https://example.com/schemes.yaml#/components/securitySchemes/api', component: 'shared', summary: 'summary');

        return $spec;
    }

    /**
     * An empty compiled schema comes back as a stdClass so it serialises as `{}` rather than
     * `[]` — see test30OmitsIfThenElse — so the union is real, not defensive.
     *
     * @return array<string, mixed>|\stdClass
     */
    protected function compileSchema(CompilerInterface $compiler, OA\Schema $schema): array|\stdClass
    {
        $spec = $this->createSpecification($compiler->getVersion());
        $spec->schemas[] = $schema;

        $output = $compiler->compile($spec);
        $compiled = $output['components']['schemas'][$schema->schema];
        $this->assertTrue(is_array($compiled) || $compiled instanceof \stdClass);

        return $compiled;
    }

    /**
     * compileSchema() for the majority of callers, which index into the result.
     *
     * @return array<string, mixed>
     */
    protected function compileSchemaArray(CompilerInterface $compiler, OA\Schema $schema): array
    {
        $compiled = $this->compileSchema($compiler, $schema);
        $this->assertIsArray($compiled);

        return $compiled;
    }
}
