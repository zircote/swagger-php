<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Rector;

use OpenApi\Augmenter\Shortcuts;
use OpenApi\Spec\Schema;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use Rector\Rector\AbstractRector;
use Symplify\RuleDocGenerator\ValueObject\CodeSample\CodeSample;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;

/**
 * Writes an array schema whose `items` is an `Items` as that `Items` alone.
 *
 * Classic `Items` is the item schema, so `new Schema(type: 'array', items: new Items(type: 'integer'))`
 * comes out of the rename as a spec `Schema` holding a `Schema\Items`. That renders right, since an
 * `Items` directly in the `items` of a plain schema is read as the item schema, but the spec
 * `Schema\Items` is the array itself: `new Schema\Items(type: 'integer')` says the same thing.
 *
 * The two fold only where nothing changes place. Every argument of the array schema has to be one
 * a `Schema\Items` keeps on the array, and no argument of the item schema may be one, or it would
 * move from the items to the array. Positional arguments leave the schema alone.
 *
 * Two arrays stay in the long form, since the short one means something else there:
 *
 * - one declared on a property, method, parameter or constant. A written `type` is the whole type,
 *   while a `Schema\Items` takes `null` and the item type from the PHP declaration
 * - one that is the `items` of a plain schema, where a `Schema\Items` is read as the item schema
 *   and the array would be lost
 *
 * It runs early in the set and returns the item schema's own node, under the name it has, so the
 * rename and the rules after it treat that node as they would have where it was. A rule that ran
 * before a replacement never sees what the replacement brings in.
 */
final class ItemsShortcutRector extends AbstractRector
{
    /**
     * The array schema, by the name a node may carry.
     *
     * The classic name is here because the rename may not have reached the node yet, and the item
     * schema's classic name for the same reason: a parent is visited before its children.
     */
    private const ARRAYS = ['OpenApi\Spec\Schema', 'OpenApi\Attributes\Schema'];

    private const ITEMS = ['OpenApi\Spec\Schema\Items', 'OpenApi\Attributes\Items'];

    /** Attributes whose schema takes part of its type from the PHP declaration they sit on. */
    private const DECLARED = ['OpenApi\Spec\Schema', 'OpenApi\Spec\Property', 'OpenApi\Attributes\Schema', 'OpenApi\Attributes\Property'];

    /** Node attribute on an `Items` whose array schema stays as it is. */
    private const KEEP = 'openapi_keep_array';

    /** @var list<string>|null */
    private ?array $arrayKeywords = null;

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Write an array schema whose items is an Items as that Items alone', [new CodeSample(
            <<<'CODE_SAMPLE'
new \OpenApi\Spec\Schema(type: 'array', description: 'Tag ids', items: new \OpenApi\Spec\Schema\Items(type: 'integer'))
CODE_SAMPLE,
            <<<'CODE_SAMPLE'
new \OpenApi\Spec\Schema\Items(type: 'integer', description: 'Tag ids')
CODE_SAMPLE
        )]);
    }

    public function getNodeTypes(): array
    {
        return [Property::class, ClassMethod::class, Param::class, ClassConst::class, Attribute::class, New_::class];
    }

    /**
     * @param Property|ClassMethod|Param|ClassConst|Attribute|New_ $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node instanceof Attribute && !$node instanceof New_) {
            $this->keepDeclared($node);

            return null;
        }

        $this->keepNested($node);

        $class = $node instanceof Attribute ? $node->name : $node->class;
        if (!$class instanceof Node\Name || !in_array($this->getName($class), self::ARRAYS, true)) {
            return null;
        }

        $items = null;
        $keep = [];
        foreach ($node->args as $arg) {
            if (!$arg instanceof Arg || !$arg->name instanceof Identifier) {
                return null;
            }

            $name = $arg->name->toString();
            if ($name === 'items') {
                $items = $arg->value;
            } elseif ($name === 'type') {
                // an array schema says so or leaves it to `items`; any other type is not one
                if (!$arg->value instanceof String_ || $arg->value->value !== 'array') {
                    return null;
                }
            } elseif (in_array($name, $this->arrayKeywords(), true)) {
                $keep[] = $arg;
            } else {
                return null;
            }
        }

        if (!$items instanceof New_ || !$items->class instanceof Node\Name || !in_array($this->getName($items->class), self::ITEMS, true)) {
            return null;
        }

        if ($items->getAttribute(self::KEEP) === true) {
            return null;
        }

        $itemArgs = [];
        foreach ($items->args as $arg) {
            if (!$arg instanceof Arg || !$arg->name instanceof Identifier || in_array($arg->name->toString(), $this->arrayKeywords(), true)) {
                return null;
            }
            $itemArgs[] = $arg;
        }

        // the item schema's own node, still under the name it has, so the rules after this one and
        // the rename treat it as they would have where it was
        $args = [...$itemArgs, ...$keep];
        if ($node instanceof Attribute) {
            $node->name = $items->class;
            $node->args = $args;

            return $node;
        }

        $items->args = $args;

        return $items;
    }

    /**
     * Keeps the arrays declared on a PHP element, whose type the declaration would add to.
     */
    private function keepDeclared(Property|ClassMethod|Param|ClassConst $element): void
    {
        foreach ($element->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                $name = (string) $this->getName($attribute->name);
                if (array_filter(self::DECLARED, static fn (string $class): bool => is_a($name, $class, true)) === []) {
                    continue;
                }

                $this->keepItems($attribute);
                foreach ($attribute->args as $arg) {
                    if ($this->isPlainSchema($arg->value)) {
                        $this->keepItems($arg->value);
                    }
                }
            }
        }
    }

    /**
     * Keeps an array that is itself the `items` of a schema.
     */
    private function keepNested(Attribute|New_ $node): void
    {
        foreach ($node->args as $arg) {
            if ($arg instanceof Arg && $arg->name instanceof Identifier && $arg->name->toString() === 'items' && $this->isPlainSchema($arg->value)) {
                $this->keepItems($arg->value);
            }
        }
    }

    private function keepItems(Attribute|New_ $schema): void
    {
        foreach ($schema->args as $arg) {
            if ($arg instanceof Arg && $arg->value instanceof New_) {
                $arg->value->setAttribute(self::KEEP, true);
            }
        }
    }

    /**
     * @phpstan-assert-if-true New_ $value
     */
    private function isPlainSchema(Node $value): bool
    {
        return $value instanceof New_ && $value->class instanceof Node\Name && in_array($this->getName($value->class), self::ARRAYS, true);
    }

    /**
     * What a `Schema\Items` keeps on the array rather than moving into its items.
     *
     * @return list<string>
     */
    private function arrayKeywords(): array
    {
        if ($this->arrayKeywords === null) {
            /** @var list<string> $metadata */
            $metadata = (new \ReflectionClassConstant(Shortcuts::class, 'ITEMS_KEEP_PROPERTIES'))->getValue();
            $this->arrayKeywords = [...Schema::ARRAY_PROPERTIES, ...$metadata];
        }

        return $this->arrayKeywords;
    }
}
