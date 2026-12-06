<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Utils;

class PromotedMembers
{
    public const LIMIT = 10;

    public int $declared = 0;

    public function __construct(
        public int $promoted = 0,
        int $plain = 0,
    ) {
        $this->declared = $plain;
    }
}
