<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Loggers;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Loggers\AttributeLabel;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AttributeLabelTest extends TestCase
{
    /**
     * @return iterable<string, array{AttributeInterface|Specification, string}>
     */
    public static function labels(): iterable
    {
        yield 'components' => [new Specification(), 'Components'];
        yield 'named schema' => [new OA\Schema(component: 'Pet'), 'Schema "Pet"'];
        yield 'inline schema' => [new OA\Schema(), 'Schema'];
        yield 'tag' => [new OA\Tag(name: 'pets'), 'Tag "pets"'];
        yield 'media type' => [new OA\MediaType(mediaType: 'application/json'), 'Media type "application/json"'];
        yield 'encoding' => [new OA\Encoding(encoding: 'avatar'), 'Encoding "avatar"'];
        yield 'anything else' => [new OA\Contact(), 'Contact'];
    }

    #[DataProvider('labels')]
    public function testLabel(AttributeInterface|Specification $attribute, string $label): void
    {
        $this->assertSame($label, AttributeLabel::of($attribute));
    }
}
