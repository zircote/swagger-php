<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Contracts;

use OpenApi\Type\TypeResolver;

/**
 * Something that reads the PHP type of a property, parameter or method.
 *
 * The builder hands it its own type resolver when the build runs, so every part of the build
 * reads a type alike.
 */
interface TypeResolverAwareInterface
{
    public function setTypeResolver(TypeResolver $typeResolver): static;
}
