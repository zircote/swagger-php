<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Processors;

use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Undefined;

/**
 * Ensures that all tags used on operations also exist in the global <code>tags</code> list.
 *
 * @deprecated since 7.0, removed in 8.0 - write an augmenter instead, see `OpenApi\Builder::withAugmenters()`
 */
class AugmentTags
{
    /** @var array<string> */
    protected array $whitelist;

    protected bool $withDescription;

    /**
     * @param array<string> $whitelist
     */
    public function __construct(array $whitelist = [], bool $withDescription = true)
    {
        $this->whitelist = $whitelist;
        $this->withDescription = $withDescription;
    }

    public function __invoke(Analysis $analysis): void
    {
        $operations = $analysis->getAnnotationsOfType(OA\Operation::class);

        $usedTagNames = [];
        foreach ($operations as $operation) {
            if (is_array($operation->tags)) {
                $usedTagNames = array_merge($usedTagNames, $operation->tags);
            }
        }
        $usedTagNames = array_unique($usedTagNames);

        $declaredTags = [];
        if (is_array($analysis->openapi->tags)) {
            foreach ($analysis->openapi->tags as $tag) {
                if (!empty($tag->name)) {
                    $declaredTags[$tag->name] = $tag;
                }
            }
        }
        if ($declaredTags !== []) {
            // last one wins
            $analysis->openapi->tags = array_values($declaredTags);
        }

        // Add a tag for each tag that is used in operations but not declared in the global tags
        if ($usedTagNames !== []) {
            $declatedTagNames = array_keys($declaredTags);
            foreach ($usedTagNames as $tagName) {
                if (!in_array($tagName, $declatedTagNames)) {
                    $analysis->mergeAnnotations($analysis->openapi, [new OA\Tag([
                        'name' => $tagName,
                        'description' => $this->withDescription
                            ? $tagName
                            : Undefined::UNDEFINED,
                    ])]);
                }
            }
        }

        // clear invalid parents
        foreach ($declaredTags as $tag) {
            if (!array_key_exists($tag->parent, $declaredTags)) {
                $tag->parent = Undefined::UNDEFINED;
            }
        }

        $this->removeUnusedTags($usedTagNames, $declaredTags, $analysis);
    }

    /**
     * Whitelist tags to keep even if not used. <code>*</code> may be used to keep all unused.
     *
     * @param array<string> $whitelist
     */
    public function setWhitelist(array $whitelist): AugmentTags
    {
        $this->whitelist = $whitelist;

        return $this;
    }

    /**
     * Enables/disables generation of default tag descriptions.
     */
    public function setWithDescription(bool $withDescription): AugmentTags
    {
        $this->withDescription = $withDescription;

        return $this;
    }

    /**
     * @param array<string> $usedTagNames
     * @param array<OA\Tag> $declaredTags
     */
    protected function removeUnusedTags(array $usedTagNames, array $declaredTags, Analysis $analysis): void
    {
        if (in_array('*', $this->whitelist)) {
            return;
        }

        $tagsToKeep = array_merge($usedTagNames, $this->whitelist);
        foreach ($declaredTags as $tag) {
            if (!in_array($tag->name, $tagsToKeep) && is_array($analysis->openapi->tags)) {
                if (false !== $index = array_search($tag, $analysis->openapi->tags, true)) {
                    $analysis->removeAnnotation($tag);
                    unset($analysis->openapi->tags[$index]);
                    if ($analysis->openapi->tags !== []) {
                        $analysis->openapi->tags = array_values($analysis->openapi->tags);
                    }
                }
            }
        }
    }
}
