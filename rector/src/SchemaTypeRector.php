<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Rector;

use OpenApi\Spec as OA;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use Rector\Rector\AbstractRector;
use Symplify\RuleDocGenerator\ValueObject\CodeSample\CodeSample;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;

/**
 * Writes a schema that sets nothing but a type as that `Type`, or as the `Format` that implies it.
 *
 * `new Query(name: 'page', schema: new Schema(type: 'integer'))` becomes
 * `new Query(name: 'page', schema: Type::Integer)`, and `'id' => new Schema(type: 'integer')` in keyed
 * `properties` becomes `'id' => Type::Integer`. The attribute stores the same schema either way.
 *
 * Only the attributes listed here are matched, not classes extending them: the constructor of a
 * subclass may take a `Schema` and nothing else.
 *
 * It runs last among the rules that write a schema. The attribute only marks its schema, and the schema
 * is replaced on its own visit, after the rules that rewrite its `type`, such as `long`.
 */
final class SchemaTypeRector extends AbstractRector
{
    /**
     * What takes a `Type` or `Format` as its `schema`, classic names included: a parent is visited before
     * its children, so the rename may not have reached the node yet.
     */
    private const HOLDERS = [
        'OpenApi\Spec\Property',
        'OpenApi\Spec\Property\Encoded',
        'OpenApi\Spec\Parameter',
        'OpenApi\Spec\Parameter\Cookie',
        'OpenApi\Spec\Parameter\Header',
        'OpenApi\Spec\Parameter\Path',
        'OpenApi\Spec\Parameter\Query',
        'OpenApi\Spec\Header',
        'OpenApi\Spec\MediaType',
        'OpenApi\Spec\MediaType\Json',
        'OpenApi\Spec\MediaType\Xml',
        'OpenApi\Attributes\Property',
        'OpenApi\Attributes\Parameter',
        'OpenApi\Attributes\CookieParameter',
        'OpenApi\Attributes\HeaderParameter',
        'OpenApi\Attributes\PathParameter',
        'OpenApi\Attributes\QueryParameter',
        'OpenApi\Attributes\Header',
        'OpenApi\Attributes\MediaType',
        'OpenApi\Attributes\JsonContent',
        'OpenApi\Attributes\XmlContent',
    ];

    private const SCHEMAS = ['OpenApi\Spec\Schema', 'OpenApi\Attributes\Schema'];

    /** Node attribute on a schema that may be written as its type. */
    private const SHORTEN = 'openapi_shorten_schema';

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Write a schema that sets nothing but a type as that type', [new CodeSample(
            <<<'CODE_SAMPLE'
#[\OpenApi\Spec\Parameter\Query(name: 'page', schema: new \OpenApi\Spec\Schema(type: 'integer'))]
CODE_SAMPLE,
            <<<'CODE_SAMPLE'
#[\OpenApi\Spec\Parameter\Query(name: 'page', schema: \OpenApi\Spec\Type::Integer)]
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
        if (!$class instanceof Node\Name) {
            return null;
        }

        $name = $this->getName($class);
        $takesSchema = in_array($name, self::HOLDERS, true);
        $takesProperties = in_array($name, KeyedPropertiesRector::HOLDERS, true);
        foreach ($node->args as $arg) {
            if (!$arg instanceof Arg || !$arg->name instanceof Identifier) {
                continue;
            }

            if ($takesSchema && $arg->name->toString() === 'schema') {
                $this->mark($arg->value);
            } elseif ($takesProperties && $arg->name->toString() === 'properties' && $arg->value instanceof Array_) {
                foreach ($arg->value->items as $item) {
                    if ($item instanceof ArrayItem && $item->key instanceof Expr) {
                        $this->mark($item->value);
                    }
                }
            }
        }

        return $node instanceof New_ && $node->getAttribute(self::SHORTEN) === true && in_array($name, self::SCHEMAS, true)
            ? $this->typeOnly($node)
            : null;
    }

    private function mark(Expr $schema): void
    {
        if ($schema instanceof New_) {
            $schema->setAttribute(self::SHORTEN, true);
        }
    }

    /**
     * The `Type` or `Format` case for a schema that sets a type and nothing but its format.
     */
    private function typeOnly(New_ $schema): ?ClassConstFetch
    {
        $type = null;
        $format = null;
        foreach ($schema->args as $arg) {
            if (!$arg instanceof Arg || !$arg->name instanceof Identifier || !$arg->value instanceof String_) {
                return null;
            }

            match ($arg->name->toString()) {
                'type' => $type = OA\Type::tryFrom($arg->value->value),
                'format' => $format = OA\Format::tryFrom($arg->value->value),
                default => $type = $format = null,
            };

            if ($type === null && $format === null) {
                return null;
            }
        }

        if ($type === null || ($format === null && count($schema->args) > 1)) {
            return null;
        }

        if ($format instanceof OA\Format) {
            return $format->type() === $type ? new ClassConstFetch(new FullyQualified(OA\Format::class), $format->name) : null;
        }

        return new ClassConstFetch(new FullyQualified(OA\Type::class), $type->name);
    }
}
