<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Rector;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use Rector\Rector\AbstractRector;
use Symplify\RuleDocGenerator\ValueObject\CodeSample\CodeSample;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;

/**
 * Writes a classic `Items` as a `Schema` where the spec `Schema\Items` would add an array.
 *
 * Classic `Items` is the item schema wherever it is written. The spec `Schema\Items` is an array of
 * what it describes, except directly in the `items` of a schema that is not an `Items` itself, where
 * it is read as the item schema. The rename alone therefore changes the document in two places: in
 * the `items` of another `Items`, which is an array of arrays, and in a keyword such as `anyOf`.
 *
 * Only the classic name is matched. A `Schema\Items` already written for spec means the array.
 *
 * It runs before the rename, and after `ItemsShortcutRector`, which can put an `Items` in place of the
 * schema around it: a rule that ran before the replacement never sees what is nested in there.
 */
final class ItemsToSchemaRector extends AbstractRector
{
    private const ITEMS = 'OpenApi\Attributes\Items';

    private const SCHEMA = 'OpenApi\Attributes\Schema';

    /** Schema keywords other than `items` that hold a schema, or a list or map of them. */
    private const KEYWORDS = [
        'allOf', 'anyOf', 'oneOf', 'not', 'if', 'then', 'else', 'contains', 'prefixItems', 'additionalItems',
        'unevaluatedItems', 'propertyNames', 'patternProperties', 'unevaluatedProperties', 'dependentSchemas',
        'contentSchema',
    ];

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Write a classic Items as a Schema where the spec Items would add an array', [new CodeSample(
            <<<'CODE_SAMPLE'
new \OpenApi\Attributes\Items(type: 'array', items: new \OpenApi\Attributes\Items(type: 'integer'))
CODE_SAMPLE,
            <<<'CODE_SAMPLE'
new \OpenApi\Attributes\Items(type: 'array', items: new \OpenApi\Attributes\Schema(type: 'integer'))
CODE_SAMPLE
        )]);
    }

    public function getNodeTypes(): array
    {
        return [Attribute::class, New_::class];
    }

    /**
     * @param Attribute|New_ $node
     */
    public function refactor(Node $node): ?Node
    {
        $class = $node instanceof Attribute ? $node->name : $node->class;
        $inItems = $class instanceof Node\Name && $this->isName($class, self::ITEMS);

        $changed = false;
        foreach ($node->args as $arg) {
            if (!$arg instanceof Arg || !$arg->name instanceof Identifier) {
                continue;
            }

            $name = $arg->name->toString();
            if ($name === 'items' ? $inItems : in_array($name, self::KEYWORDS, true)) {
                $changed = $this->toSchema($arg->value) || $changed;
            }
        }

        return $changed ? $node : null;
    }

    private function toSchema(Expr $value): bool
    {
        if ($value instanceof Array_) {
            $changed = false;
            foreach ($value->items as $item) {
                $changed = ($item instanceof ArrayItem && $this->toSchema($item->value)) || $changed;
            }

            return $changed;
        }

        if (!$value instanceof New_ || !$value->class instanceof Node\Name || !$this->isName($value->class, self::ITEMS)) {
            return false;
        }

        // both constructors take the same parameters in the same order, so positional arguments hold
        $value->class = new FullyQualified(self::SCHEMA);

        return true;
    }
}
