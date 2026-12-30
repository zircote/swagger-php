# Augmenter Reference

This page is generated automatically from the `swagger-php` sources.

For improvements head over to [GitHub](https://github.com/zircote/swagger-php) and create a PR ;)


Augmenters enrich the collected specification with inferred data before compilation.
They run in groups — **resolve** (type inference, refs), **reduce** (filtering, cleanup),
and **augment** (docblocks, operation ids, tags) — and are listed below in execution order.

Augmenters run in hybrid and spec mode.

## Augmenter Configuration

### Command line
The `-c` option takes a name/value pair: the augmenter name (starting lowercase)
and the option name, separated by a dot (`.`).

To list the available augmenter names and options use `-D`. It still requires a
source path, e.g. `./vendor/bin/openapi -D src`. Unknown keys are
reported as warnings.

```shell
> ./vendor/bin/openapi -c operationIds.hash=true src
> ./vendor/bin/openapi -c pathFilter.tags[]=/pets/ -c pathFilter.tags[]=/store/ src
```

### Programmatically with PHP
Configuration can be set using the `Builder::withAugmenters()` method to access the pipeline
and configure individual augmenters via `Pipeline::get()`.

```php
(new Builder())
    ->withAugmenters(function ($pipeline) {
        $pipeline->get(Augmenter\OperationIds::class)->setHash(true);
        $pipeline->get(Augmenter\PathFilter::class)->setTags(['/pets/', '/store/']);
    });
```

## Default Augmenters

### [TypeAliases](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/TypeAliases.php)

::: warning Deprecated
Since 6.15, removed in 8.0 - write the OpenAPI type; `TypeAliasesRector` rewrites it
:::

Translates the type names classic accepts in an explicit `type` into OpenAPI types.

Classic maps `int`, `bool`, `long`, `float`, `double`, `date` and the date-time class names
through {@see TypeMapper::NATIVE_TYPE_MAP}, so `type: 'long'` becomes `integer` with format
`int64`. The format is set only where none is given, and in a type list each name gets its
type alone, as in classic. Each translation logs a deprecation. `mixed` and `byte` are left
as they are, and the compiler reports them as unknown types.

Runs first, so every augmenter after it sees valid types, and a schema that `Inheritance`
copies is translated, and reported, once.

#### Config settings
- **typeAliases.enabled** : `bool` · default: `true`  
  No details available.

### [Inheritance](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/Inheritance.php)

Handle all scenarios related to PHP inheritance.

Delegates to:
- Inheritance\Schemas
- Inheritance\Operations

### [OperationTags](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/OperationTags.php)

Adds each tag declared on a method or a class to the operations declared there.

A tag on a method goes to that method's operations, and a tag on a class to every operation
whose class it is, the ones on its methods included. An operation's own `tags` come first,
then its method's, then its class's, each name once. A tag with no operations to go to, such
as one on a class holding only `Info`, is left a declaration.

An operation belongs to the class its reflector names. For one inherited into a child
controller that is the child, so it takes the child's class tags.

### [ImpliedSchemas](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/ImpliedSchemas.php)

Adds the schemas the document's types imply but nobody declared.

A property, parameter, request body or schema given a type expression, typed with a class that
has no schema, would lose its type, since only a component can be referenced. Where the class
can be described without guessing, it is added as if it carried `#[OA\Schema]`, and the
augmenters after this one name, fill and reference it as they would a declared schema.

Today that is a PHP enum, whose cases are the whole description: `Names` names it, `Enums` fills
its cases and `Types` references it. A backed enum's schema takes the backing type, so it lists
the backing values, which is what a backed enum serialises to. A bare `#[OA\Schema]` on the enum
lists the case names instead.

### [Names](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/Names.php)

Gives each component its identity: the key it is filed under, then the name it is written as.

The keys come first, from the names written by hand. A class declaring several components in one
bucket, one without a name and the others named, is described once as itself and once per name.
The one without a name keeps the class as its key, so a class-name `$ref` or a property typed
with the class reaches it. Each named one is keyed by the class and its name, and is reached by
name. Where none or several are without a name, the class still names several components. A
component declared on a method is keyed by its class where the class declares no component of
its own and no other on a method.

Then the names a component was not given by hand are inferred from its PHP reflector.
The name is the one the component namer gives, or none, which leaves the component inline.
`ComponentNamer\ShortName`, the default, names a component declared on a class after the class,
and a member of an `#[OA\Components]` holder after the member.

A parameter is named differently: its `name` is its identity in OpenAPI, so a parameter
component is named after it wherever it was declared, holder or not, and falls back to the
class name only when it has no name either.

### [Enums](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/Enums.php)

Expands PHP enums into schema enum values.

For schemas attached to a PHP enum, determines schema name, type, and enum values.
Also resolves UnitEnum instances and enum class-strings in any schema's or server
variable's enum array.

Rules for name vs. value:
- Unit enums (not backed): always use case names, type becomes "string"
- Backed enums without explicit schema type: use case names, type becomes "string"
- Backed enums with schema type matching backing type (int→"integer", string→"string"):
  use backing values, type preserved
- Backed enums with schema type NOT matching backing type: use case names

#### Config settings
- **enums.enumNames** : `string` · default: `null`  
  If set, stores enum case names in a vendor extension with this key (e.g. <code>x-enum-varnames</code>).

### [Shortcuts](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/Shortcuts.php)

Resolves shortcut attributes into the plain attributes they stand for.

A shortcut carries schema keywords on an attribute that holds a schema, so the common case
needs no nested `OA\Schema`. This augmenter moves those keywords to where the document has
them.

Handles:
* `OA\MediaType\Json` and `OA\MediaType\Xml`: their schema keywords move into the media
  type's `schema`;
* `OA\Schema\Items`: an array schema, whose item keywords move into a new `items` schema.

### [DefaultMediaType](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/DefaultMediaType.php)

Sets the media type of every `MediaType` that has none.

That is a bare `Schema` given as `content`, or a `MediaType` written without `mediaType`.
A media type that is set is left alone, so an explicit one is how a single response or
request body departs from the default.

#### Config settings
- **defaultMediaType.mediaType** : `string` · default: `application/json`  
  The media type given to content that names none.

### [SecurityRequirements](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/SecurityRequirements.php)

Drops security requirements written as a bare scheme name, and converts raw arrays.

Classic reads `security: ['bearerAuth']` as `bearerAuth` with no scopes. Spec takes a
`Security\Requirement` per entry, so a string is reported and dropped. An operation left with
no requirements falls back to the ones above it, rather than declaring itself public with an
empty list.

A raw array, `['bearerAuth' => []]` or `['bearerAuth']`, is reported and replaced by a
`Security\Requirement` naming the same schemes, so that later augmenters see one form only. The
array form is removed in 8.0, and {@see SecurityToRequirementRector} rewrites it.

Runs before `PathItems`, which clones path item requirements onto their operations.

### [PathItems](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/PathItems.php)

Resolves PathItem prefixes, copies metadata to operations, sets path-level output, and marks
path parameters required.

Composes path prefixes from the PathItems governing each operation's class, prepends them
to operation paths, adds tags, security and responses to each operation, and marks
PathItems that have spec-level output (parameters, summary, description, servers) with
their resolved path. A PathItem governing several paths is written once per path.

An operation keeps its own tags, security requirements and response codes, and gets the
PathItems' others beside them. Two security requirements match when they name the same
schemes. An operation with `security: []` gets no security.

Security requirements, responses and the per-path PathItems are deep copies, so a change
made through one operation or path stays there.

The ancestor walk and the prefix composition belong to `Specification\PathItemHierarchy`.

OpenAPI requires `required: true` on a parameter `in: path`. `OA\Parameter\Path` defaults to
it, and this gives a plain `OA\Parameter(in: 'path')` the same, whatever its PHP type or
default, the copies made for each path included. An explicit `required` is left
alone, and the compiler warns about one that is not `true`.

### [Types](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/Types.php)

Infers schema type, format, nullable, items, etc. from PHP type declarations and docblocks.

Fills these schemas from type information:
- each property, parameter and request body that `Specification\Walker::eachTypedAttribute()`
  lists, from its reflector's type;
- each schema given a type expression in code, from the expression;
- each component schema declared on a method, from the method's return type.

A type expression's qualifiers go on each reference to a class it names, except an enum's.

Before that, a schema with `properties` or `items` and no `type` is typed `object` or `array`,
whether it has a reflector or not.

### [Properties](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/Properties.php)

Infers an object schema's `required` list and its properties' `default` from the PHP declarations.

A property is required when its PHP type is not nullable and it has no default, the rule a
parameter follows, with the default counted too: a value exists when the field is left out. A
promoted constructor property counts by its parameter's default. A property with no PHP type
adds nothing to `required`. A property's own `required` replaces the rule for that property,
with or without a PHP member behind it. Where several properties share a name, a flag on any of
them replaces the rule, and flags that disagree leave the name out with a warning.

A default is taken where it is a value the document can hold: a scalar, an enum case or an array
of them. An enum case gives the value its schema lists: a backed case's value, a unit case's
name. `null` is not taken, since the nullable type already says it, and neither is a value the
schema's type does not admit. An empty array becomes an empty object where the schema admits
objects but not arrays.

What the attribute sets wins: an explicit `required` list is kept as written, and so is an
explicit `default`, `null` included. A property whose `required` contradicts an explicit list
gets a warning. Schemas converted from classic attributes and docblock annotations are left
alone.

A `'*'` in an explicit list stands for every property the schema has: those of the inline
schemas in its `allOf`, through their `allOf` in turn, then its own. A `$ref` in `allOf` adds
none. A property's own `required` decides for that property as it does elsewhere, so
`required: false` leaves it out. The other names in the list are kept beside them, and a
property whose `required: false` contradicts one gets a warning. Nothing is inferred for such a
schema: a nullable property or one with a default is required too. Where `'*'` finds no names,
the list is left out. A schema with a property named `*` keeps its list as written.

Runs after `Augmenter\Types`, which names each property and gives it the type its default is
checked against.

### [Refs](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/Refs.php)

Resolves FQCN-based $ref values to JSON Reference paths.

A $ref that looks like a FQCN is looked up by its `ComponentKey`, in the bucket the ref points
into, and rewritten into the proper #/components/... path. A `Schema\Ref` adds its qualifiers
to the key. A ref that is neither a known class nor a pointer to an existing component is
reported, and so is one whose key names more than one component, once per place it is written.
A ref to another document, such as a URL or a file, is left as it is.

### [Parameters](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/Parameters.php)

Gives a parameter that is only a `ref` the `name` and `in` of the component it points to.

OpenAPI tells two parameters apart by name and location. A `ref` parameter has neither of its
own, so without them it cannot be matched with an inline parameter describing the same thing,
and `Merge\Operations` keeps both. Filled here, after `Augmenter\Types` has named a parameter
from its PHP parameter and `Augmenter\Refs` has rewritten class name refs, every parameter
reaching the merge carries its identity. It has to run before `Augmenter\Merge`, which the
phases see to: this is `Resolve`, and the merge is `Reduce` and later.

Only unset fields are filled, and the output does not change: a parameter with a `ref` is
compiled to the reference alone.

### [Merge](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/Merge.php)

Reduces every root collection to one entry per key, through the registered mergers.

Two attributes can claim one key, such as two operations on the same path and method, or two
schemas named `Pet`. The merger that claims the type says what identifies it and what the
survivor is, and one entry per key reaches the compiler.

Only the root collections, because that is where the two come from different places (a scan,
a `withSpecification()` hook, the resolver, an inheritance clone), and something has to
decide between them. A collision *inside* one attribute is two entries the same author wrote
in one place. The compiler reports it and keeps its own last-write-wins.

Registered twice, and both are this class. The first run is the first pipe of the **reduce**
phase, which is the earliest point every identity exists: `Augmenter\PathItems` resolves an
operation's path and `Augmenter\Names` infers component names, both in **resolve**. It is also
before `Cleanup` and everything downstream that should see the survivor rather than both
attributes. The second is the last pipe of all, so what a late augmenter adds is reduced too.
It is a grouping over lists and costs nothing when there is nothing to do. An augmenter
registered after it runs after it, and `insert()` is how to land ahead.

### [PathFilter](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/PathFilter.php)

Filters operations by tag and/or path patterns.

With `tags` or `paths` set, only operations matching one of them are kept. Operations matching
`excludeTags` or `excludePaths` are then removed. If no lists are set, no filtering is performed.
All filter expressions must be valid regular expressions (with delimiters).

#### Config settings
- **pathFilter.tags** : `array` · default: `[]`  
  A list of regular expressions to match <code>tags</code> to include.
- **pathFilter.paths** : `array` · default: `[]`  
  A list of regular expressions to match <code>paths</code> to include.
- **pathFilter.excludeTags** : `array` · default: `[]`  
  A list of regular expressions to match <code>tags</code> to exclude, applied after the include lists.
- **pathFilter.excludePaths** : `array` · default: `[]`  
  A list of regular expressions to match <code>paths</code> to exclude, applied after the include lists.

### [Cleanup](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/Cleanup.php)

Removes unreferenced components from the specification.

Iterates multiple times to catch nested dependencies (a schema only
referenced by another unused schema should also be removed).

A component whose meta value under the configured `metaKey` is `false` is kept, referenced or
not, and so is what it references. Setting the value back to `true`
makes it a candidate for removal again.

Removal is reported once per run, as a notice with the count and the switch that turns it
off; the components themselves are listed at debug level. A response component named by a
status code is also reported on its own, as a warning, because it is a response that was
meant to nest into an operation.

A component the `Resolver` added, marked `true` under `Resolver::class` in its meta, was not
declared by anyone: the resolver asked for it ahead of knowing whether the document would use it.
It counts as referenced only when something else reaches it, directly or through other such
components, so two that reference only each other go too, and so does one that references
itself. One that is not reached is removed even with removal disabled, and listed at debug
level only. Marked `false` under `metaKey`, it is kept like any other.

#### Config settings
- **cleanup.enabled** : `bool` · default: `true`  
  Enables/disables removal of unreferenced components.
- **cleanup.metaKey** : `string` · default: `OpenApi\Augmenter\Cleanup`  
  The meta key that keeps a component: one whose meta value under it is <code>false</code> is not removed.

### [MediaTypes](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/MediaTypes.php)

Promotes property encodings to their media type.

Adds the `OA\Encoding` of each `OA\Property\Encoded` property to the media type whose schema
holds the property, named after the property where it names none itself.

### [Docblocks](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/Docblocks.php)

Fills summary, description, and deprecated from PHP docblock comments.

Walks all attributes in the specification that have summary/description
properties and populates them from the reflector's docblock when not
explicitly set.

### [OperationIds](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/OperationIds.php)

Expands the placeholders in an explicit operationId, and generates one where none is set.

In an explicit id, `{method}` is replaced by the operation's method, as stored, in lowercase. Any
other `{...}` is left as written. The template is the author's, so it is expanded even where
generated ids are turned off.

A generated id is derived from method, path and the declaring method, function or class. An
operation with no reflector is identified by method and path alone, and so is one reflecting
an anonymous function. From PHP 8.4 on its name holds the file and line it is declared at,
which differ between checkouts and change with every edit above it.

#### Config settings
- **operationIds.hash** : `bool` · default: `true`  
  If set to <code>true</code> generate ids (md5) instead of clear text operation ids.
- **operationIds.generate** : `bool` · default: `true`  
  If set to <code>false</code> operations without an explicit id get none. Placeholders in an explicit id are still expanded.

### [Tags](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/Tags.php)

Ensures all tags used on operations exist in the global tags list.

Adds missing Tag objects for any tag name referenced by operations.
Removes unused declared tags unless whitelisted.

#### Config settings
- **tags.whitelist** : `array` · default: `[]`  
  Whitelist tags to keep even if not used. Use '*' to keep all.
- **tags.withDescription** : `bool` · default: `true`  
  Enables/disables generation of default tag descriptions.

### [EnumDescriptions](https://github.com/zircote/swagger-php/tree/master/src/Augmenter/EnumDescriptions.php)

Generates a description for enum-based properties.

#### Config settings
- **enumDescriptions.enabled** : `bool` · default: `false`  
  Enables/disables generation of descriptions for enum based properties.
