<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Processors;

use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Processors\AugmentProperties;
use OpenApi\Processors\AugmentSchemas;
use OpenApi\Processors\BuildPaths;
use OpenApi\Processors\CleanUnmerged;
use OpenApi\Processors\CleanUnusedComponents;
use OpenApi\Processors\ExpandClasses;
use OpenApi\Processors\ExpandInterfaces;
use OpenApi\Processors\ExpandTraits;
use OpenApi\Processors\MergeIntoComponents;
use OpenApi\Processors\MergeIntoOpenApi;
use OpenApi\Tests\OpenApiTestCase;
use OpenApi\Undefined;

final class ExpandClassesTest extends OpenApiTestCase
{
    public function testExpandClasses(): void
    {
        $analysis = $this->analysisFromFixtures([
                'AnotherNamespace/Child.php',
                'ExpandClasses/GrandAncestor.php',
                'ExpandClasses/Ancestor.php',
            ], $this->processorPipeline([
                new MergeIntoOpenApi(),
                new MergeIntoComponents(),
                new ExpandInterfaces(),
                new ExpandTraits(),
                new AugmentSchemas(),
                new AugmentProperties(),
                new BuildPaths(),
            ]));
        $this->validate($analysis);

        $schemas = $analysis->getAnnotationsOfType(OA\Schema::class);
        $this->assertCount(4, $schemas);
        $childSchema = $schemas[0];
        $this->assertSame('Child', $childSchema->schema);
        $this->assertIsArray($childSchema->properties);
        $this->assertCount(1, $childSchema->properties);

        $this->processorPipeline([
            new ExpandClasses(),
            new CleanUnmerged(),
        ])->process($analysis);
        $this->validate($analysis);

        $this->assertCount(3, $childSchema->properties);
    }

    /**
     * Tests, if ExpandClasses works even without any
     * docBlocks at all in the parent class.
     */
    public function testExpandClassesWithoutDocBlocks(): void
    {
        $analysis = $this->analysisFromFixtures([
            // this class has docblocks
            'AnotherNamespace/ChildWithDocBlocks.php',
            // this one doesn't
            'ExpandClasses/AncestorWithoutDocBlocks.php',
        ]);
        $this->processorPipeline(strip: [CleanUnusedComponents::class])->process($analysis);
        $this->validate($analysis);

        $schemas = $analysis->getAnnotationsOfType(OA\Schema::class);
        $this->assertCount(2, $schemas);

        $childSchema = $schemas[0];
        $this->assertSame('ChildWithDocBlocks', $childSchema->schema);
        $this->assertIsArray($childSchema->properties);
        $this->assertCount(1, $childSchema->properties);

        // no error occurs
        $this->processorPipeline([new ExpandClasses()])->process($analysis);

        $this->assertCount(1, $childSchema->properties);
    }

    /**
     * Tests inherit properties with all of block.
     */
    public function testExpandClassesWithAllOf(): void
    {
        $analysis = $this->analysisFromFixtures([
            // this class has all of
            'ExpandClasses/Extended.php',
            'ExpandClasses/Base.php',
        ]);
        $this->processorPipeline(strip: [CleanUnusedComponents::class])->process($analysis);
        $this->validate($analysis);

        $schemas = $analysis->getAnnotationsOfType(OA\Schema::class, true);
        $this->assertCount(4, $schemas);

        $extendedSchema = $schemas[0];
        $this->assertSame('ExtendedModel', $extendedSchema->schema);
        $this->assertSame(Undefined::UNDEFINED, $extendedSchema->properties);

        $this->assertArrayHasKey(0, $extendedSchema->allOf);
        $this->assertInstanceOf(OA\Property::class, $extendedSchema->allOf[1]->properties[0]);
        $this->assertEquals('extendedProperty', $extendedSchema->allOf[1]->properties[0]->property);

        $includeSchemaWithRef = $schemas[1];
        $this->assertSame(Undefined::UNDEFINED, $includeSchemaWithRef->properties);
    }

    /**
     * Tests for inherit properties without all of block.
     */
    public function testExpandClassesWithOutAllOf(): void
    {
        $analysis = $this->analysisFromFixtures([
            // this class has all of
            'ExpandClasses/ExtendedWithoutAllOf.php',
            'ExpandClasses/Base.php',
        ]);
        $this->processorPipeline(strip: [CleanUnusedComponents::class])->process($analysis);
        $this->validate($analysis);

        $schemas = $analysis->getAnnotationsOfType(OA\Schema::class, true);
        $this->assertCount(4, $schemas);

        $extendedSchema = $schemas[0];
        $this->assertSame('ExtendedWithoutAllOf', $extendedSchema->schema);
        $this->assertSame(Undefined::UNDEFINED, $extendedSchema->properties);

        $this->assertCount(2, $extendedSchema->allOf);

        $this->assertEquals(OA\Components::ref('Base'), $extendedSchema->allOf[0]->ref);
        $this->assertInstanceOf(OA\Property::class, $extendedSchema->allOf[1]->properties[0]);
        $this->assertEquals('extendedProperty', $extendedSchema->allOf[1]->properties[0]->property);
    }

    /**
     * Tests for inherit properties in object with two schemas in the same context.
     */
    public function testExpandClassesWithTwoChildSchemas(): void
    {
        $analysis = $this->analysisFromFixtures([
            // this class has all of
            'ExpandClasses/ExtendedWithTwoSchemas.php',
            'ExpandClasses/Base.php',
        ]);
        $this->processorPipeline(strip: [CleanUnusedComponents::class])->process($analysis);
        $this->validate($analysis);

        $schemas = $analysis->getAnnotationsOfType(OA\Schema::class, true);
        $this->assertCount(7, $schemas);

        $extendedSchema = $schemas[0];
        $this->assertSame('ExtendedWithTwoSchemas', $extendedSchema->schema);
        $this->assertSame(Undefined::UNDEFINED, $extendedSchema->properties);

        $this->assertCount(2, $extendedSchema->allOf);
        $this->assertEquals(OA\Components::ref('Base'), $extendedSchema->allOf[0]->ref);
        $this->assertInstanceOf(OA\Property::class, $extendedSchema->allOf[1]->properties[0]);
        $this->assertEquals('nested', $extendedSchema->allOf[1]->properties[0]->property);
        $this->assertEquals('extendedProperty', $extendedSchema->allOf[1]->properties[1]->property);

        $nestedSchema = $schemas[1];
        $this->assertCount(2, $nestedSchema->allOf);
        $this->assertIsArray($nestedSchema->allOf[1]->properties);
        $this->assertCount(1, $nestedSchema->allOf[1]->properties);
        $this->assertEquals('nestedProperty', $nestedSchema->allOf[1]->properties[0]->property);
    }

    /**
     * Tests inherit properties with interface.
     */
    public function testPreserveExistingAllOf(): void
    {
        $analysis = $this->analysisFromFixtures([
            'ExpandClasses/BaseInterface.php',
            'ExpandClasses/ExtendsBaseThatImplements.php',
            'ExpandClasses/BaseThatImplements.php',
            'ExpandClasses/TraitUsedByExtendsBaseThatImplements.php',
        ]);
        $this->processorPipeline(strip: [CleanUnusedComponents::class])->process($analysis);
        $this->validate($analysis);

        $analysis->openapi->info = new OA\Info(['title' => 'test', 'version' => '1.0.0', '_context' => $this->getContext()]);
        $analysis->openapi->paths = [new OA\PathItem(['path' => '/test', '_context' => $this->getContext()])];
        $analysis->validate();

        $schemas = $analysis->getAnnotationsOfType(OA\Schema::class, true);
        $this->assertCount(9, $schemas);

        $baseInterface = $schemas[0];
        $this->assertSame('BaseInterface', $baseInterface->schema);
        $this->assertInstanceOf(OA\Property::class, $baseInterface->properties[0]);
        $this->assertEquals('interfaceProperty', $baseInterface->properties[0]->property);
        $this->assertEquals(Undefined::UNDEFINED, $baseInterface->allOf);

        $extendsBaseThatImplements = $schemas[1];
        $this->assertSame('ExtendsBaseThatImplements', $extendsBaseThatImplements->schema);
        $this->assertEquals(Undefined::UNDEFINED, $extendsBaseThatImplements->properties);
        $this->assertNotEquals(Undefined::UNDEFINED, $extendsBaseThatImplements->allOf);
        // base, trait and own properties
        $this->assertCount(3, $extendsBaseThatImplements->allOf);

        $baseThatImplements = $schemas[2];
        $this->assertSame('BaseThatImplements', $baseThatImplements->schema);
        $this->assertEquals(Undefined::UNDEFINED, $baseThatImplements->properties);
        $this->assertNotEquals(Undefined::UNDEFINED, $baseThatImplements->allOf);
        $this->assertCount(2, $baseThatImplements->allOf);

        $traitUsedByExtendsBaseThatImplements = $schemas[3];
        $this->assertSame('TraitUsedByExtendsBaseThatImplements', $traitUsedByExtendsBaseThatImplements->schema);
        $this->assertInstanceOf(OA\Property::class, $traitUsedByExtendsBaseThatImplements->properties[0]);
        $this->assertEquals('traitProperty', $traitUsedByExtendsBaseThatImplements->properties[0]->property);
        $this->assertEquals(Undefined::UNDEFINED, $traitUsedByExtendsBaseThatImplements->allOf);
    }

    protected function validate(Analysis $analysis): void
    {
        $analysis->openapi->info = new OA\Info(['title' => 'test', 'version' => '1.0.0', '_context' => $this->getContext()]);
        $analysis->openapi->paths = [new OA\PathItem(['path' => '/test', '_context' => $this->getContext()])];
        $analysis->validate();
    }
}
