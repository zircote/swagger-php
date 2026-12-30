# Migrating to v7

## Overview

`v7` makes hybrid the default mode and deprecates classic. The main changes are:

* Hybrid is the default mode, and spec and hybrid are no longer beta
* The default output version is OpenAPI 3.1.0
* Classic attributes, annotations and the classic pipeline are deprecated, and removed in 8.0
* `nikic/php-parser` 4.x is no longer supported, and the Symfony components need 5.4, or 6.4 or later
* The elements deprecated for 7.0 have been removed (see below)

For most installations upgrading does not require any code changes.

## Classic, hybrid and spec

`swagger-php` has two sets of attributes, each with its own pipeline:

* **Classic**: `OpenApi\Attributes` and docblock annotations, the original way to document an API.
  The `Generator` scans them and runs its processors over the result.
* **Spec**: `OpenApi\Spec` attributes, added in 6.5.0. They are typed objects that can also be
  built by hand. An augmenter pipeline fills in what can be inferred, and a compiler writes the
  chosen OpenAPI version.

**Hybrid** sits between the two. It scans classic attributes and annotations and hands them to the
spec pipeline. It also builds spec attributes, so both can be mixed in one codebase while migrating.

|              | v6      | v7         | v8                                |
|--------------|---------|------------|-----------------------------------|
| Default mode | classic | hybrid     | spec                              |
| Classic      | stable  | deprecated | removed                           |
| Hybrid       | beta    | deprecated | removed                           |
| Spec         | beta    | stable     | stable, moved to `OpenApi\Attributes` |

[Processing Modes](/guide/modes) compares the modes in detail, and
[Why spec attributes?](/guide/why-spec) explains the reasons for the change.

## The default mode

Without a mode set, the document is built in hybrid mode. Hybrid scans the same classic attributes and
docblock annotations as classic, so for most projects the document stays the same. The known differences:

* **The OpenAPI version.** Hybrid generates OpenAPI 3.1.0 where classic generated 3.0.0. To keep
  3.0.0, set the version: `Builder::setVersion('3.0.0')`, or `--version 3.0.0` on the command line.
* **Unreferenced components.** Components that no path references are removed. That includes
  parameters and responses, and a schema kept only for client code generation. Set `cleanup.enabled`
  to `false` to keep them, see [Behavioral differences](/guide/modes#behavioral-differences).
* **Class docblocks.** A class docblock becomes the description of each schema declared on the
  class that has none of its own. Where a schema listed its properties inline, classic gave the
  docblock to the first of those properties instead, if that one had no description.
* **Properties beside `allOf`.** On a nested property, `properties` declared beside `allOf` stay
  beside it. Classic moved them into an `allOf` entry of their own. Both say the same.
* **Configuration keys.** `-c` takes augmenter keys rather than processor keys, apart from
  `generator.*`. `openapi -D src` lists them.

Hybrid also logs warnings where classic logged nothing. Most of them are classic type names such as
`bool` or `datetime`, which hybrid still translates, with a warning, until 8.0.
`TypeAliasesRector` rewrites them to the OpenAPI types.

Compare the document with one built in classic mode before relying on it. A difference not listed
here is worth an [issue](https://github.com/zircote/swagger-php/issues).

Custom processors run in hybrid mode only [over the annotation instances as scanned](/guide/extension-points#the-classic-escape-hatch).
A project that depends on them can stay on classic with `Builder::setMode(Mode::CLASSIC)`, or
`--mode classic`, while the processors are rewritten as augmenters.

## Deprecations

Everything below still works in v7 and is removed in 8.0.

| Deprecated | Replacement |
|---|---|
| `OpenApi\Attributes` and docblock annotations | `OpenApi\Spec` attributes. The [Rector set](/guide/migrating-to-spec) rewrites attributes. |
| Processors, `Builder::withGenerator()` | An [augmenter](/guide/extension-points#augmenters), registered with `Builder::withAugmenters()` |
| CLI `--add-processor` (`-a`) and `--remove-processor` (`-r`) | `Builder::withAugmenters()` |
| `Generator`, `Analysis`, `Context` and the analysers | `Builder` |
| `ComposerAutoloaderScanner` | `Builder::addSource()`, with paths or `\ReflectionClass` instances |
| `TypeResolverInterface`, `TypeInfoTypeResolver` | The augmenter pipeline infers types. A custom rule is an augmenter. |
| `DefaultLogger` | Any PSR-3 logger, passed to the `Builder` constructor |
| `Builder::setMode()`, `Mode`, CLI `--mode` | Leave them out. Hybrid is the default, and builds spec attributes as spec mode does. |
| `HybridBridge` | Nothing. It goes with classic. |
| `Result::openApi()` | `Result::specification()` |
| `Serializer` | No replacement yet |
| Raw security arrays on spec attributes, `['bearerAuth' => []]` | `Security\Requirement`. `SecurityToRequirementRector` rewrites them. |
| `ComponentIndex::buildRefMap()` | `ComponentIndex::findByKey()`, which takes the bucket the use means |
| `OpenApi31Compiler::refString()` | `RefInterface::getRefValue()`, on the attribute that holds the `ref` |
| `ResolverInterface`, reported at runtime for each resolver implementing it alone | `KeyResolverInterface`. `KeyResolverTrait` supplies `resolve()`, so only `resolveKey()` needs writing. |
| `Builder::setLogger()` | The `Builder` constructor, `new Builder($logger)` |
| `AttributeFactory::getTokenScanner()` | `AttributeFactory::getSourceInspector()` |
| `TokenScanner` | `SourceInspector`, the `AttributeFactory` default |
| `x` on `Security\Requirement` | Nothing. A Security Requirement Object cannot carry extensions, so it is left out with a warning. |
| `TypeResolver::describe()` | `Loggers\Label::of()`, or the reflector passed in a message's context |

The [Classic Attribute](/reference/attributes), [Docblock Annotation](/reference/annotations) and
[Processor](/reference/processors) references mark each deprecated class.

## Changed output in 7.1

A class used to stand for whichever of its components was indexed last, in any bucket, without a
warning. Three cases change:

- **A class with more than one component in a bucket.** A `$ref` given as the class, or a
  property typed with it, now resolves to none of them and logs a warning.
  [Describing a class more than once](/guide/extension-points#describing-a-class-more-than-once)
  has the ways to pick one.
- **A class with a schema and a component in another bucket.** A property typed with the class
  references the schema. It used to reference the other component, a response for example,
  which is not valid in a schema.
- **A request body declared on a parameter whose class has no request body component.** It is
  left empty and logs a warning. It used to reference the class's schema, which is not valid for
  a request body.

## Changed output in 7.2

A component whose key has qualifiers, and no explicit name, is named after its key:
`Author-groups.summary` rather than `Author`. It used to take its class's name and clash with the
plain component, and the document kept only one of them.
[Describing a class more than once](/guide/extension-points#describing-a-class-more-than-once)
has the scheme.

A component schema declared on a method no longer takes its description and `deprecated` from the
method's docblock. A schema declared on a class still takes them from the class docblock.

Parameters, response headers and inline schemas that describe a property take its docblock's
description, `@example` and `@deprecated`, as the property's own schema already did.
[Summary and description](/guide/augmentation#summary-and-description) has the details.

`Spec\Header::$description` defaults to `Undefined::UNDEFINED` rather than `null`, so a description
can be inferred for it. Code checking for the default with `=== null` uses `Undefined::isDefault()`
instead.

A type resolver set on `Types` with `setTypeResolver()` is replaced when the build runs, by the
one every augmenter reading PHP types shares. Set it with `Builder::setTypeResolver()` instead.

## Changed output in 7.3

`Result::isValid()`, `log()`, `warnings()` and `errors()` include what the source scan, the
resolvers and skipped classes log. An error a resolver logs now makes `isValid()` false, as it
already made the CLI exit with an error.

## Changed in 7.3

`Builder::$logger` holds, and `Builder::getLogger()` returns, a `CollectingLogger` that forwards
to the logger the builder is given. A subclass assigning its own logger to `$logger` wraps it
first, `new CollectingLogger($logger)`. A subclass overriding `getLogger()` declares
`CollectingLogger` as its return type.

## Changed output in 7.4

A public property with neither a property nor a schema attribute no longer puts its class in
`components`. With `cleanup.enabled` off, such a class used to show there, unreferenced. Where
nothing else adds the class, an operation parameter, a getter or a docblock type such as
`list<Part>` typed with it used to reference that component. Now that type is left out, with a
warning. Add the class as a source, or document the property.

In classic mode, a docblock `@example` takes the schema's type: `@example 1` on an `int` property
writes `1` rather than `"1"`. A value that does not match the type, or any example on a schema that
allows a string, stays as written. `#[OA\Examples(value: false)]` writes `false` rather than `0`,
and a float stays a number.

## Changed in 7.4

`Resolver::getTypedReflectors()` is replaced by `getPropertyTypes()`, which takes the schema rather
than its class, and the attribute factory that reads its traits. A subclass overriding it
overrides `getPropertyTypes()` instead. `findUnresolved()` and `collectFromReflectors()` take the
attribute factory too.

## Changed output in 7.5

Spec and hybrid log an `error`, rather than a `warning`, where the document is invalid or something
declared is lost. Such a build makes `isValid()` false, and the CLI exits with 1:

* the document is invalid: `paths`, or all of `paths`, `webhooks` and `components`, missing; a
  license with both `url` and `identifier`; a duplicate `operationId`; a path parameter that is
  not required; an invalid response key or schema type; a missing key field; a tag whose parent
  does not exist; in 3.0, an array without `items`; a reference that resolves to nothing, or to
  several components;
* something declared is lost: a class or member skipped; a `\Reflector` source that is not a
  class; a component declared on a member, or declared twice; a media type declared twice;
  attributes on a constructor; an `operationId` on an operation with several methods; a security
  requirement given as a bare scheme name; a request body or type whose class has no schema, or
  several; an operation without a method;
* in 3.0, `prefixItems`, `unevaluatedProperties`, `unevaluatedItems` and `if`/`then`/`else`, which
  are kept and make the document invalid;
* an unknown config option or key.

Classic type aliases and the array form of a security requirement log a `notice`. A merge
collision stays a `warning`, and so does what a version leaves out because it cannot express it,
such as webhooks in 3.0. Plugins in classic mode stay a `warning` too: classic builds what it did
without them.

The messages themselves are reworded in spec and hybrid, so they start with what they are about
and end with where it was declared. `Ref: dangling reference '#/components/schemas/Pet' — no such
component` now reads `Reference "#/components/schemas/Pet" points to no component`, and
`Skipping unknown Foo` reads `Class "Foo" not found, skipped`. A test matching log lines in full
needs updating. Classic's messages are unchanged. [Writing messages](/dev/messages) has the form
and the rules the levels follow.

## Changed output in 7.6

In classic and hybrid mode, a trait imported through a grouped `use`, such as
`use App\Model\{HasTimestamps, SoftDeletes};`, is resolved. A class using such a trait now gets
the trait's properties. Before, they were missing, with an `Unexpected @OA\Property()` warning.

Spec and hybrid run the validation checks in one pass over the document, so messages from
different checks come out mixed, rather than one check after the other. Each check's own messages
keep their order. A test matching the full list of messages in order needs updating.

## Changed in 7.6

`AttributeFactory` takes any `SourceInspectorInterface` where it took a `TokenScanner`, and asks it
which members and traits are a class's own. The default is `SourceInspector`, which answers from
reflection and finds a file's classes from its tokens, so a spec build parses no PHP. `TokenScanner`
implements the interface too, and classic analysis keeps using it. Passing `new TokenScanner()` to
the `AttributeFactory` gets the parser back until 8.0, though `TokenScanner` itself is deprecated.

A subclass reading `$tokenScanner` gets the interface: it calls `declares()`, `directTraits()` and
`classesIn()` rather than `detailsFor()` and `scanFile()`. With the default `SourceInspector`, a call
to `detailsFor()` or `scanFile()` there fails with an undefined method error.

`SourceInspector` and `TokenScanner` answer `declares()` differently in two cases:

* **A class declared in `eval()`'d code** has no file to parse. `TokenScanner` treats all its
  members as its own and finds no traits. `SourceInspector` tells the trait members apart, except
  a property or constant the class repeats word for word from a trait, which it counts as the
  trait's.
* **A property promoted by a trait's constructor** is not declared by the trait for
  `TokenScanner`, which only reads promoted properties in classes. `SourceInspector` says it is.
  The generated spec is the same either way, since `AttributeFactory` reads promoted properties
  through the constructor's parameters and does not ask about them.

`Parameter`, `RequestBody`, `Response`, `Header`, `Link` and `Security\Scheme` take a `summary`,
written beside a `$ref` from OpenAPI 3.1 on. A subclass declaring its own `$summary` property needs
it as `public ?string $summary`. Any other type or visibility is a fatal error.

## Changed output in 7.7

Spec and hybrid report every property the target OpenAPI version leaves out. Before, most were left
out without a message:

* 3.0 and 3.1 warn about a tag's `summary`, `parent` and `kind`, for example
  `Tag "pets" uses summary, not supported in OpenAPI 3.1, omitted`.
* 3.0 also warns about an info `summary`, and about the schema keywords it has no place for:
  `contains`, `minContains`, `maxContains`, `patternProperties`, `propertyNames`,
  `dependentRequired`, `dependentSchemas` and `contentSchema`.

Two existing warnings read like the others now. A license `identifier` at 3.0 gives
`License uses identifier, not supported in OpenAPI 3.0, omitted; use url instead`, and media type
components at 3.0 or 3.1 give `Components uses mediaTypes, not supported in OpenAPI 3.1, omitted`.
A test matching either message needs updating.

Extensions set with `x` on `#[OA\Components]` are written on the document's `components`, and those
on a property on that property's schema. Before, both were left out without a warning. `x` on a
`Security\Requirement` is still left out, now with a warning.

## Changed in 7.7

A compiler subclass leaves a property out by listing it in `UNSUPPORTED_PROPERTIES`. `filter()` then
drops it, and the compiler warns about it. The 3.0 compiler's own `compileInfo()` and
`compileLicense()`, and the 3.2 compiler's own `compileTag()`, are gone, since the lists do what they
did. A subclass calling one of them through `parent::` gets the same result as before.

## Changed output in 7.8

In spec, a 3.2 document writes an inline response's `summary`. Before, it was left out with a
warning.

In spec, a 3.2 document writes an operation with a method such as `COPY` to `additionalOperations`.
Before, it was left out with a warning.

In spec and hybrid, 3.0 and 3.1 leave out `style: cookie` with a warning. Before, it was written,
and the document was invalid.

## Changed output in 7.9

A union of integer ranges, such as `int<1, 5>|int<10, 20>`, becomes an `anyOf` with one integer
schema per range. Before, any union of two ranges was described as `non-zero-int`, which accepts
every integer but 0. `negative-int|positive-int` is still `non-zero-int`.

A docblock string pseudo-type that rules out the empty string, such as `non-empty-string` or
`non-falsy-string`, sets `minLength: 1`. Before, it was a plain `string`.

In spec and hybrid, `items` or `additionalProperties` given on an attribute without a type take the
type from the docblock, as classic does. Before, `@var list<positive-int>` with
`items: new OA\Schema()` came out as `items: {}`.

In spec and hybrid, a 3.0 warning about a schema nested in a property's or parameter's schema, such
as its `items`, ends with the location of that property or parameter. Before, it had no location.

## Changed in 7.9

`Property` takes a `required` flag. A subclass declaring its own `$required` property needs it as
`public ?bool $required`. Any other type or visibility is a fatal error.

`Undefined`, `ComponentKey`, `JsonPointer`, `SourceLocation`, `SecurityRequirement`,
`ServerVariableEnum` and `Schema\AdditionalProperties` are no longer `final`, and the `private`
members in `src` are `protected`. A protected method is not a fixed API: its signature can change
without a deprecation.

## Changed output in 7.10

In hybrid, `callbacks:` on a classic `Components` is written to `components.callbacks`. Before, it
was left out without a message, and a `$ref` to one of its callbacks pointed at nothing.

A document passed to `Builder::withDocument()` keeps its `components.callbacks`. Before, they were
reported as unsupported and left out.

In spec and hybrid, a 3.2 document leaves out a tag's `parent` that names no tag of the document
whenever it is compiled. Before, it was left out only when `validate()` ran first.

In spec and hybrid, an encoding without a name is an error,
`Encoding is missing the key field encoding, omitted`, wherever its media type sits. Before, one in
the content of an operation's request body, response or parameter, or of a request body, response
or parameter component, was left out without a message. Errors make `Result::isValid()` return
`false`, and the CLI exits with an error.

In spec and hybrid, a 3.0 document reports `prefixItems`, `unevaluatedItems`,
`unevaluatedProperties`, `if`, `then` and `else` as warnings, one per keyword:
`uses prefixItems, not supported in OpenAPI 3.0, omitted`. Before, each was an error, and `if`,
`then` and `else` were reported together. The document does not change, since none of them was
written before either.

In spec and hybrid, a message about a schema, encoding, header, link or example nested in another
attribute ends with the location of the nearest attribute holding it. Before, it ended with
`in unknown`.

## Changed in 7.10

A spec `Components` list holding anything other than spec attributes throws an `OpenApiException`
naming the list. A classic `callbacks:` migrated as it is does this. See
[What it leaves for you](/guide/migrating-to-spec#what-it-leaves-for-you).

`OpenApi32Compiler::validate()` no longer sets a tag's unknown `parent` to `null`. The compiler
leaves it out of the document instead, and the `Tag` keeps it.

`Augmenter\MediaTypes` no longer keys a media type's `encoding` list by name. The compiler does.

## Changed output in 7.11

In spec and hybrid, the message for a union member typed with a class that matches no schema, or
several, such as `Money` in `int|Money`, ends in `omitted with the rest of its union`. Before, it
ended in `omitted`, though the whole union was left out, `int` with it.

In spec and hybrid, a class declaring several schemas, exactly one of them without a name, is
referenced as that one: a class-name `ref` and a property typed with the class point at it. Before,
the reference was reported as ambiguous and pointed at nothing.

In spec and hybrid, these messages end with the location of the nearest attribute holding a nested
one, as the other nested messages do since 7.10: an unknown schema type, a property without a name,
an `Example` object in a schema's `examples`, a path parameter that is not required, and in 3.2 an
example with conflicting values. Before, they ended with `in unknown`. A schema message that names
the property or parameter holding the schema, such as an array without `items`, also goes on to the
nearest attribute with a location where that member has none.

In spec and hybrid, the notice for a classic type alias such as `type: 'float'` names the nearest
attribute with a location when the schema is nested more than one level deep, or is held by an
attribute without one. Before, it ended with `in unknown`.

A keyword beside `$ref` that has the same value in the referenced component, such as `type:
'object'` next to a reference to an object schema, is dropped without a warning, since nothing is
lost. One that differs still warns.

A `$ref` to another document, such as a URL or a file (`common.yaml#/components/schemas/Pet`), is
no longer looked up as a class name and reported as matching no component. It is written as given,
as before.

A reference that matches no component, names several, or points to no component is reported once
for each place it is written, with that place's location. The location goes before any hint, as in
`Reference "App\Models\Station" matches no component in App\Http\StationController::index() in …`.
Before, each reference was reported once, without a location.

A docblock type naming a class that is a collection, one implementing `ArrayAccess` or
`Traversable` such as a Laravel resource, references the class's schema where it has one. Before, it
was written as an array of anything, and a list of such a class as an array of arrays, in classic
too. A collection class without a schema stays an array of anything, and one with type parameters,
such as `Collection<int, User>`, is mapped as before. A request body parameter typed with such a
class in its docblock, a Laravel `FormRequest` among them, now names the class as one with the
native type does, and is reported where the class is no request body.

## Changed in 7.11

`Augmenter\ComponentKeys` is a new default augmenter, between `ImpliedSchemas` and `Names`. A
`Builder` subclass returning its own list from `getDefaultAugmenters()` adds it there. Without it,
a class declaring several schemas is reported as ambiguous, as before.

`RefInterface::getRefKey()` returns `null` for a ref to another document, such as a URL or a file,
as it does for a JSON pointer. A class implementing the interface without `RefTrait` does the same,
or its ref is looked up as a class name and reported as matching no component.

`OpenApi31Compiler::validateSchemaType()` takes the schemas' owners as a second argument, and
`collectLocatedHolders()` is replaced by `Specification\LocatedHolders`, which
`Augmenter\TypeAliases::$holders` now holds too. A subclass overriding `validateSchemaType()`
adds the argument.

## Changed output in 7.12

In spec and hybrid, spec attributes on a protected or private method are read, as on a public one
and as classic reads them. Before, they were left out without a message.

In spec and hybrid, an operation with `security: []` below a `PathItem` with `security` has no
security. Before, it got the `PathItem`'s requirements, as an operation without `security` does.

In spec and hybrid, an operation below a `PathItem` with `security` gets each of the `PathItem`'s
requirements unless it has one naming the same schemes. Before, a `PathItem` requirement was dropped
without a message where both used `schemes:`, one for the same scheme was added beside the
operation's where only one of them did, an array on the operation raised a PHP warning, and an array
on the `PathItem` stopped the build with an error.

In spec and hybrid, a security scheme named only by a requirement written as an array is kept.
Before, cleanup removed it as unreferenced, and the requirement named a scheme the document did not
define.

In hybrid, the root fields of a document passed to `Builder::withDocument()` are used only where
the classic attributes have none, as with spec attributes. Before, a classic `Server` was written
beside the document's servers. With a classic `OpenApi`, the document's `externalDocs` was used
instead of the attribute's, and its `security` and extensions were lost.

A document's `info`, `servers`, `security`, `externalDocs` and extensions are now added after every
`withSpecification()` hook, so a hook does not see them. `Builder::addDocument()` adds a document's
paths, components and tags only, and the new `addDocumentRoot()` its root fields. A subclass that
calls `addDocument()` itself needs to call `addDocumentRoot()` as well, and to add the document to
`$documents`, which places its entries among those of the other documents.

Where two documents describe the same thing, the later one wins. Before, the first one did.

In spec and hybrid, a component schema declared on a method takes its type from the method's return
type, and a class whose only component is declared on a method is referenced by it. Before, the
schema was empty and the class matched no schema.

In spec and hybrid, an array shape fills in the properties a schema declares and adds the shape's
others. Before, a schema that declared any properties took nothing from the shape.

In spec and hybrid, a class without `OA\Schema` whose members carry spec attributes is a schema
component where something references it. Before, the member attributes were left out, and the
reference matched no component. A referenced parent class becomes a component too, so a schema
extending it is written as `allOf` with a reference to the parent, where before the parent's
properties were inlined. In spec, a warning names each member attribute of such a class that
nothing references, extends or implements; before, it was left out without a message.

Where two schemas have the same name and only one of them is declared on its class, the declared
one is kept, whichever came first. Before, the last one was.

## Changed in 7.12

`Builder::withPlugins()` passes settings that are a list, or a mix of list entries and named ones,
on to the plugin. Before, it logged `has settings that are not keyed by name` and skipped the
plugin. A plugin that takes no list now reports one itself, usually by throwing from
`configure()`, which stops `withPlugins()`.

`PluginInterface::configure()` documents `$config` as `array<array-key, mixed>`. An implementation
that documents `array<string, mixed>` passes PHPStan's default rules; with
`reportMaybesInMethodSignatures` enabled, as phpstan-strict-rules does, the narrower type is
reported.

## Changed output in 7.13

In spec and hybrid, messages name an attribute as it is written in code, such as
`OA\Schema(component: "Pet")` or `OA\Operation\Get(path: "/pets")`, and a PHP member as
`Method App\PetController::list()`. Before, they named a kind and a key, such as `Schema "Pet"`, and
the form varied between messages. A suggested fix now comes before the location, and a message
about an attribute built in code no longer ends in `in unknown`.

A logger passed to the builder receives each message with its placeholders filled in, and the
context it was built from as text. The location is under `at` and a suggested fix under `hint`.
Before, the context was empty.

These messages are also reworded:

- `Path parameter "id" must be required` reads `… sets required to false, but a path parameter is
  always required; remove it`, or `… is a path parameter, which must be required; set required to
  true` where `required` is not set.
- `Source "X::y" is a ReflectionMethod, only ReflectionClass sources are read` reads
  `Method X::y() is given as a source, only ReflectionClass sources are read`.
- The debug message for each component removed by cleanup names it by its attribute, such as
  `OA\Schema(component: "Pet")`, rather than by its reference, `#/components/schemas/Pet`.
- `Querystring parameter "q" must have content` and `… must not use …` read `… is a querystring
  parameter without content` and `… is a querystring parameter and must not use …`.
- `Method "copy" is not supported in OpenAPI 3.1, omitted` reads `<operation> uses method "copy",
  not supported in OpenAPI 3.1, omitted`. `Request body is not supported for method "get"` reads
  `<operation> has a request body, not supported for method "get"`.
- In 3.0, `Parameter summary beside $ref "…" is not supported` reads `… sets summary beside
  $ref "…", not supported`.
- `License url and identifier are mutually exclusive` reads `… sets url and identifier, which are
  mutually exclusive`.
- `Type "…" in <member> matches no schema` and `Request body "…" in <member> matches …` name the
  member as the location, at the end.

## Changed in 7.13

The protected methods that built message text are removed, since messages now pass their subject
and location as context:

- `Compiler\OpenApi31Compiler::subject()`, `schemaLabel()`, `nestedLocation()`,
  `attributeLocation()` and `schemaLocation()`. `located()` returns the attribute a message is
  located at instead. `summariesWithoutRef()` returns the attributes rather than their names.
- `Merge\Concerns\IdentityTrait::label()`. `collision()` returns the message and its context
  rather than a string.
- `Augmenter\Cleanup::reportRemoved()` and `reportStatusCodeKey()`,
  `Augmenter\Properties::reportDisagreement()`, `Augmenter\Types::logUnmatchedClass()`, and
  `Utils\AttributeFactory::memberLabel()` and `reportConstructorAttributes()`.

`Augmenter\Cleanup::$removed` holds the removed attributes rather than their references. It is
cleared at the start of a run and again once they are reported.

`Spec\AbstractAttribute` has a new public method, `keyFields()`. A subclass that declares a method
of that name needs the same signature.

## Changed output in 7.14

A class that only a property's docblock names is now found without being a source of the build.
For `/** @var list<Customer> */` on a documented property, a build seeded from a controller's
reflector gains the `Customer` component its schemas reference. The same goes for a class in an
array shape or a union, at any depth, and for a property whose schema sets `items` or `properties`
without a type.

A component the resolver adds that nothing references is removed again, even with
`cleanup.enabled` set to `false`. That includes two such components that reference only each
other, and one that references itself. It is listed at debug level, and not counted in the notice. Mark
it with `setMeta(Cleanup::class, false)` to keep it.

An enum in an array shape, such as `array{status: Status}`, gets a schema of its own, as an enum
anywhere else does. It was left out before.

The members of a union property, such as `Zebra|Apple`, are added as components in the order of
the union's `oneOf`, which is sorted, rather than in the order they are declared.

In spec and hybrid, a path item takes in its ancestors' parameters with each `ref` parameter
matched by its component's name and location. Before, a path item with a `ref` parameter of its
own left out every `ref` parameter of its ancestors, and a `ref` parameter to the same name and
location as an ancestor's inline one kept both.

A message logged again in one build, at the same level and with the same text, is logged once.
The text ends in its location, so the repeat said nothing new. This covers a mistake in a parent
controller or schema that each child reads again.

## Changed in 7.14

`Augmenter\PathItems::parameterKey()` is removed. `mergeAncestorParameters()` takes the
`ComponentIndex` as a third argument and matches parameters with `ComponentIndex::parameterKey()`.

Three augmenters are merged into the one next to them that covers the same part of the document:

- `Augmenter\ComponentKeys` into `Augmenter\Names`, which keys components before it names them.
- `Augmenter\OperationIdTemplates` into `Augmenter\OperationIds`, which expands an explicit id's
  placeholders before it generates the missing ones.
- `Augmenter\PathParameters` into `Augmenter\PathItems`, which marks path parameters required
  after it resolves the path items.

The default pipeline generates the same document. The three old classes are deprecated, report a
deprecation when created, and are removed in 8.0. Each still does only its own part, so a pipeline
built by hand that lists one keeps working.

A pipeline built by hand that lists `Names` without `ComponentKeys`, or `PathItems` without
`PathParameters`, now gets both parts: components are keyed, and path parameters are marked
required.

The old classes are no longer in the default pipeline. There, `Pipeline::get()` with one of them
returns `null`, `insert()` next to one throws, and `remove()` does nothing. Use the class it was
merged into.

Replacing `Names`, `OperationIds` or `PathItems` with a pipe of your own, or overriding its
`__invoke()`, now replaces both parts.

Removing `OperationIds` from the pipeline now stops `{method}` in an explicit id from being
expanded too. To turn generated ids off and keep the templates, set `generate` to `false` instead:
`-c operationIds.generate=false` on the command line, or `setGenerate(false)` on the augmenter.

In `Resolver`, `getPropertyTypes()` is renamed to `getPropertyReflectors()` and returns the
reflectors rather than their native types, and `extractNamedTypes()` is removed. An override of
`getPropertyTypes()` is no longer called. `Resolver` implements `TypeResolverAwareInterface`, and
the builder hands it its type resolver. `isUntyped()` is true for more schemas: only a `ref`, or a
type, `oneOf`, `allOf` or `anyOf` the author wrote out, makes it false. A subclass that declares
`setTypeResolver()`, `getTypeResolver()`, `setLogger()`, `classesOf()` or `components()`, or a
`$typeResolver` or `$classesByReflector` property, needs the signature and type `Resolver` gives
them.

`Resolver::resolve()` marks each component it adds with `true` under `Resolver::class` in its meta.

`Specification\Walker` has two new public methods, `eachRefOutside()` and `eachRefIn()`, and two
new protected ones, `walkSpecification()` and `refVisitor()`. A subclass that declares a method of
one of those names needs the same signature.

`Specification\ComponentName` has a new public method, `bucketOf()`. A subclass that declares a
method of that name needs the same signature.

`Type\SchemaType` has a new public method, `nested()`. A subclass that declares a method of that
name needs the same signature.

`CompilerInterface::validate()` on the built-in compilers returns the messages of that call only.
Before, a compiler used for more than one document returned the messages of every earlier call too.

`Utils\Pipeline::normaliseConfig()` is removed. `configure()` reads its config with the new
`Utils\Config::normalise()`, so an override of `normaliseConfig()` is no longer called.

`Type\TypeResolver` reads docblocks with a `Utils\DocBlockParser`, held in `$docBlockParser`. Its
`$docblockLexer` and `$docblockParser` properties and its `parseDocComment()` method are removed.

`Utils\ClassReflector` has three new public static methods, `classOf()`, `promotedProperty()` and
`promotedParameter()`. A subclass that declares a method of one of those names needs the same
signature.

## Changed output in 7.14.1

A config option written as `pipe.option=value` whose value contains `=`, such as a `pathFilter`
pattern with a lookahead, `-c 'pathFilter.paths[]=/(?=v1)/'`, takes effect. Before, it was
dropped. Spec and hybrid logged `Config key "0" matches no pipe in this pipeline, ignored`, and
classic logged nothing.

The warning for a docblock type that cannot be resolved names the member first, in every mode.
`Unsupported docblock type "Foo" on App\Pet::$name` is now
`Property App\Pet::$name has an unsupported docblock type "Foo", ignored in App\Pet::$name in
src/Pet.php`. A logger given to
`Type\TypeResolver::setLogger()` directly gets this text too, with the context already rendered.

## Changed in 7.15

`Specification\ComponentKey` takes a list of type arguments as an optional third constructor
argument, and has them in a new property, `typeArguments`. A key with type arguments is not plain.
`ComponentKey::fromRef()` returns `null` for a ref containing `<`, `>`, `{` or `}`.

`Resolver\Generics` is new and not in the default resolver chain; see
[Generic classes](./extension-points#generic-classes). Without it, a use of a generic class
references the plain class, as before.

`Type\TypeResolver::resolve()` and `getDocblockType()` take the key of the component a member is
read in as an optional second argument, and `templatesOf()` is new. `Type\SchemaType` has a new
public property, `typeArguments`. A subclass that declares any of these needs the signature and
type they now have.

`Resolver::classesOf()` is renamed `keysOf()`, and its `$classesByReflector` property
`$keysByReflector`. A subclass that overrides either needs the new name.

New protected members a subclass could clash with:

- `Type\TypeResolver`: `bindings()`, `readDocblockType()`, `plainType()`, `hasTemplate()`, and
  the properties `$reported`, `$templates` and `$sourceInspector`
- `Augmenter\Types`: `copyRef()`, and the property `$owners`
- `ComponentNamer\ShortName`: `typeArguments()` and `typeArgumentName()`

A subclass that declares one of them needs the signature and type given here.

`Type\TypeResolver::describe()` is deprecated, to be removed in 8.0. `Loggers\Label::of()` names a
member the same way a message does.

`radebatz/type-info-extras` is now required at `^1.1`.

## Changed in 7.16

`Specification\ComponentKey::$typeArguments` and `Type\SchemaType::$typeArguments` hold each type
argument as a string with its names resolved, such as `App\Customer` or `list<int>`, in place of
a `symfony/type-info` `Type`. Code that reads either property gets strings, and that includes a
key resolver or component namer of your own. `ComponentKey` takes strings. A `Type` is still
accepted and converted to its string, but it is deprecated, to be removed in 8.0.

`Type\TypeResolver::plainType()` is removed. `typeString()` now writes a type argument with
symfony/type-info's own types only. A subclass that overrides `plainType()` overrides
`typeString()` instead.

`Type\TypeResolver::resolveProperty()` is new and resolves the type of the member behind a property
attribute. In `Resolver`, `getPropertyReflectors()` is renamed `getTypedProperties()` and returns
the property attributes rather than their reflectors. `Augmenter\Types::augmentTypedProperty()`
takes the property alone. A subclass that overrides either needs the new name and signature.

`Contracts\TypeExpressionInterface` is new, and `Spec\Property` and `Spec\Schema` implement it.
A property or schema built in code takes its type from `setTypeExpression()`, written as a
docblock writes it: its names resolve in the class of the attribute's reflector, unlike a type
argument's, which are resolved already. Qualifiers given with it go on each reference to a class
the type names, except an enum's. `resolveProperty()` reads a property's type expression in place
of its member's type, `Type\TypeResolver::resolveTypeExpressionOf()` resolves an attribute's, and
`resolveTypeExpression()` a type expression alone. `typeExpressionOf()` writes a member's type as
a type expression.

`Resolver::keysOf()` takes the qualifiers as an optional second argument. A subclass that overrides
it needs the new signature.

`Type\TypeResolver::$reported` is removed. The resolver reports a docblock type it fails on
whenever it reads it, and the build's logger keeps the message to one per build. A `TypeResolver`
used outside a build, with a logger of your own, reports it once for each owner that binds the
member's templates.

New protected members a subclass could clash with:

- `Type\TypeResolver`, `Specification\ComponentKey`, `Resolver\Generics` and
  `ComponentNamer\ShortName`: `typesOf()` and `typeString()`, from the new `Type\TypeStringsTrait`
- `Type\TypeResolver`: `bindingResolver()`, and the properties `$resolvedTypeExpressions` and
  `$resolvedUnscopedTypeExpressions`
- `Resolver`: `keysOfProperty()` and `collectFromTypeExpressions()`
- `Augmenter\ImpliedSchemas`: `collectProperty()`, `collectSchema()` and `mayReference()`
- `Augmenter\Types`: `augmentTypedSchema()`, `takesType()`, `schemaKey()`, `refTo()`,
  `unmatchedHint()` and the property `$qualifiers`
- `Spec\Property` and `Spec\Schema`: the properties `$typeExpression` and `$typeQualifiers`, from
  the new `Spec\Concerns\TypeExpressionTrait`

## Changed output in 7.17

In spec and hybrid, a `required` list on a property's schema that an array shape fills in is kept as
written. Before, the shape's required keys replaced it.

In spec and hybrid, `'*'` in a schema's `required` list stands for all of its properties, see
[Required properties and defaults](/guide/augmentation#required-properties-and-defaults). Before, it was
written to the document as it is.

In spec and hybrid, an `example`, `default` or `const` on an `OA\Schema\Items` moves to the items without
leaving a `null` on the array, and an explicit `null` moves too. Before, the array came out with
`example: null`.

## Changed in 7.17

`schema` on `Spec\Property`, `Spec\Parameter`, `Spec\Header`, `Spec\MediaType` and their subclasses takes a
`Type` or a `Format` too. The property still holds a `Schema`. A subclass with a constructor of its own
that takes a `Schema` keeps working, and takes only that.

`Annotations\Flow::jsonSerialize()` no longer replaces empty `scopes` on the annotation with an object.

New protected members a subclass could clash with:

- `Spec\Property`, `Spec\Parameter`, `Spec\Header` and `Spec\MediaType`: `typeValue()`, `schemaValue()` and
  `propertyList()`, from `Spec\Concerns\SchemaInputTrait`
- `Spec\Schema`: `schemaValue()`
- `Augmenter\Properties`: `allNames()`, `allProperties()` and `propertyNames()`

## Preparing for 8.0

In 8.0 classic is removed, and so is `setMode()`. Spec attributes move from `OpenApi\Spec` to
`OpenApi\Attributes`. For code already written against `OpenApi\Spec`, that move is one `use`
line per file.

The classic component name fields on spec attributes (`schema:`, `parameter:`, `request:`,
`securityScheme:`) are removed with it. [The component names](/guide/migrating-to-spec#the-component-names)
has the details.

`AttributeInterface` gains `isAuthored()`, which `AbstractAttribute` has since 7.4. A class
implementing the interface without extending `AbstractAttribute` adds it.

`Specification\ComponentKey` takes its type arguments as strings only. A `Type` passed to it,
deprecated since 7.16, is no longer converted.

`TokenScanner` goes with classic, and so does the `nikic/php-parser` dependency, since nothing else
in swagger-php parses PHP. A project using php-parser directly requires it itself.

A spec attribute's constructor ends with `x`, `attachables` and `fan`. A parameter added in a 7.x
minor goes after them, so that arguments passed by position keep working, `summary` on
`Parameter` since 7.6 for example. In 8.0 these parameters move to their place before `x`, and
`x`, `attachables` and `fan` are the last three again. Code that passes them by name is not
affected. Code that passes anything from `x` on by position breaks.

## Removed deprecated elements

### `LegacyTypeResolver`
Types are resolved with `TypeInfoTypeResolver`, which was already the default.

### Classes moved in 6.x
The aliases left at the old names are gone:

* `OpenApi\Analysers\TokenScanner` is `OpenApi\Utils\TokenScanner`
* `OpenApi\Pipeline` is `OpenApi\Utils\Pipeline`
* `OpenApi\SourceFinder` is `OpenApi\Utils\SourceFinder`
* `OpenApi\Utils\TypeMapper` is `OpenApi\Type\TypeMapper`

### `TypeResolverInterface::NATIVE_TYPE_MAP`
Use `OpenApi\Type\TypeMapper::NATIVE_TYPE_MAP`.
