<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Augmenter\DocblockTypes;

use OpenApi\Tests\Fixtures\Augmenter\DocblockTypes\Traits\HasLabel;

/**
 * A member, described at length.
 *
 * @deprecated
 */
class Member
{
    use HasLabel;
}
