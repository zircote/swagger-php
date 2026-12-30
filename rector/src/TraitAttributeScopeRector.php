<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Rector;

use PhpParser\Node;
use PhpParser\Node\Stmt\Trait_;
use PHPStan\Analyser\Scope;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Symplify\RuleDocGenerator\ValueObject\CodeSample\CodeSample;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;

/**
 * Lets the other rules change an attribute that sits on a trait. Changes no code itself.
 *
 * PHPStan does not process the attributes of a trait, and Rector fills in the scope of their arguments
 * only. A rule that returns such an attribute changed fails with "is missing scope required for scope
 * refresh", and the whole file stays as it was. The attributes get the scope of the trait here.
 *
 * It has to come first in a set. A trait is visited before its attributes, so one rule covers all others.
 */
final class TraitAttributeScopeRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Give the attributes of a trait a scope, for the rules that change them', [new CodeSample(
            <<<'CODE_SAMPLE'
#[\OpenApi\Attributes\Schema]
trait HasId
{
}
CODE_SAMPLE,
            <<<'CODE_SAMPLE'
#[\OpenApi\Attributes\Schema]
trait HasId
{
}
CODE_SAMPLE
        )]);
    }

    public function getNodeTypes(): array
    {
        return [Trait_::class];
    }

    /**
     * @param Trait_ $node
     */
    public function refactor(Node $node): ?Node
    {
        $scope = $node->getAttribute(AttributeKey::SCOPE);
        if (!$scope instanceof Scope) {
            return null;
        }

        foreach ($node->attrGroups as $group) {
            foreach ([$group, ...$group->attrs] as $attribute) {
                if (!$attribute->getAttribute(AttributeKey::SCOPE) instanceof Scope) {
                    $attribute->setAttribute(AttributeKey::SCOPE, $scope);
                }
            }
        }

        return null;
    }
}
