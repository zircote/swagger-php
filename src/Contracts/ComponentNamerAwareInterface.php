<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Contracts;

/**
 * Something that names components, or works out the name a reference points at.
 *
 * The builder hands it its own namer when the build runs, so every part of the build names a
 * component alike.
 */
interface ComponentNamerAwareInterface
{
    public function setNamer(ComponentNamerInterface $namer): static;
}
