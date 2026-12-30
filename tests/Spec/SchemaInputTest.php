<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Spec;

use OpenApi\Builder;
use OpenApi\Spec as OA;
use OpenApi\Tests\Concerns\UsesFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SchemaInputTest extends TestCase
{
    use UsesFixtures;

    /**
     * @return iterable<string, array{\Closure(OA\Type|OA\Format): (OA\Property|OA\Parameter|OA\Header|OA\MediaType)}>
     */
    public static function holderProvider(): iterable
    {
        yield 'property' => [static fn (OA\Type|OA\Format $schema): OA\Property => new OA\Property(property: 'id', schema: $schema)];
        yield 'encoded property' => [static fn (OA\Type|OA\Format $schema): OA\Property => new OA\Property\Encoded(property: 'id', schema: $schema)];
        yield 'parameter' => [static fn (OA\Type|OA\Format $schema): OA\Parameter => new OA\Parameter(name: 'id', in: 'query', schema: $schema)];
        yield 'query parameter' => [static fn (OA\Type|OA\Format $schema): OA\Parameter => new OA\Parameter\Query(name: 'id', schema: $schema)];
        yield 'path parameter' => [static fn (OA\Type|OA\Format $schema): OA\Parameter => new OA\Parameter\Path(name: 'id', schema: $schema)];
        yield 'header parameter' => [static fn (OA\Type|OA\Format $schema): OA\Parameter => new OA\Parameter\Header(name: 'id', schema: $schema)];
        yield 'cookie parameter' => [static fn (OA\Type|OA\Format $schema): OA\Parameter => new OA\Parameter\Cookie(name: 'id', schema: $schema)];
        yield 'header' => [static fn (OA\Type|OA\Format $schema): OA\Header => new OA\Header(header: 'X-Id', schema: $schema)];
        yield 'media type' => [static fn (OA\Type|OA\Format $schema): OA\MediaType => new OA\MediaType(mediaType: 'text/plain', schema: $schema)];
        yield 'json' => [static fn (OA\Type|OA\Format $schema): OA\MediaType => new OA\MediaType\Json(schema: $schema)];
        yield 'xml' => [static fn (OA\Type|OA\Format $schema): OA\MediaType => new OA\MediaType\Xml(schema: $schema)];
    }

    /**
     * @param \Closure(OA\Type|OA\Format): (OA\Property|OA\Parameter|OA\Header|OA\MediaType) $create
     */
    #[DataProvider('holderProvider')]
    public function testATypeStandsForASchemaOfThatType(\Closure $create): void
    {
        $holder = $create(OA\Type::Integer);
        $schema = $holder->schema;

        $this->assertTrue($holder->isAuthored('schema'));

        $this->assertInstanceOf(OA\Schema::class, $schema);
        $this->assertSame('integer', $schema->type);
        $this->assertNull($schema->format);
    }

    /**
     * @param \Closure(OA\Type|OA\Format): (OA\Property|OA\Parameter|OA\Header|OA\MediaType) $create
     */
    #[DataProvider('holderProvider')]
    public function testAFormatBringsTheTypeItImplies(\Closure $create): void
    {
        $schema = $create(OA\Format::DateTime)->schema;

        $this->assertInstanceOf(OA\Schema::class, $schema);
        $this->assertSame(['string', 'date-time'], [$schema->type, $schema->format]);
    }

    /**
     * On a typed property the shortcut is the whole type, so the PHP type's `null` is not added.
     */
    public function testTheShortFormBuildsWhatTheLongFormDoes(): void
    {
        $path = self::fixture('Builder/SchemaShortcut.php');
        require_once $path; // fixtures are excluded from the classmap

        $document = (new Builder())
            ->addSource($path)
            ->build()
            ->toArray();
        $properties = $document['components']['schemas']['SchemaShortcut']['properties'];

        $this->assertSame(['type' => 'integer'], $properties['typeShort']);
        $this->assertSame($properties['typeLong'], $properties['typeShort']);
        $this->assertSame(['type' => 'integer', 'format' => 'int64'], $properties['formatShort']);
        $this->assertSame($properties['formatLong'], $properties['formatShort']);
        $this->assertSame(['integer', 'null'], $properties['formatOnly']['type']);
    }
}
