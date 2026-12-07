<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Type;

use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Builder;
use OpenApi\Context;
use OpenApi\Generator;
use OpenApi\Loggers\Label;
use OpenApi\Processors\AugmentSchemas;
use OpenApi\Processors\MergeIntoOpenApi;
use OpenApi\Tests\Fixtures\Augmenter\CollectionClasses;
use OpenApi\Tests\Fixtures\Augmenter\CollectionItem;
use OpenApi\Tests\Fixtures\PHP\DocblockAndTypehintTypes;
use OpenApi\Tests\OpenApiTestCase;
use OpenApi\Type\SchemaType;
use OpenApi\Type\TypeResolver;
use OpenApi\Utils\Pipeline;
use PHPUnit\Framework\Attributes\DataProvider;

final class TypeResolverTest extends OpenApiTestCase
{
    /**
     * @return iterable<mixed>
     */
    public static function resolverAugmentCases(): iterable
    {
        $expectations = [
            OA\OpenApi::VERSION_3_0_0 => [
                'nothing' => '{ "property": "nothing" }',
                'string' => '{ "type": "string", "property": "string" }',
                'nullablestring' => '{ "type": "string", "nullable": true, "property": "nullableString" }',
                'nullablestringexplicit' => '{ "type": "string", "nullable": false, "property": "nullableStringExplicit" }',
                'nullablestringdocblock' => '{ "type": "string", "nullable": true, "property": "nullableStringDocblock" }',
                'nullablestringnative' => '{ "type": "string", "nullable": true, "property": "nullableStringNative" }',
                'stringarray' => '{ "type": "array", "items": { "type": "string" }, "property": "stringArray" }',
                'stringlist' => '{ "type": "array", "items": { "type": "string" }, "property": "stringList" }',
                'stringlistexplicit' => '{ "type": "array", "items": { "type": "string", "example": "foo" }, "property": "stringListExplicit" }',
                'nullablestringlist' => '{ "type": "array", "items": { "type": "string" }, "nullable": true, "property": "nullableStringList" }',
                'nullablestringlistunion' => '{ "type": "array", "items": { "type": "string" }, "nullable": true, "property": "nullableStringListUnion" }',
                'class' => '{ "$ref": "#/components/schemas/DocblockAndTypehintTypes" }',
                'genericclass' => '{ "$ref": "#/components/schemas/DocblockAndTypehintTypes" }',
                'nullableclass' => '{ "oneOf": [ { "$ref": "#/components/schemas/DocblockAndTypehintTypes" }, { "type": "object", "nullable": true, "enum": [null] } ], "property": "nullableClass" }',
                'namespacedglobalclass' => '{ "type": "string", "format": "date-time", "property": "namespacedGlobalClass" }',
                'nullablenamespacedglobalclass' => '{ "type": "string", "format": "date-time", "nullable": true, "property": "nullableNamespacedGlobalClass" }',
                'alsonullablenamespacedglobalclass' => '{ "type": "string", "format": "date-time", "nullable": true, "property": "alsoNullableNamespacedGlobalClass" }',
                'intrange' => '{ "type": "integer", "maximum": 10, "property": "intRange" }',
                'positiveint' => '{ "type": "integer", "minimum": 1, "property": "positiveInt" }',
                'nonzeroint' => '{ "type": "integer", "not": { "enum": [ 0 ] }, "property": "nonZeroInt" }',
                'negativeorpositiveint' => '{ "type": "integer", "not": { "enum": [ 0 ] }, "property": "negativeOrPositiveInt" }',
                'intrangeunion' => '{ "anyOf": [ { "type": "integer", "minimum": 1, "maximum": 5 }, { "type": "integer", "minimum": 10, "maximum": 20 } ], "property": "intRangeUnion" }',
                'nullableintrange' => '{ "type": "integer", "nullable": true, "minimum": 1, "maximum": 5, "property": "nullableIntRange" }',
                'nonfalsystring' => '{ "type": "string", "minLength": 1, "property": "nonFalsyString" }',
                'nullablenonemptystring' => '{ "type": "string", "nullable": true, "minLength": 1, "property": "nullableNonEmptyString" }',
                'nonemptystringlist' => '{ "type": "array", "items": { "type": "string", "minLength": 1 }, "property": "nonEmptyStringList" }',
                'nonemptystringorint' => '{ "oneOf": [ { "type": "integer" }, { "type": "string", "minLength": 1 } ], "property": "nonEmptyStringOrInt" }',
                'explicitminlength' => '{ "type": "string", "minLength": 0, "property": "explicitMinLength" }',
                'arrayshape' => '{ "type": "object", "properties": { "foo": { "type": "boolean" } }, "required": [ "foo" ], "property": "arrayShape" }',
                'optionalarrayshape' => '{ "type": "object", "properties": { "bar": { "type": "integer" }, "foo": { "type": "boolean" } }, "required": [ "foo" ], "property": "optionalArrayShape" }',
                'openarrayshape' => '{ "type": "object", "properties": { "foo": { "type": "boolean" } }, "required": [ "foo" ], "additionalProperties": {}, "property": "openArrayShape" }',
                'positionalarrayshape' => '{ "type": "array", "items": { "type": "integer" }, "property": "positionalArrayShape" }',
                'positionalarrayshapeexplicit' => '{ "type": "array", "items": { "type": "integer", "example": 42 }, "property": "positionalArrayShapeExplicit" }',
                'emptyarrayshape' => '{ "type": "array", "items": {}, "property": "emptyArrayShape" }',
                'objectarrayshape' => '{ "type": "object", "properties": { "nested": { "$ref": "#/components/schemas/DocblockAndTypehintTypes" }, "tags": { "type": "array", "items": { "type": "string" } } }, "required": [ "nested", "tags" ], "property": "objectArrayShape" }',
                'nestedarrayshape' => '{ "type": "object", "properties": { "a": { "type": "object", "properties": { "b": { "type": "integer" } }, "required": [ "b" ] } }, "required": [ "a" ], "property": "nestedArrayShape" }',
                'nullablememberarrayshape' => '{ "type": "object", "properties": { "foo": { "type": "string", "nullable": true } }, "required": [ "foo" ], "property": "nullableMemberArrayShape" }',
                'stringmap' => '{ "type": "object", "additionalProperties": { "type": "string" }, "property": "stringMap" }',
                'intkeyedmap' => '{ "type": "object", "additionalProperties": { "type": "string" }, "property": "intKeyedMap" }',
                'unmappablelist' => '{ "type": "array", "items": {}, "property": "unmappableList" }',
                'unmappablemap' => '{ "type": "object", "additionalProperties": {}, "property": "unmappableMap" }',
                'uniontype' => '{ "property": "unionType" }',
                'promotedstring' => '{ "type": "string", "property": "promotedString" }',
                'mixedunion' => '{ "example": "My value", "oneOf": [ { "type": "string" }, { "type": "array", "items": {} } ], "property": "mixedUnion" }',
                'getstring' => '{ "type": "string", "property": "getString" }',
                'paramdatetimelist' => '{ "type": "array", "items": { "type": "string", "format": "date-time" }, "property": "paramDateTimeList" }',
                'paramstringlist' => '{ "type": "array", "items": { "type": "string" }, "property": "paramStringList" }',
                'blah' => '{ "type": "string", "example": "My blah", "nullable": true, "property": "blah" }',
                'blah_values' => '{ "type": "array", "items": { "type": "string", "example": "hello" }, "nullable": true, "property": "blah_values" }',
                'oneofvar' => '{ "oneOf": [ { "type": "string" }, { "type": "bool" } ], "property": "oneOfVar" }',
                'oneoflist' => '{ "type": "array", "items": { "oneOf": [ { "type": "string" }, { "type": "bool" } ] }, "property": "oneOfList" }',
                'nullabletypedlistunion' => '{ "oneOf": [ { "$ref": "#/components/schemas/DocblockAndTypehintTypes" }, { "type": "array", "items": { "$ref": "#/components/schemas/DocblockAndTypehintTypes" } }, { "type": "object", "nullable": true, "enum": [null] } ], "property": "nullableTypedListUnion" }',
                'nullablenestedtypedlistunion' => '{ "oneOf": [ { "$ref": "#/components/schemas/DocblockAndTypehintTypes" }, { "type": "array", "items": { "$ref": "#/components/schemas/DocblockAndTypehintTypes" } }, { "type": "array", "items": { "type": "object", "additionalProperties": { "$ref": "#/components/schemas/DocblockAndTypehintTypes" } } }, { "type": "object", "nullable": true, "enum": [null] } ], "property": "nullableNestedTypedListUnion" }',
                'reflectionvalue' => '{ "example": true, "property": "reflectionValue" }',
                'intersectionvar' => '{ "allOf": [ { "$ref": "#/components/schemas/FirstInterface" }, { "$ref": "#/components/schemas/SecondInterface" } ], "property": "intersectionVar" }',
                'nestedoneof' => '{ "oneOf": [ { "type": "array", "items": { "$ref": "#/components/schemas/DocblockAndTypehintTypes" } }, { "type": "array", "items": { "type": "string" } } ], "property": "nestedOneOf" }',
                'nestedoneofwithitems' => '{ "type": "array", "items": { "oneOf": [ { "$ref": "#/components/schemas/DocblockAndTypehintTypes" }, { "type": "string" } ] }, "property": "nestedOneOfWithItems" }',
                'stdclass' => '{ "type": "object", "property": "stdClass" }',
                'nullablestdclass' => '{ "type": "object", "nullable": true, "property": "nullableStdClass" }',
            ],
            OA\OpenApi::VERSION_3_1_0 => [
                'nothing' => '{ "property": "nothing" }',
                'string' => '{ "type": "string", "property": "string" }',
                'nullablestring' => '{ "type": [ "string", "null" ], "property": "nullableString" }',
                'nullablestringexplicit' => '{ "type": "string", "property": "nullableStringExplicit" }',
                'nullablestringdocblock' => '{ "type": [ "string", "null" ], "property": "nullableStringDocblock" }',
                'nullablestringnative' => '{ "type": [ "string", "null" ], "property": "nullableStringNative" }',
                'stringarray' => '{ "type": "array", "items": { "type": "string" }, "property": "stringArray" }',
                'stringlist' => '{ "type": "array", "items": { "type": "string" }, "property": "stringList" }',
                'stringlistexplicit' => '{ "type": "array", "items": { "type": "string", "example": "foo" }, "property": "stringListExplicit" }',
                'nullablestringlist' => '{ "type": [ "array", "null" ], "items": { "type": "string" }, "property": "nullableStringList" }',
                'nullablestringlistunion' => '{ "type": [ "array", "null" ], "items": { "type": "string" }, "property": "nullableStringListUnion" }',
                'class' => '{ "$ref": "#/components/schemas/DocblockAndTypehintTypes" }',
                'genericclass' => '{ "$ref": "#/components/schemas/DocblockAndTypehintTypes" }',
                'nullableclass' => '{ "oneOf": [ { "$ref": "#/components/schemas/DocblockAndTypehintTypes" }, { "type": "null" } ], "property": "nullableClass" }',
                'namespacedglobalclass' => '{ "type": "string", "format": "date-time", "property": "namespacedGlobalClass" }',
                'nullablenamespacedglobalclass' => '{ "type": [ "string", "null" ], "format": "date-time", "property": "nullableNamespacedGlobalClass" }',
                'alsonullablenamespacedglobalclass' => '{ "type": [ "string", "null" ], "format": "date-time", "property": "alsoNullableNamespacedGlobalClass" }',
                'intrange' => '{ "type": "integer", "maximum": 10, "property": "intRange" }',
                'positiveint' => '{ "type": "integer", "minimum": 1, "property": "positiveInt" }',
                'nonzeroint' => '{ "type": "integer", "not": { "const": 0 }, "property": "nonZeroInt" } ',
                'negativeorpositiveint' => '{ "type": "integer", "not": { "const": 0 }, "property": "negativeOrPositiveInt" }',
                'intrangeunion' => '{ "anyOf": [ { "type": "integer", "minimum": 1, "maximum": 5 }, { "type": "integer", "minimum": 10, "maximum": 20 } ], "property": "intRangeUnion" }',
                'nullableintrange' => '{ "type": [ "integer", "null" ], "minimum": 1, "maximum": 5, "property": "nullableIntRange" }',
                'nonfalsystring' => '{ "type": "string", "minLength": 1, "property": "nonFalsyString" }',
                'nullablenonemptystring' => '{ "type": [ "string", "null" ], "minLength": 1, "property": "nullableNonEmptyString" }',
                'nonemptystringlist' => '{ "type": "array", "items": { "type": "string", "minLength": 1 }, "property": "nonEmptyStringList" }',
                'nonemptystringorint' => '{ "oneOf": [ { "type": [ "integer" ] }, { "type": "string", "minLength": 1 } ], "property": "nonEmptyStringOrInt" }',
                'explicitminlength' => '{ "type": "string", "minLength": 0, "property": "explicitMinLength" }',
                'arrayshape' => '{ "type": "object", "properties": { "foo": { "type": "boolean" } }, "required": [ "foo" ], "property": "arrayShape" }',
                'optionalarrayshape' => '{ "type": "object", "properties": { "bar": { "type": "integer" }, "foo": { "type": "boolean" } }, "required": [ "foo" ], "property": "optionalArrayShape" }',
                'openarrayshape' => '{ "type": "object", "properties": { "foo": { "type": "boolean" } }, "required": [ "foo" ], "additionalProperties": {}, "property": "openArrayShape" }',
                'positionalarrayshape' => '{ "type": "array", "items": { "type": "integer" }, "property": "positionalArrayShape" }',
                'positionalarrayshapeexplicit' => '{ "type": "array", "items": { "type": "integer", "example": 42 }, "property": "positionalArrayShapeExplicit" }',
                'emptyarrayshape' => '{ "type": "array", "items": {}, "property": "emptyArrayShape" }',
                'objectarrayshape' => '{ "type": "object", "properties": { "nested": { "$ref": "#/components/schemas/DocblockAndTypehintTypes" }, "tags": { "type": "array", "items": { "type": "string" } } }, "required": [ "nested", "tags" ], "property": "objectArrayShape" }',
                'nestedarrayshape' => '{ "type": "object", "properties": { "a": { "type": "object", "properties": { "b": { "type": "integer" } }, "required": [ "b" ] } }, "required": [ "a" ], "property": "nestedArrayShape" }',
                'nullablememberarrayshape' => '{ "type": "object", "properties": { "foo": { "type": [ "null", "string" ] } }, "required": [ "foo" ], "property": "nullableMemberArrayShape" }',
                'stringmap' => '{ "type": "object", "additionalProperties": { "type": "string" }, "property": "stringMap" }',
                'intkeyedmap' => '{ "type": "object", "additionalProperties": { "type": "string" }, "property": "intKeyedMap" }',
                'unmappablelist' => '{ "type": "array", "items": {}, "property": "unmappableList" }',
                'unmappablemap' => '{ "type": "object", "additionalProperties": {}, "property": "unmappableMap" }',
                'uniontype' => '{ "type": [ "integer", "string" ], "property": "unionType" }',
                'promotedstring' => '{ "type": "string", "property": "promotedString" }',
                'mixedunion' => '{ "example": "My value", "oneOf": [ { "type": [ "string" ] }, { "type": "array", "items": {} } ], "property": "mixedUnion" }',
                'getstring' => '{ "type": "string", "property": "getString" }',
                'paramdatetimelist' => '{ "type": "array", "items": { "type": "string", "format": "date-time" }, "property": "paramDateTimeList" }',
                'paramstringlist' => '{ "type": "array", "items": { "type": "string" }, "property": "paramStringList" }',
                'blah' => '{ "type": [ "string", "null" ], "example": "My blah", "property": "blah" }',
                'blah_values' => '{ "type": [ "array", "null" ], "items": { "type": "string", "example": "hello" }, "property": "blah_values" }',
                'oneofvar' => '{ "oneOf": [ { "type": "string" }, { "type": "bool" } ], "property": "oneOfVar" }',
                'oneoflist' => '{ "type": "array", "items": { "oneOf": [ { "type": "string" }, { "type": "bool" } ] }, "property": "oneOfList" }',
                'nullabletypedlistunion' => '{ "oneOf": [ { "$ref": "#/components/schemas/DocblockAndTypehintTypes" }, { "type": "array", "items": { "$ref": "#/components/schemas/DocblockAndTypehintTypes" } }, { "type": "null" } ], "property": "nullableTypedListUnion" }',
                'nullablenestedtypedlistunion' => '{ "oneOf": [ { "$ref": "#/components/schemas/DocblockAndTypehintTypes" }, { "type": "array", "items": { "$ref": "#/components/schemas/DocblockAndTypehintTypes" } }, { "type": "array", "items": { "type": "object", "additionalProperties": { "$ref": "#/components/schemas/DocblockAndTypehintTypes" } } }, { "type": "null" } ], "property": "nullableNestedTypedListUnion" }',
                'reflectionvalue' => '{ "type": [ "boolean", "integer", "null" ], "example": true, "property": "reflectionValue" }',
                'intersectionvar' => '{ "allOf": [ { "$ref": "#/components/schemas/FirstInterface" }, { "$ref": "#/components/schemas/SecondInterface" } ], "property": "intersectionVar" }',
                'nestedoneof' => '{ "oneOf": [ { "type": "array", "items": { "$ref": "#/components/schemas/DocblockAndTypehintTypes" } }, { "type": "array", "items": { "type": "string" } } ], "property": "nestedOneOf" }',
                'nestedoneofwithitems' => '{ "type": "array", "items": { "oneOf": [ { "$ref": "#/components/schemas/DocblockAndTypehintTypes" }, { "type": "string" } ] }, "property": "nestedOneOfWithItems" }',
                'stdclass' => '{ "type": "object", "property": "stdClass" }',
                'nullablestdclass' => '{ "type": [ "object", "null" ], "property": "nullableStdClass" }',
            ],
        ];

        $expectations[OA\OpenApi::VERSION_3_2_0] = $expectations[OA\OpenApi::VERSION_3_1_0];

        $rc = new \ReflectionClass(DocblockAndTypehintTypes::class);
        $fixtureFile = (string) $rc->getFileName();
        $fixtureFolder = dirname($fixtureFile);
        $sources = [
            $fixtureFile,
            "{$fixtureFolder}/FirstInterface.php",
            "{$fixtureFolder}/SecondInterface.php",
        ];

        foreach ([OA\OpenApi::VERSION_3_0_0, OA\OpenApi::VERSION_3_1_0, OA\OpenApi::VERSION_3_2_0] as $version) {
            $analysis = (new Generator())
                ->setVersion($version)
                ->setProcessorPipeline(new Pipeline([new MergeIntoOpenApi(), new AugmentSchemas()]))
                ->withContext(function (Generator $generator, Analysis $analysis, Context $context) use ($sources): Analysis {
                    $generator->generate($sources, $analysis, false);

                    return $analysis;
                });

            $schema = $analysis->getAnnotationForSource(DocblockAndTypehintTypes::class);

            foreach ($schema->properties as $ii => $property) {
                $property->property = $property->_context->property
                    // promoted properties might not have a name!
                    ?? $property->_context->method;

                $caseName = strtolower((string) $property->property);
                $fullCase = "{$version}[{$ii}]-{$caseName}";

                $json = $expectations[$version][$caseName] ?? null;

                if ($json) {
                    yield $fullCase => [
                        $analysis,
                        $property,
                        json_decode($json),
                    ];
                }
            }
        }
    }

    #[DataProvider('resolverAugmentCases')]
    public function testAugmentSchemaType(Analysis $analysis, OA\Schema $schema, \stdClass $expected): void
    {
        $this->getTypeResolver()->augmentSchemaType($analysis, $schema);

        $this->assertSpecEquals($schema->toJson(), $expected, $schema->toJson());
    }

    /**
     * A short-name docblock resolves against the declaring class's namespace, and only in the
     * global namespace can that come back with a leading slash. Every `Scratch` fixture is
     * namespaced, so the case has nowhere else to run.
     */
    public function testGlobalNamespaceClassResolvesWithoutLeadingSlash(): void
    {
        $fixture = self::fixture('PHP/GlobalNamespaceTypes.php');
        require_once $fixture;

        $compiled = (new Builder())
            ->setMode(Builder\Mode::CLASSIC)
            ->addSource($fixture)
            ->withGenerator(fn (Generator $generator): Generator => $generator->setTypeResolver($this->getTypeResolver()))
            ->build()
            ->toArray();

        $properties = (array) $compiled['components']['schemas']['GlobalNamespaceHolder']['properties'];

        $this->assertSame(
            ['native', 'shortName', 'fullyQualified', 'shortNameGeneric'],
            array_keys($properties),
        );

        foreach ($properties as $property => $schema) {
            $this->assertSame(
                ['$ref' => '#/components/schemas/GlobalNamespaceTarget'],
                (array) $schema,
                $property,
            );
        }
    }

    /**
     * A docblock type naming a class that is a collection, with no type parameters, is the class,
     * with the collection to fall back to where the class is no component. One with type
     * parameters is the collection.
     */
    public function testACollectionClassIsTheClassWithTheCollectionAsFallback(): void
    {
        require_once self::fixture('Augmenter/CollectionClasses.php');
        $resolver = new TypeResolver();

        $one = $resolver->resolve(new \ReflectionProperty(CollectionClasses::class, 'one'));
        $this->assertSame(CollectionItem::class, $one?->type);
        $this->assertSame('array', $one->unmatched?->type);

        $items = $resolver->resolve(new \ReflectionProperty(CollectionClasses::class, 'list'))?->items;
        $this->assertSame(CollectionItem::class, $items?->type);
        $this->assertSame('array', $items->unmatched?->type);

        $typed = $resolver->resolve(new \ReflectionProperty(CollectionClasses::class, 'typed'));
        $this->assertSame('object', $typed?->type);
        $this->assertNull($typed->unmatched);
        $this->assertSame(CollectionItem::class, $typed->additionalProperties instanceof SchemaType ? $typed->additionalProperties->type : null);
    }

    public function testDescribeIsDeprecatedAndStillNamesAMember(): void
    {
        $deprecations = [];
        set_error_handler(static function (int $errno, string $message) use (&$deprecations): bool {
            if ($errno === E_USER_DEPRECATED) {
                $deprecations[] = $message;
            }

            return true;
        });

        try {
            $method = new \ReflectionMethod(TypeResolver::class, 'resolve');
            $described = (new TypeResolver())->describe($method->getParameters()[0]);
        } finally {
            restore_error_handler();
        }

        $this->assertSame('$reflector of ' . TypeResolver::class . '::resolve()', $described);
        $this->assertSame([
            'Since zircote/swagger-php 7.15: ' . TypeResolver::class . '::describe() is deprecated and will be removed in 8.0; use ' . Label::class . '::of()',
        ], $deprecations);
    }
}
