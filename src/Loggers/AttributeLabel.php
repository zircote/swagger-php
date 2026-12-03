<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Loggers;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Specification\ComponentName;

/**
 * How a message names an attribute: its kind, and its name where it has one, such as `Schema "Pet"`.
 */
class AttributeLabel
{
    public static function of(AttributeInterface|Specification $attribute): string
    {
        return match (true) {
            $attribute instanceof Specification => 'Components',
            $attribute instanceof OA\Schema => 'Schema' . (($name = ComponentName::of($attribute)) !== null ? " \"{$name}\"" : ''),
            $attribute instanceof OA\Tag && $attribute->name !== null => 'Tag "' . $attribute->name . '"',
            $attribute instanceof OA\MediaType && $attribute->mediaType !== null => 'Media type "' . $attribute->mediaType . '"',
            $attribute instanceof OA\Encoding && $attribute->encoding !== null => 'Encoding "' . $attribute->encoding . '"',
            default => (new \ReflectionClass($attribute))->getShortName(),
        };
    }
}
