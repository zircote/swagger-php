<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Rector\Concerns;

use OpenApi\Spec as OA;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;

/**
 * Shortens a schema that sets nothing but a type.
 */
trait TypeOnlyTrait
{
    /**
     * The `Type` or `Format` case for a schema that sets a type and nothing but its format.
     */
    private function typeOnly(New_ $schema): ?ClassConstFetch
    {
        $type = null;
        $format = null;
        foreach ($schema->args as $arg) {
            if (!$arg instanceof Arg || !$arg->name instanceof Identifier || !$arg->value instanceof String_) {
                return null;
            }

            match ($arg->name->toString()) {
                'type' => $type = OA\Type::tryFrom($arg->value->value),
                'format' => $format = OA\Format::tryFrom($arg->value->value),
                default => $type = $format = null,
            };

            if ($type === null && $format === null) {
                return null;
            }
        }

        if ($type === null || ($format === null && count($schema->args) > 1)) {
            return null;
        }

        if ($format instanceof OA\Format) {
            return $format->type() === $type ? new ClassConstFetch(new FullyQualified(OA\Format::class), $format->name) : null;
        }

        return new ClassConstFetch(new FullyQualified(OA\Type::class), $type->name);
    }
}
