<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Spec;

use OpenApi\Spec as OA;
use OpenApi\Tests\Concerns\CollectsSpecClasses;
use PHPUnit\Framework\TestCase;

final class KeyFieldsTest extends TestCase
{
    use CollectsSpecClasses;

    public function testEachKeyFieldIsAPublicProperty(): void
    {
        $failures = [];
        foreach (self::allSpecClasses() as $class) {
            $instance = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            if (!$instance instanceof OA\AbstractAttribute) {
                continue;
            }
            foreach ($instance->keyFields() as $field) {
                if (!property_exists($class, $field) || !(new \ReflectionProperty($class, $field))->isPublic()) {
                    $failures[] = sprintf('%s names "%s" as a key field, which is not a public property', $class, $field);
                }
            }
        }

        $this->assertSame([], $failures);
    }
}
