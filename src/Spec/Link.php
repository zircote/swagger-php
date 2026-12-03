<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Spec;

use OpenApi\Contracts\RefInterface;
use OpenApi\Spec\Concerns\RefTrait;
use OpenApi\Undefined;

/**
 * Describes a possible design-time link for a response.
 *
 * @see [Link Object](https://spec.openapis.org/oas/v3.1.1.html#link-object)
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
class Link extends AbstractAttribute implements RefInterface
{
    use RefTrait;

    /** The name this attribute is filed under in `components`; null for an inline one. */
    public ?string $component = null;

    /**
     * @param string|null              $link         The link name — the key the link nests under in a response
     * @param string|null              $operationRef A relative or absolute URI reference to a linked operation
     * @param string|null              $operationId  The name of an existing operation (mutually exclusive with operationRef)
     * @param array<string,mixed>|null $parameters   Values to pass to the linked operation's parameters
     * @param mixed                    $requestBody  A value to use as the request body for the linked operation
     * @param string|null              $description  A description of the link (CommonMark syntax)
     * @param string|null              $ref          A JSON Reference to a reusable link
     * @param Server|null              $server       A server object to be used by the target operation
     * @param string|null              $component    The name this is filed under in `components`, which makes it a reusable component
     * @param array<string,mixed>|null $x            Vendor extensions (x-* properties)
     * @param list<Attachable>|null    $attachables  Reusable custom attachable attributes
     * @param Fan|null                 $fan          Where this attribute goes when more than one attribute could hold it
     * @param string|null              $summary      A short summary of what `ref` points to, written only beside `ref` and from OpenAPI 3.1 on
     */
    public function __construct(
        public ?string $link = null,
        public ?string $operationRef = null,
        public ?string $operationId = null,
        public ?array $parameters = null,
        public mixed $requestBody = Undefined::UNDEFINED,
        public ?string $description = null,
        public string|Schema\Ref|null $ref = null,
        public ?Server $server = null,
        ?string $component = null,
        ?array $x = null,
        ?array $attachables = null,
        ?Fan $fan = null,
        public ?string $summary = null,
    ) {
        $this->component = $component;

        parent::__construct(x: $x, attachables: $attachables, fan: $fan);
    }

    public function isRoot(): bool
    {
        return $this->ref === null && ($this->component !== null || $this->link !== null);
    }

    public function merge(): array
    {
        return [
            Components::class => 'links[]',
            Response::class => 'links[]',
        ];
    }

    public function contained(): array
    {
        return [
            Components::class => 'links[]',
            Response::class => 'links[]',
        ];
    }

    public function keyFields(): array
    {
        return ['link'];
    }
}
