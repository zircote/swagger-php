<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Processors;

use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Undefined;

/**
 * Checks if the annotation has a summary and/or description property
 * and uses the text in the comment block (above the annotations) as summary and/or description.
 *
 * Use <code>null</code>, for example <code>@Annotation(description=null)</code>,
 * if you don't want the annotation to have a description.
 *
 * @deprecated since 7.0, removed in 8.0 - write an augmenter instead, see `OpenApi\Builder::withAugmenters()`
 */
class DocBlockDescriptions
{
    use Concerns\DocblockTrait;

    public function __invoke(Analysis $analysis): void
    {
        /** @var OA\AbstractAnnotation $annotation */
        foreach ($analysis->annotations as $annotation) {
            if (property_exists($annotation, '_context') === false) {
                // only annotations with context
                continue;
            }

            if (!$this->isDocblockRoot($annotation)) {
                // only top-level annotations
                continue;
            }

            if ($annotation instanceof OA\Parameter || $annotation instanceof OA\Property) {
                // they have their dedicated processor
                continue;
            }

            $hasSummary = property_exists($annotation, 'summary');
            $hasDescription = property_exists($annotation, 'description');
            if (!$hasSummary && !$hasDescription) {
                continue;
            }

            if ($hasSummary && $hasDescription) {
                /** @var OA\Examples|OA\Info|OA\Operation|OA\PathItem|OA\Tag $summarised the property_exists() pair above is the guarantee */
                $summarised = $annotation;
                $this->summaryAndDescription($summarised);
            } elseif ($hasDescription) {
                /** @var OA\ExternalDocumentation|OA\Header|OA\Link|OA\RequestBody|OA\Response|OA\Schema|OA\SecurityScheme|OA\Server|OA\ServerVariable $described the property_exists() above is the guarantee */
                $described = $annotation;
                $this->description($described);
            }
        }
    }

    /**
     * The annotations carrying `description` but no `summary`; the caller skips `Parameter`/`Property` outright.
     *
     * @param OA\ExternalDocumentation|OA\Header|OA\Link|OA\RequestBody|OA\Response|OA\Schema|OA\SecurityScheme|OA\Server|OA\ServerVariable $annotation
     */
    protected function description(OA\AbstractAnnotation $annotation): void
    {
        if (!Undefined::isDefault($annotation->description)) {
            $annotation->description ??= Undefined::UNDEFINED;

            return;
        }

        $annotation->description = $this->parseDocblock($annotation->_context->comment);
    }

    /**
     * The annotations carrying both `summary` and `description`; the caller reaches this only
     * after `property_exists()` confirms both, and skips `Parameter`/`Property` outright.
     *
     * @param OA\Examples|OA\Info|OA\Operation|OA\PathItem|OA\Tag $annotation
     */
    protected function summaryAndDescription(OA\AbstractAnnotation $annotation): void
    {
        $ignoreSummary = !Undefined::isDefault($annotation->summary);
        $ignoreDescription = !Undefined::isDefault($annotation->description);

        if ($annotation->summary === null) {
            $ignoreSummary = true;
            $annotation->summary = Undefined::UNDEFINED;
        }

        if ($annotation->description === null) {
            $annotation->description = Undefined::UNDEFINED;
            $ignoreDescription = true;
        }

        if ($ignoreSummary && $ignoreDescription) {
            return;
        }

        $content = $this->parseDocblock($annotation->_context->comment);
        if ($ignoreSummary) {
            $annotation->description = $content;
        } elseif ($ignoreDescription) {
            $annotation->summary = $content;
        } else {
            $annotation->summary = $this->extractCommentSummary($content);
            $annotation->description = $this->extractCommentDescription($content);
        }
    }
}
