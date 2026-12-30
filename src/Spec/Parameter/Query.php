<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Spec\Parameter;

use OpenApi\Spec as OA;
use OpenApi\Undefined;

/**
 * A parameter passed via the URL query string.
 *
 * Allows to shorten this:
 *
 * ```php
 * #[OA\Parameter(name: 'limit', in: 'query', schema: new OA\Schema(type: 'integer'))]
 * ```
 *
 * to this:
 *
 * ```php
 * #[OA\Parameter\Query(name: 'limit', schema: new OA\Schema(type: 'integer'))]
 * ```
 *
 * @see [Parameter Object](https://spec.openapis.org/oas/v3.1.1.html#parameter-object)
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::TARGET_PARAMETER | \Attribute::IS_REPEATABLE)]
class Query extends OA\Parameter
{
    /**
     * @param list<OA\Example>|null                $examples
     * @param OA\MediaType|list<OA\MediaType>|null $content
     * @param array<string,mixed>|null             $x
     * @param list<OA\Attachable>|null             $attachables
     */
    public function __construct(
        ?string $parameter = null,
        ?string $name = null,
        ?string $description = Undefined::UNDEFINED,
        ?bool $required = null,
        ?bool $deprecated = null,
        ?bool $allowEmptyValue = null,
        string|OA\Schema\Ref|null $ref = null,
        string|OA\ParameterStyle|null $style = null,
        ?bool $explode = null,
        ?bool $allowReserved = null,
        OA\Schema|OA\Type|OA\Format|null $schema = null,
        mixed $example = Undefined::UNDEFINED,
        ?array $examples = null,
        OA\MediaType|array|null $content = null,
        ?string $component = null,
        ?array $x = null,
        ?array $attachables = null,
        ?OA\Fan $fan = null,
        ?string $summary = null,
    ) {
        parent::__construct(
            parameter: $parameter,
            name: $name,
            in: OA\ParameterIn::Query,
            description: $description,
            required: $required,
            deprecated: $deprecated,
            allowEmptyValue: $allowEmptyValue,
            ref: $ref,
            style: $style,
            explode: $explode,
            allowReserved: $allowReserved,
            schema: $schema,
            example: $example,
            examples: $examples,
            content: $content,
            component: $component,
            x: $x,
            attachables: $attachables,
            fan: $fan,
            summary: $summary,
        );
    }
}
