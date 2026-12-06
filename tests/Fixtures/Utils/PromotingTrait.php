<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Utils;

trait PromotingTrait
{
    /** @var list<string> */
    public array $fromTrait = [];

    /**
     * @param list<float> $tags
     */
    public function __construct(
        /** @var list<string> */
        public array $tags = [],
    ) {
    }
}
