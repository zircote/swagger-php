<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Augmenter;

use OpenApi\Augmenter;
use OpenApi\Spec as OA;
use OpenApi\Specification\ComponentKey;
use OpenApi\Tests\Concerns\AssemblesSpecification;
use OpenApi\Tests\Fixtures;
use PHPUnit\Framework\TestCase;

final class ImpliedSchemasTest extends TestCase
{
    use AssemblesSpecification;

    public function testAnEnumInAPropertyTypedInCodeIsMadeAComponent(): void
    {
        $enum = Fixtures\Augmenter\BackedStringEnum::class;
        $spec = $this->assemble();
        $spec->add(new OA\Schema(
            properties: [
                (new OA\Property(property: 'status'))->setTypeExpression('?\\' . $enum)->setReflector(new \ReflectionClass(Fixtures\Augmenter\UndescribedClasses::class)),
            ],
            component: 'Tagged'
        ));

        (new Augmenter\ImpliedSchemas())($spec);

        $this->assertTrue($spec->buildComponentIndex()->hasKey(new ComponentKey($enum)));
    }
}
