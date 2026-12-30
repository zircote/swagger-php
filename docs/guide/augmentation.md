# Augmentation

One benefit of using `swagger-php` is that the library will use a number of strategies to augment your
attributes and annotations.

This includes things like:

* the name of properties
* the description of elements
* the data type of properties

Based on the context of the attribute or annotation `swagger-php` will look at (in order of priority):

* the attribute or annotation itself
* the docblock (if any)
* PHP native type hints (if any)

**Example**

<codeblock id="context-awareness">
  <template v-slot:at>

<<< @/snippets/guide/augmentation/context_awareness_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/augmentation/context_awareness_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/augmentation/context_awareness_spec.php

  </template>
</codeblock>

**Results in**
```yaml
openapi: 3.1.0
components:
  schemas:
    Product:
      properties:
        name:
          description: "The product name"
          type: string
      type: object
```

**As if you'd written**

<codeblock id="explicit-context">
  <template v-slot:at>

<<< @/snippets/guide/augmentation/explicit_context_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/augmentation/explicit_context_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/augmentation/explicit_context_spec.php

  </template>
</codeblock>

## Data types

In particular, the following schema elements may be augmented:

* `nullable`
* `items`
* `ref`
* `type`
* `format`
* `minimum` / `maximum`
* `minLength`
* `const`
* `enum`
* `required`
* `default`

Data types that are not recognized and cannot be resolved to a class-like name (`class`, `interface`, `enum`, etc.) will be ignored.

A class implementing `DateTimeInterface`, such as `DateTimeImmutable` or a subclass of it, is a
`string` with format `date-time`.

A docblock integer range such as `int<1, 10>` or `positive-int` sets `minimum`, `maximum` or both.
A string pseudo-type that rules out the empty string, such as `non-empty-string` or
`non-falsy-string`, sets `minLength: 1`. Others, such as `numeric-string`, are a plain `string`.

An array shape such as `array{id: int, email?: string}` is an object schema. Its keys are the
properties, and each key not marked optional is `required`. A property the attribute declares
keeps what it sets and takes its type from the shape, and the shape adds the others.

A component schema declared on a method takes its type from the method's return type, as a
property declared on a method does. For an array-based resource, the `@return` shape of its
`toArray()` describes the component:

```php
#[OA\Components]
class UserResource
{
    /** @return array{id: int, name: string, email?: string} */
    #[OA\Schema(component: 'User')]
    public function toArray(): array
```

Where that schema is the only component of its class, the class name means it, so a property typed
`list<UserResource>` references it.

A return type that says nothing about the keys, such as a plain `array` or a class that is no
component, leaves the schema as declared. In `classic` mode such a schema stays empty.

Most of these schema elements will be resolved in isolation. For example, `nullable` may be enforced by the attribute or annotation
while the actual data type may be resolved from the docblock (or type-hint).

### Which source wins

For each element, the first source that sets it wins:

| Element                                              | Sources, in order                                                                                                |
| ---------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| `type`                                               | the attribute (`type`, `oneOf`, `allOf` or `anyOf`), the docblock, the type-hint                                 |
| `format`, `minimum`, `maximum`, `minLength`, `items` | the attribute, then the type the docblock or type-hint gives, unless the attribute sets `type`                   |
| `nullable`                                           | the attribute, then `true` if either the docblock or the type-hint is nullable, unless the attribute sets `type` |
| `ref`                                                | the attribute, then a class type, if that class is a schema component                                            |

The docblock replaces the type-hint. It does not refine it: `@var string` on `public int $id` documents a `string`.
A docblock type that cannot be parsed is ignored, and the type-hint is used.

The docblock tag read depends on the element:

* a property: `@var`
* a promoted constructor property: the constructor's `@param`
* a method: `@return`

### Property examples

::: info Mode difference
In the spec pipeline, a property's `@example` text is decoded as JSON when its value matches
the schema's type. For example, `@example false` on a boolean property produces the boolean
`false`. String schemas, unions containing `string`, and untyped schemas keep the text.
Invalid JSON and values of a different type also keep the text. An explicit schema `example`
or `examples`, including an empty list, takes precedence over the docblock. Property-backed
parameters and headers follow these example rules. Headers need an explicit schema type
for the example to be decoded, since their schema type is not inferred from the property.
:::

### Required properties and defaults

An object schema's `required` list and its properties' `default` come from the PHP declarations:

* a property is required when its PHP type is not nullable and it has no default. A property with
  no PHP type is never added.
* a property with a default gives that default, where it is a scalar, an enum case or an array of
  them. An enum case gives a backed case's value or a unit case's name, as the enum's schema lists
  them. `null` is not taken, and neither is a value the schema's `type` does not admit.

A parameter follows the same `required` rule, except that a path parameter is always required:
left unset, `required` becomes `true` whatever its PHP type or default, and an explicit
`required: false` gets a warning.
A promoted constructor property counts by its parameter's default. An explicit `required` list on
the schema is kept as written, and so is an explicit `default` on the property, `default: null`
included.

```php
#[OA\Schema]
class Pet
{
    #[OA\Property] public int $id;                 // required
    #[OA\Property] public ?string $nickname;       // not required: nullable
    #[OA\Property] public string $status = 'new';  // not required, default: new
}
```

A property's own `required` replaces the rule for that property. This suits a response whose
serializer always sends every field, nullable or defaulted ones included:

```php
#[OA\Schema]
class PetResponse
{
    #[OA\Property] public int $id;                                    // required
    #[OA\Property(required: true)] public ?string $nickname;          // required: always sent, maybe null
    #[OA\Property(required: true)] public string $status = 'new';     // required, default: new
    #[OA\Property(required: false)] public int $legacyId;             // not required
}
```

It also works on a property with no PHP member behind it, such as a getter, where nothing is
inferred. With an explicit `required` list on the schema the list wins, and a property whose
`required` contradicts it gets a warning.

Where every field is sent, `'*'` in the schema's `required` list stands for all of its
properties, nullable and defaulted ones included. A property with `required: false` is left out:

```php
#[OA\Schema(required: ['*'])]
class PetResponse
{
    #[OA\Property] public int $id;                                    // required
    #[OA\Property] public ?string $nickname;                          // required
    #[OA\Property] public string $status = 'new';                     // required, default: new
    #[OA\Property(required: false)] public int $legacyId;             // not required
}
```

`'*'` also covers the properties of inline schemas in the schema's `allOf`, which come first in
the list, but not those of a `$ref`. Other names in the list are kept, so
`required: ['*', 'id']` adds an `id` that a referenced schema declares. Where `'*'` finds no
properties, `required` is left out.

::: info Mode difference
Only spec attributes are read. Classic attributes and docblock annotations add neither, in `classic` or in
`hybrid`, and a classic parameter stays required by its type alone, whatever its default. A path
parameter is the exception: in `hybrid` it is required too.
:::

## Summary and description

`summary` and `description` of certain attribute types (`OA\Operation`, `OA\Property`, `OA\Parameter`, `OA\Header` and `OA\Schema`) may be augmented
by extracting the summary and description of the docblock (if any).

::: info Mode difference
In the spec pipeline, parameters and headers carrying a property's reflector get their
description, `@example` and deprecation from its docblock. Promoted constructor parameters
also use the property's docblock. Property-backed nested schemas use the docblock of the
property they describe. Explicit values take precedence; `description: null` suppresses inference.
:::

## References

OpenApi specs support references to allow reuse of elements and reduce duplication. One of the most common use cases is
to set the `type` or `ref` property of a schema to a class name. The only requirement is that the class
is annotated with `OA\Schema` itself.

## Tags

Tags are an OpenApi concept and may be added to your spec with `OA\Tag`. For convenience, however, it is also
possible to create tags by just adding them to your HTTP operations (`Get`, `Post`, etc.).
All tags used that are not explicitly defined with `OA\Tag` will be added to the spec.
