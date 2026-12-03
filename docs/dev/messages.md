# Writing messages

How the spec pipeline words its warnings, errors and exceptions, and which level each one takes.
This covers `Builder`, `Resolver`, the `Assembler`, the augmenters, the merge strategies, the
compilers, plugins and the `Spec` attributes. Classic keeps its own messages until it is removed
in 8.0.

## Form

1. **Subject first**, named as a user would search for it. An attribute reads as in code, with the
   field that identifies it: `OA\Schema(component: "Pet")`, `OA\Operation\Get(path: "/pets")`,
   `OA\Property(property: "name")`. A PHP member is named by its kind: `Property Pet::$name`. No
   internal class or processor names such as `Ref:`.
2. **What is wrong, then what happens**, in one of the outcomes below. A hint on how to fix it
   follows a semicolon: `…, omitted; use url instead`.
3. **Location last**, ` in <source>`, wherever it is known. The message of an exception that caused
   the problem goes last instead, after a colon: `…, skipped: <reason>`.
4. **User values in double quotes**, spec keywords bare (`const`, `paths`).
5. **Sentence case**, no trailing period, no em dash.

The outcomes, one phrasing each:

| Outcome | Phrasing | For example |
|---|---|---|
| A class, member, plugin or source is not read | `skipped` | `Class "Foo" cannot be loaded, skipped: …` |
| Something read has no effect | `ignored` | `Config option "x.y" is unknown, ignored` |
| Something declared is left out of the document | `omitted` | `Webhooks are not supported in OpenAPI 3.0, omitted` |
| Something is removed after it was added | `removed` | `Component "#/components/schemas/Foo" is unreferenced, removed` |
| One of several declarations wins | `the last one kept`, or the merge mode's own words | `Schema "Pet" is declared more than once, the last one kept in …` |
| Something takes the place of what was declared | `using …` | `…, using enum fallback` |
| A field is left without a value | `left empty` | `Request body "Foo" in … matches no request body, left empty` |

A message about an invalid document has no outcome: the document is written as declared.

### Writing a message with context

The builder's logger renders a message from its PSR-3 context, so a message names its parts
rather than formatting them:

```php
$this->logger->warning('{subject} uses {property}, not supported in OpenAPI 3.0, omitted', [
    'subject' => $schema,
    'property' => 'const',
    'hint' => 'use enum',
    'at' => $schema,
]);
```

- A `{key}` placeholder takes the context value of that key. An attribute or a PHP member is
  named by `Label`, as rule 1 asks: an attribute with its component name where it has one,
  otherwise the field its kind is keyed by; a member by its kind, `Property Pet::$name`.
- `hint` is appended after a semicolon, as rule 2 asks.
- `at` appends ` in <source>`, as rule 3 asks, for an attribute that has a location or for a PHP
  member. The renderer does not look for a location elsewhere: for an attribute nested in another,
  such as an inline schema, pass the nearest attribute holding it that has one. `LocatedHolders`
  finds it. A list, such as the two declarations of a duplicate, names each location once, joined
  by ` and `.

`hint` and `at` are reserved keys and never fill a placeholder. Literal braces, such as a path
template `/pets/{id}` or the `{method}` of an `operationId`, go in a context value, never in the
message: a value is inserted as it is, while braces in the message are placeholders.

The logger a user passes to the builder gets the rendered message, with the attributes in the
context replaced by their names and `at` by its location.

The compilers do not use the context form or these labels yet; they move to both together.

Only the builder's logger renders. A component given a logger of its own, outside a build, passes
the context on as it is.

`MessageFormTest` checks rules 1 and 5 over what the scratch fixtures log.

## Levels

The level is behaviour, not tone. An `error` makes `Result::isValid()` false and the CLI exit
with 1.

| Level | When | For example |
|---|---|---|
| `error` | The document is invalid | a required field missing, a duplicate `operationId`, a reference that resolves to nothing |
| `error` | Something declared is lost | a class or member skipped, a component declared twice |
| `error` | The configuration is wrong | an unknown config option or key |
| `warning` | The output differs from what was declared | `const` written as `enum` in 3.0, a docblock type falling back to the type hint, two operations folded by the merge strategy, a 3.1 feature left out of a 3.0 document |
| `warning` | The document is valid, but likely not what was meant | an array without `items` in 3.1, a request body on `GET` |
| `notice` | A deprecated form still works | a classic type alias |
| `notice`, `debug` | Information | the components cleanup removed |

A merge collision is a `warning` although one declaration loses: the merge strategy that decides
it is the user's choice. So is what a compiler leaves out because the target version cannot
express it, since one source may be built for several versions. What a compiler keeps although the
version does not know it makes the document invalid, and is an `error`.

Exceptions are for code calling the API wrongly. The content being documented never throws: a
class, member or attribute that cannot be read is skipped with an `error`, and the build goes on.
