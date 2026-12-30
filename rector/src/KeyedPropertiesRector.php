<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Rector;

use OpenApi\Spec\Format;
use OpenApi\Spec\Type;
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
 * Keys a `properties:` list by property name.
 *
 * A property that names itself and carries nothing but its schema becomes `'name' => schema`:
 * `new Property(property: 'name', schema: new Schema(type: 'string', example: 'gin'))` becomes
 * `'name' => new Schema(type: 'string', example: 'gin')`. A classic property, which carries its
 * schema keywords itself, becomes a `Schema` with those keywords. A schema that sets nothing but a
 * type becomes the `Type` case, and one with a type and the format that implies it the `Format`
 * case.
 *
 * A property with anything else, such as `required:`, `x:` or a name that is not a literal,
 * stays as it is; the two forms mix in one array. A list in which two properties share a name is
 * left alone, since keys cannot repeat.
 *
 * It runs before the rename and the classic rules, so the schemas it writes under their classic
 * name are handled by them as the properties would have been.
 */
final class KeyedPropertiesRector extends AbstractRector
{
    /**
     * What takes a `properties:` list, classic names included: a parent is visited before its
     * children, so the rename may not have reached the node yet.
     */
    private const HOLDERS = [
        'OpenApi\Spec\Schema',
        'OpenApi\Spec\Schema\Items',
        'OpenApi\Spec\Schema\AdditionalProperties',
        'OpenApi\Spec\MediaType\Json',
        'OpenApi\Spec\MediaType\Xml',
        'OpenApi\Attributes\Schema',
        'OpenApi\Attributes\Items',
        'OpenApi\Attributes\AdditionalProperties',
        'OpenApi\Attributes\Property',
        'OpenApi\Attributes\JsonContent',
        'OpenApi\Attributes\XmlContent',
    ];

    private const SPEC_PROPERTY = 'OpenApi\Spec\Property';

    private const CLASSIC_PROPERTY = 'OpenApi\Attributes\Property';

    /** What a keyed property may hold; only the first two collapse to a `Type` or `Format` case. */
    private const SCHEMAS = ['OpenApi\Spec\Schema', 'OpenApi\Attributes\Schema', 'OpenApi\Spec\Schema\Items', 'OpenApi\Spec\Schema\Ref'];

    private const PLAIN_SCHEMAS = ['OpenApi\Spec\Schema', 'OpenApi\Attributes\Schema'];

    /** @var list<string>|null */
    private ?array $schemaKeywords = null;

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Key a properties list by property name', [new CodeSample(
            <<<'CODE_SAMPLE'
new \OpenApi\Spec\Schema(properties: [
    new \OpenApi\Spec\Property(property: 'name', schema: new \OpenApi\Spec\Schema(type: 'string', example: 'gin')),
    new \OpenApi\Spec\Property(property: 'id', schema: new \OpenApi\Spec\Schema(type: 'integer')),
])
CODE_SAMPLE,
            <<<'CODE_SAMPLE'
new \OpenApi\Spec\Schema(properties: [
    'name' => new \OpenApi\Spec\Schema(type: 'string', example: 'gin'),
    'id' => \OpenApi\Spec\Type::Integer,
])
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
        if (!$class instanceof Node\Name || !in_array($this->getName($class), self::HOLDERS, true)) {
            return null;
        }

        $list = null;
        foreach ($node->args as $arg) {
            if ($arg instanceof Arg && $arg->name instanceof Identifier && $arg->name->toString() === 'properties') {
                $list = $arg->value;
            }
        }

        if (!$list instanceof Array_) {
            return null;
        }

        $items = [];
        $names = [];
        $changed = false;
        foreach ($list->items as $item) {
            if (!$item instanceof ArrayItem || $item->key instanceof Expr || $item->unpack) {
                return null;
            }

            $literal = $this->literalName($item->value);
            if ($literal !== null && isset($names[$literal])) {
                return null;
            }
            if ($literal !== null) {
                $names[$literal] = true;
            }

            [$name, $schema] = $this->keyed($item->value) ?? [null, null];
            if ($name === null || $schema === null) {
                $items[] = $item;

                continue;
            }

            $items[] = new ArrayItem($schema, new String_($name));
            $changed = true;
        }

        if (!$changed) {
            return null;
        }

        $list->items = $items;

        return $node;
    }

    /**
     * The name a property is written with, or null where it is not a literal.
     */
    private function literalName(Expr $property): ?string
    {
        if (!$property instanceof New_) {
            return null;
        }

        foreach ($property->args as $position => $arg) {
            if ($arg instanceof Arg && $arg->value instanceof String_ && ($arg->name instanceof Identifier ? $arg->name->toString() === 'property' : $position === 0)) {
                return $arg->value->value;
            }
        }

        return null;
    }

    /**
     * The name and the keyed value a property stands for, or null where it carries more.
     *
     * @return array{string, Expr}|null
     */
    private function keyed(Expr $property): ?array
    {
        if (!$property instanceof New_ || !$property->class instanceof Node\Name) {
            return null;
        }

        $class = $this->getName($property->class);
        if ($class !== self::SPEC_PROPERTY && $class !== self::CLASSIC_PROPERTY) {
            return null;
        }

        $name = null;
        $schema = null;
        $keywords = [];
        $parameters = $this->parameters($class);
        foreach ($property->args as $position => $arg) {
            // a positional argument is named here, by the constructor: the property is a child of
            // the list, so nothing has named it yet
            if (!$arg instanceof Arg || $arg->unpack || (!$arg->name instanceof Identifier && !isset($parameters[$position]))) {
                return null;
            }

            $argName = $arg->name instanceof Identifier ? $arg->name->toString() : $parameters[$position];
            if (!$arg->name instanceof Identifier) {
                $arg = new Arg($arg->value, name: new Identifier($argName));
            }
            if ($argName === 'property') {
                if (!$arg->value instanceof String_) {
                    return null;
                }
                $name = $arg->value->value;
            } elseif ($argName === 'schema' && $arg->value instanceof New_) {
                $schema = $arg->value;
            } elseif ($class === self::CLASSIC_PROPERTY && $this->isSchemaKeyword($argName, $arg->value)) {
                $keywords[] = $arg;
            } else {
                // a classic `schema:` reference, or an argument of the property's own
                return null;
            }
        }

        if ($name === null || ($schema instanceof New_ && $keywords !== [])) {
            return null;
        }

        $schema ??= new New_(new FullyQualified('OpenApi\Attributes\Schema'), $keywords);
        if (!$schema->class instanceof Node\Name || !in_array($this->getName($schema->class), self::SCHEMAS, true)) {
            return null;
        }

        $plain = in_array($this->getName($schema->class), self::PLAIN_SCHEMAS, true);

        return [$name, ($plain ? $this->typeOnly($schema) : null) ?? $schema];
    }

    /**
     * The constructor's parameter names, in order.
     *
     * @return list<string>
     */
    private function parameters(string $class): array
    {
        $constructor = class_exists($class) ? (new \ReflectionClass($class))->getConstructor() : null;

        return $constructor instanceof \ReflectionMethod
            ? array_map(static fn (\ReflectionParameter $parameter): string => $parameter->getName(), $constructor->getParameters())
            : [];
    }

    /**
     * A classic property argument that is a keyword of the schema it carries.
     *
     * Classic `required` is the list of the object the property describes when it is an array, and
     * a flag about the property itself otherwise, which a keyed schema cannot hold.
     */
    private function isSchemaKeyword(string $name, Expr $value): bool
    {
        if ($name === 'required') {
            return $value instanceof Array_;
        }

        if ($this->schemaKeywords === null) {
            $constructor = (new \ReflectionClass('OpenApi\Spec\Schema'))->getConstructor();
            // `schema` and `component` name a component on a `Schema`; a classic property's `schema` is
            // a reference
            $own = ['schema', 'component', 'x', 'attachables', 'fan'];
            $this->schemaKeywords = $constructor instanceof \ReflectionMethod
                ? array_values(array_diff(array_map(static fn (\ReflectionParameter $parameter): string => $parameter->getName(), $constructor->getParameters()), $own))
                : [];
        }

        return in_array($name, $this->schemaKeywords, true);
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
                'type' => $type = Type::tryFrom($arg->value->value),
                'format' => $format = Format::tryFrom($arg->value->value),
                default => $type = $format = null,
            };

            if ($type === null && $format === null) {
                return null;
            }
        }

        if ($type === null || ($format === null && count($schema->args) > 1)) {
            return null;
        }

        if ($format instanceof Format) {
            return $format->type() === $type ? new ClassConstFetch(new FullyQualified(Format::class), $format->name) : null;
        }

        return new ClassConstFetch(new FullyQualified(Type::class), $type->name);
    }
}
