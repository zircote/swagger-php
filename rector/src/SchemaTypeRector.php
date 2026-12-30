<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Rector;

use OpenApi\Rector\Concerns\TypeOnlyTrait;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use Rector\Rector\AbstractRector;
use Symplify\RuleDocGenerator\ValueObject\CodeSample\CodeSample;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;

/**
 * Writes a `schema:` that sets nothing but a type as that `Type`, or as the `Format` that implies it.
 *
 * `new Query(name: 'page', schema: new Schema(type: 'integer'))` becomes
 * `new Query(name: 'page', schema: Type::Integer)`. The attribute stores the same schema either way.
 *
 * Only the attributes listed here are matched, not classes extending them: the constructor of a
 * subclass may take a `Schema` and nothing else.
 *
 * It runs last among the rules that write a schema. The attribute only marks its schema, and the schema
 * is replaced on its own visit, after the rules that rewrite its `type`, such as `long`.
 */
final class SchemaTypeRector extends AbstractRector
{
    use TypeOnlyTrait;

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
        if (in_array($name, self::HOLDERS, true)) {
            foreach ($node->args as $arg) {
                if ($arg instanceof Arg && $arg->name instanceof Identifier && $arg->name->toString() === 'schema' && $arg->value instanceof New_) {
                    $arg->value->setAttribute(self::SHORTEN, true);
                }
            }

            return null;
        }

        return $node instanceof New_ && $node->getAttribute(self::SHORTEN) === true && in_array($name, self::SCHEMAS, true)
            ? $this->typeOnly($node)
            : null;
    }
}
