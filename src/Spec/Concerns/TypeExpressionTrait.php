<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Spec\Concerns;

/**
 * Implements `TypeExpressionInterface`.
 */
trait TypeExpressionTrait
{
    protected ?string $typeExpression = null;

    public function getTypeExpression(): ?string
    {
        return $this->typeExpression;
    }

    public function setTypeExpression(?string $typeExpression): static
    {
        $this->typeExpression = $typeExpression;

        return $this;
    }
}
