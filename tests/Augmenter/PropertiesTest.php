<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Augmenter;

use OpenApi\Augmenter;
use OpenApi\HybridBridge;
use OpenApi\Spec as OA;
use OpenApi\Tests\Concerns\AssemblesSpecification;
use OpenApi\Tests\Concerns\ExpectsLogEntries;
use OpenApi\Tests\Fixtures;
use OpenApi\Undefined;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PropertiesTest extends TestCase
{
    use AssemblesSpecification;
    use ExpectsLogEntries;

    public function testInfersRequiredFromTypeAndDefault(): void
    {
        $schema = $this->augment(Fixtures\Augmenter\PropertyDeclarations::class);

        $this->assertSame(['id', 'born'], $schema->required);
    }

    public function testInfersDefaults(): void
    {
        $schemas = $this->propertySchemas($this->augment(Fixtures\Augmenter\PropertyDeclarations::class));

        $this->assertSame('new', $schemas['status']->default);
        $this->assertSame(4, $schemas['legs']->default);
        $this->assertSame(['pet'], $schemas['tags']->default);
        $this->assertSame('new', $schemas['state']->default, 'a backed enum case gives its value');
        $this->assertSame('Small', $schemas['size']->default, 'a unit enum case gives its name');
        $this->assertSame('x', $schemas['untyped']->default);
        $this->assertFalse($schemas['vaccinated']->default, 'a promoted property counts by its parameter');
        $this->assertSame('', $schemas['owner']->default);
    }

    public function testSkipsDefaultsTheDocumentCannotHold(): void
    {
        $schemas = $this->propertySchemas($this->augment(Fixtures\Augmenter\PropertyDeclarations::class));

        $this->assertTrue(Undefined::isDefault($schemas['note']->default), 'null is not taken');
        $this->assertTrue(Undefined::isDefault($schemas['adopted']->default), 'an object');
        $this->assertTrue(Undefined::isDefault($schemas['code']->default), 'a value the explicit type does not admit');
    }

    public function testDistinguishesEmptyMapAndListDefaults(): void
    {
        $schemas = $this->propertySchemas($this->augment(Fixtures\Augmenter\PropertyDeclarations::class));

        $this->assertSame('object', $schemas['emptyMap']->type);
        $this->assertSame('{}', json_encode($schemas['emptyMap']->default, JSON_THROW_ON_ERROR));
        $this->assertSame('array', $schemas['emptyList']->type);
        $this->assertSame('[]', json_encode($schemas['emptyList']->default, JSON_THROW_ON_ERROR));
    }

    /**
     * @return iterable<string, array{string|list<string>|null, mixed, string}>
     */
    public static function emptyDefaultCases(): iterable
    {
        yield 'object' => ['object', Undefined::UNDEFINED, '{}'];
        yield 'nullable object' => [['object', 'null'], Undefined::UNDEFINED, '{}'];
        yield 'null before object' => [['null', 'object'], Undefined::UNDEFINED, '{}'];
        yield 'object or string' => [['object', 'string'], Undefined::UNDEFINED, '{}'];
        yield 'array' => ['array', Undefined::UNDEFINED, '[]'];
        yield 'array or object' => [['array', 'object'], Undefined::UNDEFINED, '[]'];
        yield 'object or array' => [['object', 'array'], Undefined::UNDEFINED, '[]'];
        yield 'untyped' => [null, Undefined::UNDEFINED, '[]'];
        yield 'explicit empty array' => ['object', [], '[]'];
        yield 'explicit null' => ['object', null, 'null'];
        yield 'explicit value' => ['object', ['kept' => true], '{"kept":true}'];
    }

    /**
     * @param string|list<string>|null $type
     */
    #[DataProvider('emptyDefaultCases')]
    public function testEmptyDefaultRespectsSchemaTypeAndExplicitValue(string|array|null $type, mixed $default, string $expected): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\PropertyDeclarations::class);
        (new Augmenter\Types())($spec);

        $schema = $this->propertySchemas($spec->schemas[0])['emptyList'];
        $schema->type = $type;
        $schema->default = $default;

        (new Augmenter\Properties())($spec);

        $this->assertSame($expected, json_encode($schema->default, JSON_THROW_ON_ERROR));
    }

    public function testKeepsWhatTheAttributeSets(): void
    {
        $schemas = $this->propertySchemas($this->augment(Fixtures\Augmenter\PropertyDeclarations::class));
        $this->assertSame('kept', $schemas['explicit']->default);
        $this->assertNull($schemas['suppressed']->default);

        $this->assertSame(['name'], $this->augment(Fixtures\Augmenter\ExplicitRequired::class)->required);
    }

    public function testAPropertysOwnRequiredReplacesTheRule(): void
    {
        $this->assertSame(['id', 'nickname', 'status', 'age'], $this->augment(Fixtures\Augmenter\DeclaredRequired::class)->required);
    }

    public function testPropertiesSharingANameGetOneAnswer(): void
    {
        $this->expectLogEntry('OA\Property(property: "code") has both required: true and required: false', 'warning');

        $this->assertSame(['name'], $this->augment(Fixtures\Augmenter\SharedNames::class)->required);
    }

    public function testAPropertysOwnRequiredThatContradictsAnExplicitListIsReported(): void
    {
        $this->expectLogEntry('OA\Property(property: "name") has required: false', 'warning');
        $this->expectLogEntry('OA\Property(property: "nickname") has required: true', 'warning');

        $this->assertSame(['id', 'name'], $this->augment(Fixtures\Augmenter\DeclaredAgainstList::class)->required);
    }

    public function testAStarRequiresEveryProperty(): void
    {
        $this->assertSame(['id', 'nickname', 'status', 'age'], $this->augment(Fixtures\Augmenter\AllRequired::class)->required);
    }

    public function testAStarTakesInlineAllOfPropertiesFirstAndKeepsTheOtherNames(): void
    {
        $this->assertSame(['createdAt', 'owner', 'comment', 'id'], $this->augment(Fixtures\Augmenter\AllRequiredComposed::class)->required);
    }

    public function testAStarWithNoPropertiesLeavesTheListOut(): void
    {
        $this->assertNull($this->augment(Fixtures\Augmenter\AllRequiredEmpty::class)->required);
    }

    public function testAStarFollowsThePropertiesOwnRequired(): void
    {
        $this->expectLogEntry('OA\Property(property: "legacy") has required: false, which the schema\'s required list contradicts', 'warning');
        $this->expectLogEntry('OA\Property(property: "code") has both required: true and required: false', 'warning');

        $this->assertSame(['id', 'legacy'], $this->augment(Fixtures\Augmenter\AllRequiredFlags::class)->required);
    }

    public function testAPropertyNamedStarKeepsTheList(): void
    {
        $this->assertSame(['*'], $this->augment(Fixtures\Augmenter\AllRequiredStarProperty::class)->required);
    }

    public function testAStarStillTakesDefaults(): void
    {
        $schemas = $this->propertySchemas($this->augment(Fixtures\Augmenter\AllRequired::class));

        $this->assertSame('new', $schemas['status']->default);
    }

    public function testLeavesBridgedSchemasAlone(): void
    {
        $spec = $this->assemble(Fixtures\Augmenter\ExplicitRequired::class);
        $schema = $spec->schemas[0];
        $schema->required = null;
        $schema->setMeta(HybridBridge::class, true);

        (new Augmenter\Types())($spec);
        (new Augmenter\Properties())($spec);

        $this->assertNull($schema->required);
    }

    /**
     * @param class-string $class
     */
    protected function augment(string $class): OA\Schema
    {
        $spec = $this->assemble($class);

        (new Augmenter\Types())($spec);
        $properties = new Augmenter\Properties();
        $properties->setLogger($this->trackingLogger());
        $properties($spec);

        return $spec->schemas[0];
    }

    /**
     * @return array<string, OA\Schema>
     */
    protected function propertySchemas(OA\Schema $schema): array
    {
        $schemas = [];
        foreach ($schema->properties ?? [] as $property) {
            if ($property instanceof OA\Property && $property->schema instanceof OA\Schema) {
                $schemas[$property->property] = $property->schema;
            }
        }

        return $schemas;
    }
}
