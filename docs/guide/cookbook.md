# Cookbook

## Return JSON from an endpoint

For `application/json` content, `OA\MediaType\Json` takes the schema directly, without a nested `OA\Schema`.
`OA\MediaType\Xml` is the same for XML.

<codeblock id="json-response">
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/json_response_spec.php

  </template>
  <template v-slot:at>

<<< @/snippets/guide/cookbook/json_response_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/json_response_an.php

  </template>
</codeblock>

See [`OA\MediaType`](/guide/shortcuts#oa-mediatype-json-and-xml).

## Document a list of objects

A property holding a list takes `OA\Schema\Items`, with the schema of one item as its arguments.

<codeblock id="list-of-objects">
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/list_of_objects_spec.php

  </template>
  <template v-slot:at>

<<< @/snippets/guide/cookbook/list_of_objects_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/list_of_objects_an.php

  </template>
</codeblock>

See [`OA\Schema` subclasses](/guide/shortcuts#oa-schema-subclasses).

## Describe an object without a PHP class

Where a controller returns an array rather than an object of a class, `properties` can be keyed by property name.
Classic has no short form for this.

<codeblock id="object-without-class">
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/object_without_class_spec.php

  </template>
  <template v-slot:at>

<<< @/snippets/guide/cookbook/object_without_class_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/object_without_class_an.php

  </template>
</codeblock>

A named schema works the same way, with an empty class as the anchor. An `OA\Schema` as the value nests an object:

<codeblock id="named-object">
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/named_object_spec.php

  </template>
  <template v-slot:at>

<<< @/snippets/guide/cookbook/named_object_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/named_object_an.php

  </template>
</codeblock>

See [Keyed `properties`](/guide/shortcuts#keyed-properties).

## Add constraints to a class property

A class property needs only an `OA\Schema` with the constraints. The name and the type come from the declaration.
Spec also lists a typed property without a default as `required`.

<codeblock id="property-constraints">
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/property_constraints_spec.php

  </template>
  <template v-slot:at>

<<< @/snippets/guide/cookbook/property_constraints_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/property_constraints_an.php

  </template>
</codeblock>

An explicit `OA\Property` is needed only where the document uses a different name, such as `full_name` for `$name`, or
on a getter. See [`OA\Property`](/guide/shortcuts#implied-oa-property).

## Document path, query and header parameters

`OA\Parameter\Path`, `Query`, `Header` and `Cookie` set `in`, and a path parameter is always required.

<codeblock id="parameters">
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/parameters_spec.php

  </template>
  <template v-slot:at>

<<< @/snippets/guide/cookbook/parameters_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/parameters_an.php

  </template>
</codeblock>

See [`OA\Parameter`](/guide/shortcuts#oa-parameter).

## Document several operations on one path

Each controller method gets the attribute for its HTTP method, `OA\Operation\Get`, `OA\Operation\Post` and so on.

<codeblock id="operations-per-method">
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/operations_per_method_spec.php

  </template>
  <template v-slot:at>

<<< @/snippets/guide/cookbook/operations_per_method_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/operations_per_method_an.php

  </template>
</codeblock>

See [`OA\Operation\*`](/guide/shortcuts#oa-operation).

## `x-tagGroups`
OpenApi has the concept of grouping endpoints using tags. On top of that, some tools
([redocly](https://redoc.ly/docs/api-reference-docs/specification-extensions/x-tag-groups/), for example)
support further grouping via the vendor extension `x-tagGroups`.

<codeblock id="x-tag-groups">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/x_tag_groups_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/x_tag_groups_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/x_tag_groups_spec.php

  </template>
</codeblock>

## Adding examples to `OA\Response`

<codeblock id="response-examples">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/response_examples_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/response_examples_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/response_examples_spec.php

  </template>
</codeblock>

## Adding examples to `OA\Schema`

A schema's `examples` is the JSON Schema keyword rather than a map of Example Objects, so it
takes a list of values. `OA\Schema\Items` and `OA\Schema\AdditionalProperties` are schemas too
and take the same list. A property takes it on the `OA\Schema` beside its `OA\Property`.

<codeblock id="schema-examples">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/schema_examples_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/schema_examples_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/schema_examples_spec.php

  </template>
</codeblock>

A media type, parameter or header takes Example Objects instead.

::: info Mode difference
In `classic`, `OA\Property`, `OA\Items` and `OA\AdditionalProperties` are schemas themselves
and take the list directly. A nested `OA\Examples` is accepted there and contributes its
`value`. The rest of it (the key, `summary`, `description`, `externalValue`) is dropped. In
`spec`, an Example Object in the list is reported with a warning.

The keyword arrived in OpenAPI 3.1. Generating 3.0 from the same source drops the list in
`classic` and carries the first value across as `example` in `spec`. Both warn.
:::

## External documentation
OpenApi allows a single reference to external documentation. This is a part of the top level `OA\OpenApi`.

<codeblock id="external-doc">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/external_documentation_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/external_documentation_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/external_documentation_spec.php

  </template>
</codeblock>

::: tip
If no `OA\OpenApi` is configured, `swagger-php` will create one automatically.

That means the above example would also work with just the `OA\ExternalDocumentation`.
```php
#[OA\ExternalDocumentation(
    description: 'More documentation here...',
    url: 'https://example.com/externaldoc1/',
)]
```

:::

## Properties with union types
Sometimes properties or even lists (arrays) may contain data of different types. This can be expressed using `oneOf`.

<codeblock id="props-with-union-types">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/properties_with_union_types_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/properties_with_union_types_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/properties_with_union_types_spec.php

  </template>
</codeblock>


This will resolve into this YAML
```yaml
openapi: 3.1.0
components:
  schemas:
    StringList:
      properties:
        value:
          type: array
          items:
            anyOf:
              -
                type: string
      type: object
    String:
      properties:
        value:
          type: string
      type: object
    Object:
      properties:
        value:
          type: object
      type: object
    mixedList:
      properties:
        fields:
          type: array
          items:
            oneOf:
              -
                $ref: '#/components/schemas/StringList'
              -
                $ref: '#/components/schemas/String'
              -
                $ref: '#/components/schemas/Object'
      type: object
```

## Referencing a security scheme
An API might have zero or more security schemes. These are defined at the top level and vary from simple to complex:

<codeblock id="security-schemas">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/security_schemas_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/security_schemas_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/security_schemas_spec.php

  </template>
</codeblock>

To declare an endpoint as secure and define what security schemes are available to authenticate a client, it needs to be
added to the operation, for example:

<codeblock id="secure-endpoint">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/secure_endpoint_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/secure_endpoint_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/secure_endpoint_spec.php

  </template>
</codeblock>

::: tip Endpoints can support multiple security schemes and have custom options too:
<codeblock id="security-schema-tips">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/security_schema_tips_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/security_schema_tips_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/security_schema_tips_spec.php

  </template>
</codeblock>
:::

See [`OA\Security\Requirement`](/guide/shortcuts#oa-security-requirement) and
[`OA\Security\Scheme\*`](/guide/shortcuts#oa-security-scheme-and-oa-flow).

## File upload with headers

<codeblock id="file-upload-with-headers">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/file_upload_with_headers_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/file_upload_with_headers_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/file_upload_with_headers_spec.php

  </template>
</codeblock>

## Set the XML root name

`OA\Xml` may be used to set the XML root element for an XML response body

<codeblock id="set-xml-root-name">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/set_xml_root_name_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/set_xml_root_name_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/set_xml_root_name_spec.php

  </template>
</codeblock>

## upload multipart/form-data
Form posts are POST operations with a `multipart/form-data` request body. The relevant bit looks something like this

<codeblock id="upload-multipart-form-data">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/uploading_multipart_formdata_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/uploading_multipart_formdata_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/uploading_multipart_formdata_spec.php

  </template>
</codeblock>

## Multipart parts by position
Parts of `multipart/mixed` (also `multipart/related` and `multipart/byteranges`) have no names, so
`encoding` cannot address them. From OpenAPI 3.2 on, `prefixEncoding` lists the encodings of the
leading parts in order, and `itemEncoding` is the encoding of every part after them. They pair with
`prefixItems` and `items` of an array schema, and `OA\Schema\Items` writes both.

The same three fields exist on `OA\Encoding`, for a form field that is itself multipart. A part
that is `multipart/form-data` names its own parts with `encodings`.

<codeblock id="multipart-parts-by-position">
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/multipart_parts_by_position_spec.php

  </template>
</codeblock>

`prefixEncoding` and `itemEncoding` cannot be combined with `encoding`, and need `itemSchema` or
an array `schema` to give the parts their positions. A document for an earlier version leaves all
of them out, with a warning each.

## Default security scheme for all endpoints
Unless specified, each endpoint needs to declare what security schemes it supports. However, there is a way
to also configure security schemes globally for the whole API.

This is done on `OA\OpenApi`:

<codeblock id="minimal">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/default_security_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/default_security_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/default_security_spec.php

  </template>
</codeblock>

See [`OA\Security\Requirement`](/guide/shortcuts#oa-security-requirement).

## Documenting union type response data using `oneOf`
A response with either a single or a list of `QualificationHolder`'s.

<codeblock id="oneof-example">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/oneof_example_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/oneof_example_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/oneof_example_spec.php

  </template>
</codeblock>

## Reusing responses
Global responses are found under `/components/responses` and can be referenced/shared just like schema definitions (models)

<codeblock id="reusing-response">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/reusing_response_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/reusing_response_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/reusing_response_spec.php

  </template>
</codeblock>

::: tip `response` parameter is always required
Even if referencing a shared response definition, the `response` parameter is still required.
:::

## mediaType="*/*" <Badge type="warning" text="deprecated" />
Using `*/*` as `mediaType` is not possible with docblock annotations. Attributes do not have this problem.

**Example:**
```php
/**
 * @OA\MediaType(
 *     mediaType="*/*",
 *     @OA\Schema(type="string",format="binary")
 * )
 */
```

The doctrine annotations library used for parsing annotations does not handle this and will interpret the `*/` bit as the end of the comment.

Using just `*` or `application/octet-stream` might be usable workarounds.

## Callbacks
Spec attributes describe a callback with `Callback`: the runtime expression for the URL, and the
operations sent to it. Classic annotations and attributes take the callback as a raw array.

**Example**

<codeblock id="callbacks">
  <template v-slot:spec>

```php
#[OA\Operation\Get(
    // ...
    callbacks: [
        'onChange' => new OA\Callback(
            expression: '{$request.query.callbackUrl}',
            operations: [
                new OA\Operation\Post(
                    requestBody: new OA\RequestBody(
                        description: 'subscription payload',
                        content: [
                            new OA\MediaType\Json(
                                schema: new OA\Schema(
                                    properties: [
                                        new OA\Property(
                                            property: 'timestamp',
                                            schema: new OA\Schema(
                                                type: 'string',
                                                format: 'date-time',
                                                description: 'time of change',
                                            ),
                                        ),
                                    ],
                                ),
                            ),
                        ],
                    ),
                ),
            ],
        ),
    ],
    // ...
)]
```

  </template>
  <template v-slot:at>

```php
#[OA\Get(
    // ...
    callbacks: [
        'onChange' => [
            '{$request.query.callbackUrl}' => [
                'post' => [
                    'requestBody' => new OA\RequestBody(
                        description: 'subscription payload',
                        content: [
                            new OA\MediaType(
                                mediaType: 'application/json',
                                schema: new OA\Schema(
                                    properties: [
                                        new OA\Property(
                                            property: 'timestamp',
                                            type: 'string',
                                            format: 'date-time',
                                            description: 'time of change'
                                        ),
                                    ],
                                ),
                            ),
                        ],
                    ),
                ],
            ],
        ],
    ],
    // ...
)]
```

  </template>
  <template v-slot:an>

```php
/**
 * @OA\Get(
 *     ...
 *     callbacks={
 *         "onChange"={
 *              "{$request.query.callbackUrl}"={
 *                  "post": {
 *                      "requestBody": @OA\RequestBody(
 *                          description="subscription payload",
 *                          @OA\MediaType(mediaType="application/json", @OA\Schema(
 *                              @OA\Property(property="timestamp", type="string", format="date-time", description="time of change")
 *                          ))
 *                      )
 *                  },
 *                  "responses": {
 *                      "202": {
 *                          "description": "Your server implementation should return this HTTP status code if the data was received successfully"
 *                      }
 *                  }
 *              }
 *         }
 *     }
 *     ...
 * )
 */
```

  </template>
</codeblock>

A callback that several operations send can be declared once, with `component:`, and referenced
from each of them. The callback goes into `components.callbacks`, and each operation gets a
`$ref` to it:

```php
#[OA\Callback(component: 'productChanged', expression: '{$request.query.callbackUrl}', operations: [
    new OA\Operation\Post(requestBody: new OA\RequestBody(description: 'subscription payload')),
])]
class ProductEvents {}

#[OA\Operation\Post(path: '/products/subscribe', callbacks: [
    'onChange' => new OA\Callback(ref: ProductEvents::class),
])]
```

A `Callback` takes one expression. A callback with several still has to be written as a raw
array.

## Using class name as a type instead of references
Typically, when referencing schemas this is done using `$ref`'s

```php
#[OA\Schema(component: 'user')]
class User
{
}

#[OA\Schema]
class Book
{
    /**
     * @var User
     */
    #[OA\Schema(ref: '#/components/schemas/user')]
    public $author;
}
```

This works but is not very convenient.

First, when using custom schema names (`component: 'user'`), this needs to be taken into account everywhere.
Secondly, having to write `ref: '#/components/schemas/user'` is tedious and error-prone.

Using attributes, all this changes as we can take advantage of PHP itself by referring to a schema by its (fully qualified)
class name.

With the same `User` schema as before, the `Book::author` property could be written in a few different ways

<codeblock id="class-name-as-type">
  <template v-slot:spec>

```php
    #[OA\Property]
    public User $author;
```

**or**

```php
    /**
     * @var User
     */
    #[OA\Property]
    public $author;
```

**or**

```php
    #[OA\Schema(ref: User::class)]
    public $author;
```

  </template>
  <template v-slot:at>

```php
    #[OAT\Property()]
    public User $author;
```

**or**

```php
    /**
     * @var User
     */
    #[OAT\Property()]
    public $author;
```

**or**

```php
    #[OAT\Property(type: User::class)]
    public $author;
```

  </template>
  <template v-slot:an>

```php
    /** @OA\Property() */
    public User $author;
```

**or**

```php
    /**
     * @var User
     * @OA\Property()
     */
    public $author;
```

  </template>
</codeblock>

## Enums
As of PHP 8.1 there is native support for `enum`'s.

`swagger-php` supports enums in much the same way as class names can be used to reference schemas.

**Example**

<codeblock id="enums">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/enums_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/enums_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/enums_spec.php

  </template>
</codeblock>

However, in this case the schema generated for `State` will be an enum:

```yaml
components:
  schemas:
    PullRequest:
      properties:
        state:
          $ref: '#/components/schemas/State'
      type: object
    State:
      type: string
      enum:
        - OPEN
        - MERGED
        - DECLINED
```

## Multi value query parameter: `&q[]=1&q[]=1`

PHP allows having query parameters multiple times in the url and will combine the values to an array if the parameter
name uses trailing `[]`. In fact, it is possible to create nested arrays too by using more than one pair of `[]`.

In terms of OpenAPI, the parameters can be considered a single parameter with a list of values.

<codeblock id="multi-value-query-parameter">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/multi_value_query_parameter_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/multi_value_query_parameter_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/multi_value_query_parameter_spec.php

  </template>
</codeblock>


The corresponding bit of the spec will look like this:

```yaml
      parameters:
        -
          name: 'things[]'
          in: query
          description: 'A list of things.'
          required: false
          schema:
            type: array
            items:
              type: integer
```

`swagger-ui` will show a form that allows to add/remove items (`integer`  values in this case) to/from a list
and post those values as something like ```?things[]=1&things[]=2&things[]=0```

See [`OA\Parameter\*`](/guide/shortcuts#oa-parameter) and [`OA\Schema` subclasses](/guide/shortcuts#oa-schema-subclasses).

## Custom response classes

Even with using refs, there is a bit of overhead in sharing responses. One way around that is to write
your own response classes.
The beauty is that in your custom `__construct()` method you can prefill as much as you need.

Example:

```php
use OpenApi\Spec as OA;

#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
class BadRequest extends OA\Response
{
    public function __construct()
    {
        parent::__construct(response: 400, description: 'Bad request');
    }
}

class Controller
{
    #[OA\Operation\Get(path: '/foo', responses: [new BadRequest()])]
    public function get()
    {
    }

    #[OA\Operation\Post(path: '/foo')]
    #[BadRequest]
    public function post()
    {
    }
}
```

### Classic attributes and docblock annotations <Badge type="warning" text="deprecated" />

```php
use OpenApi\Attributes as OA;

/**
 * @Annotation
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
class BadRequest extends OA\Response
{
    public function __construct()
    {
        parent::__construct(response: 400, description: 'Bad request');
    }
}

class Controller
{

    #[OA\Get(path: '/foo', responses: [new BadRequest()])]
    public function get()
    {
    }

    #[OA\Post(path: '/foo')]
    #[BadRequest]
    public function post()
    {
    }

    /**
     * @OA\Delete(
     *     path="/foo",
     *     @BadRequest()
     * )
     */
    public function delete()
    {
    }
}
```

::: tip Docblock annotations only?
If you are only interested in docblock annotations, you can leave out the attribute setup line (`#[\Attribute...`) for `BadRequest`.

Furthermore, your custom docblock annotations should extend from the `OpenApi\Annotations` namespace.
:::

## Annotating class constants

<codeblock id="class-constants">
  <template v-slot:at>

<<< @/snippets/guide/cookbook/class_constants_at.php

  </template>
  <template v-slot:an>

<<< @/snippets/guide/cookbook/class_constants_an.php

  </template>
  <template v-slot:spec>

<<< @/snippets/guide/cookbook/class_constants_spec.php

  </template>
</codeblock>

The `const` property is supported in OpenApi 3.1.0.
```yaml
components:
  schemas:
    Airport:
        properties:
          kind:
            type: string
            const: Airport
```
For 3.0.0 this is serialized into a single value `enum`.
```yaml
components:
  schemas:
    Airport:
        properties:
          kind:
            type: string
            enum:
              - Airport
```

## Add a hand-written document

Some parts of an API are not about any PHP code: the title and version in `info`, the servers,
the security schemes, webhooks. Write them as an OpenAPI 3.1 document, a base document, and add
it to the build. A `$ref` in it can point at a schema built from a class:

<<< @/snippets/guide/cookbook/documents/openapi-base.yaml

<<< @/snippets/guide/cookbook/documents/models.php

<<< @/snippets/guide/cookbook/documents/documents.php

On the command line, `--document` does the same, and can be repeated:

```shell
./vendor/bin/openapi --document openapi-base.yaml -o openapi.yaml src/
```

Both give:

<<< @/snippets/guide/cookbook/documents/documents-3.1.0.yaml

Give the base document a name of its own, such as `openapi-base.yaml`. The generated document is
usually `openapi.yaml`, and two files of the same name are easily mixed up.

Where a document and the attributes describe the same thing, the attributes win, and between two
documents the later one wins. The details, and what a document cannot hold, are in
[Documents](/reference/builder#documents).

## Build parts of a document for another one

An integration that keeps a document of its own can still take parts of it from spec attributes:
a model's schema, or a parameter. Build each part with a `Builder`, so it goes through the whole
pipeline: the resolver, the augmenters and any augmenter the integration registers. Compiling the
attributes directly skips all of that.

<<< @/snippets/guide/cookbook/fragments/fragments.php

Nothing references a part, so the `Cleanup` augmenter would remove it as unused. Each part is
marked with `setMeta(Cleanup::class, false)`, which `Cleanup` leaves alone, together with what
the part references.

The builder:

* adds an `OA\Info`, since a document without one reports an error. It is filler, marked with
  `setMeta()` under a key the integration owns, so its own augmenters can leave it alone.
* is new for every part. A `Builder` builds one document, and building a few classes is cheap.

The integration then reads each part by its key and ignores the rest of the document. For the
classes below, `buildModel(User::class)` and a path parameter passed to `buildPart()`:

<<< @/snippets/guide/cookbook/fragments/models.php

```php
buildPart(new OA\Parameter\Path(name: 'id', schema: new OA\Schema(type: 'integer'), component: 'id'), 'parameters');
```

give:

<<< @/snippets/guide/cookbook/fragments/fragments-3.1.0.yaml

A `$ref` in a part points into the `components` of the build that made it, as
`#/components/schemas/Address` does here. The integration maps it to the name it uses for that
class in its own document.

At version `3.0.0` the build also reports an error that `paths` is required. An `OA\Operation`
added as filler next to the `OA\Info` removes the error.

See [Contributing to the Specification](/guide/extension-points#contributing-to-the-specification).
