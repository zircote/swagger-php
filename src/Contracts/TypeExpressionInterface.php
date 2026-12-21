<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Contracts;

/**
 * A spec attribute built in code that can take its type as a type expression, a type written as a
 * docblock writes it, such as `list<Tag>|null`.
 *
 * The type is read in place of the type of the attribute's reflector, as a docblock in the
 * reflector's class would be, so its names resolve against that class's `use` statements, and a
 * fully qualified name needs its leading backslash. Without a reflector, the type is read in no
 * class and each name needs to be fully qualified. The reflector also names where the attribute
 * comes from in messages.
 */
interface TypeExpressionInterface extends AttributeInterface
{
    public function getTypeExpression(): ?string;

    public function setTypeExpression(?string $typeExpression): static;
}
