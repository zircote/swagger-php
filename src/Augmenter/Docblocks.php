<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Augmenter;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Undefined;
use OpenApi\Utils\ClassReflector;
use OpenApi\Utils\DocBlockParser;
use OpenApi\Utils\PipeInterface;

/**
 * Fills summary, description, and deprecated from PHP docblock comments.
 *
 * Walks all attributes in the specification that have summary/description
 * properties and populates them from the reflector's docblock when not
 * explicitly set.
 *
 * @implements PipeInterface<Specification>
 */
class Docblocks implements PipeInterface
{
    public function __construct(
        protected DocBlockParser $parser = new DocBlockParser(),
    ) {
    }

    public function __invoke(mixed $payload): mixed
    {
        $payload->getWalker()->visit(AttributeInterface::class, function (AttributeInterface $attribute): void {
            if ($attribute instanceof OA\Property) {
                $this->augmentProperty($attribute);
            } elseif ($attribute instanceof OA\Schema) {
                $this->augmentSchema($attribute);
            } elseif ($attribute instanceof OA\Parameter) {
                $this->augmentParameterDescription($attribute);
            } elseif ($attribute instanceof OA\Header) {
                $this->augmentHeader($attribute);
            }
        });

        foreach ($payload->operations as $operation) {
            $this->augmentSummaryAndDescription($operation);
            $this->augmentDeprecated($operation);
            $this->augmentOperationParameters($operation);
        }

        return null;
    }

    /**
     * Override the docblock parser used to extract summaries and descriptions.
     */
    public function setParser(DocBlockParser $parser): static
    {
        $this->parser = $parser;

        return $this;
    }

    public function group(): string|\BackedEnum
    {
        return Group::Augment;
    }

    protected function augmentSummaryAndDescription(OA\Operation $operation): void
    {
        if (!Undefined::isDefault($operation->summary) && !Undefined::isDefault($operation->description)) {
            return;
        }

        $docblock = $this->getDocComment($operation);
        if ($docblock === null) {
            return;
        }

        $content = $this->docblockText($docblock);
        if ($content === null) {
            return;
        }

        if (Undefined::isDefault($operation->summary) && Undefined::isDefault($operation->description)) {
            $operation->summary = $this->extractSummary($content);
            $operation->description = $this->extractDescription($content);
        } elseif (Undefined::isDefault($operation->summary)) {
            $operation->summary = $content;
        } elseif (Undefined::isDefault($operation->description)) {
            $operation->description = $content;
        }
    }

    protected function augmentDescription(OA\Schema $schema): void
    {
        if (!Undefined::isDefault($schema->description)) {
            return;
        }

        $docblock = $this->getDocComment($schema);
        if ($docblock === null) {
            return;
        }

        $content = $this->docblockText($docblock);
        if ($content !== null) {
            $schema->description = $content;
        }
    }

    protected function augmentDeprecated(OA\Operation|OA\Schema $attribute): void
    {
        if ($attribute->deprecated !== null) {
            return;
        }

        $docblock = $this->getDocComment($attribute);
        if ($docblock === null) {
            return;
        }

        if ($this->parser->isDeprecated($docblock)) {
            $attribute->deprecated = true;
        }
    }

    protected function augmentOperationParameters(OA\Operation $operation): void
    {
        if (!$operation->parameters) {
            return;
        }

        $paramDescriptions = $this->paramDescriptions($this->getDocComment($operation));

        foreach ($operation->parameters as $parameter) {
            if (Undefined::isDefault($parameter->description) && $parameter->name !== null && isset($paramDescriptions[$parameter->name])) {
                $parameter->description = $paramDescriptions[$parameter->name];
            }
        }
    }

    protected function augmentProperty(OA\Property $property): void
    {
        $property->schema ??= new OA\Schema();
        if ($this->getPropertyDocComment($property->schema) !== null) {
            return;
        }

        $docblock = $this->getDocComment($property->schema);
        // a property built in code may have its class as reflector, whose docblock describes the class
        if ($docblock === null && !$property->getReflector() instanceof \ReflectionClass) {
            $docblock = $this->getDocComment($property);
        }
        if ($docblock !== null) {
            $this->augmentPropertyDocumentation($property->schema, $docblock);
        }
    }

    protected function augmentSchema(OA\Schema $schema): void
    {
        if (($docblock = $this->getPropertyDocComment($schema)) !== null) {
            $this->augmentPropertyDocumentation($schema, $docblock);
        } elseif ($schema->getReflector() instanceof \ReflectionClass) {
            $this->augmentDescription($schema);
            $this->augmentDeprecated($schema);
        }
    }

    protected function augmentHeader(OA\Header $header): void
    {
        if (($docblock = $this->getPropertyDocComment($header)) !== null) {
            $this->augmentPropertyDocumentation($header, $docblock);
        }
    }

    protected function augmentPropertyDocumentation(OA\Parameter|OA\Header|OA\Schema $attribute, string $docblock): void
    {
        if (Undefined::isDefault($attribute->description)) {
            $content = $this->docblockText($docblock);
            if ($content !== null) {
                $attribute->description = $content;
            } else {
                // Descriptions embedded in @var tags need parseVarLine();
                // parseDocblock() only extracts free text before tags.
                $varLine = $this->parser->parseVarLine($docblock);
                if ($varLine['description'] !== null) {
                    $attribute->description = $varLine['description'];
                }
            }
        }

        if ($attribute->deprecated === null && $this->parser->isDeprecated($docblock)) {
            $attribute->deprecated = true;
        }

        if (Undefined::isDefault($attribute->example) && $attribute->examples === null) {
            $schema = $attribute instanceof OA\Schema ? $attribute : ($attribute->schema ?? new OA\Schema());
            $attribute->example = $this->extractExample($schema, $docblock);
        }
    }

    protected function augmentParameterDescription(OA\Parameter $parameter): void
    {
        if (($docblock = $this->getPropertyDocComment($parameter)) !== null) {
            $this->augmentPropertyDocumentation($parameter, $docblock);
        }

        if (!Undefined::isDefault($parameter->description)) {
            return;
        }

        $reflector = $parameter->getReflector();
        if (!$reflector instanceof \ReflectionParameter) {
            return;
        }

        // PHP 8.6+ exposes docblocks on parameters directly
        if (method_exists($reflector, 'getDocComment') && ($doc = $reflector->getDocComment()) !== false) {
            $varLine = $this->parser->parseVarLine($doc);
            if ($varLine['description'] !== null) {
                $parameter->description = $varLine['description'];

                return;
            }
        }

        $doc = $reflector->getDeclaringFunction()->getDocComment();
        $description = $this->paramDescriptions($doc !== false ? $doc : null)[$reflector->getName()] ?? null;
        if ($description !== null) {
            $parameter->description = $description;
        }
    }

    /**
     * The text of a docblock before its tags, or `null` where it has none.
     */
    protected function docblockText(string $docblock): ?string
    {
        $content = $this->parser->parseDocblock($docblock);

        return $content === '' || Undefined::isDefault($content) ? null : $content;
    }

    /**
     * The descriptions a docblock's `@param` tags give, by parameter name.
     *
     * @return array<string, string>
     */
    protected function paramDescriptions(?string $docblock): array
    {
        if ($docblock === null) {
            return [];
        }

        $tags = [];
        $this->parser->parseDocblock($docblock, $tags);

        return array_filter(array_map(static fn (array $param): ?string => $param['description'], $tags['param'] ?? []), static fn (?string $description): bool => $description !== null);
    }

    protected function getPropertyDocComment(AttributeInterface $attribute): ?string
    {
        $reflector = $attribute->getReflector();
        if (!$reflector instanceof \ReflectionProperty && (!$reflector instanceof \ReflectionParameter || !$reflector->isPromoted())) {
            return null;
        }

        return $this->getDocComment($attribute);
    }

    protected function getDocComment(AttributeInterface $attribute): ?string
    {
        $reflector = $attribute->getReflector();
        if (!$reflector instanceof \Reflector) {
            return null;
        }

        if ($reflector instanceof \ReflectionParameter) {
            $reflector = ClassReflector::promotedProperty($reflector) ?? $reflector;
        }

        if (!method_exists($reflector, 'getDocComment')) {
            return null;
        }

        $doc = $reflector->getDocComment();

        return $doc !== false ? $doc : null;
    }

    protected function extractSummary(string $content): ?string
    {
        $summary = $this->parser->extractCommentSummary($content);

        return Undefined::isDefault($summary) ? null : $summary;
    }

    protected function extractDescription(string $content): ?string
    {
        $description = $this->parser->extractCommentDescription($content);

        return Undefined::isDefault($description) ? null : $description;
    }

    protected function extractExample(OA\Schema $schema, string $docblock): mixed
    {
        $example = $this->parser->extractExample($docblock);
        if ($example === null) {
            return Undefined::UNDEFINED;
        }

        return $this->parser->castExample($example, (array) $schema->type, $schema->nullable === true);
    }
}
