# Processing Modes

Swagger-php supports three processing modes, which control how source code is turned into an OpenAPI document. Each uses a different internal pipeline.

## Overview

|                          | Classic                | Hybrid                                                       | Spec                                         |
| ------------------------ | ---------------------- | ------------------------------------------------------------ | -------------------------------------------- |
| **Status**               | Deprecated             | Default, deprecated                                          | Stable                                       |
| **Attributes**           | `OpenApi\Attributes`   | `OpenApi\Attributes`, `OpenApi\Spec`                         | `OpenApi\Spec`                               |
| **Docblock annotations** | Yes                    | Yes                                                          | No                                           |
| **Pipeline**             | Generator → Processors | Assembler → Resolver → HybridBridge → Augmenters → Compiler  | Assembler → Resolver → Augmenters → Compiler |

## Classic

Classic mode scans source files for classic attributes (`OpenApi\Attributes`) and docblock annotations (`OpenApi\Annotations`) and builds the OpenAPI document through the `Generator` and its processor chain.

```php
use OpenApi\Builder;
use OpenApi\Builder\Mode;

$result = (new Builder())
    ->setMode(Mode::CLASSIC)
    ->addSource('src/')
    ->build();

$result->toYaml();
```

Classic mode gives access to the full `Generator` API through `withGenerator()`, including custom processors, analysers and configuration options.

## Spec {#spec}

Spec mode reimplements the pipeline from the ground up, using attributes from the `OpenApi\Spec` namespace. It introduces:

- **Typed DTOs**: attributes are simple data containers with constructor-promoted properties
- **Slot-map nesting**: explicit `merge()`/`contained()` maps replace reflection-based nesting
- **Grouped augmenters**: a three-phase pipeline (resolve → reduce → augment) with explicit ordering
- **Version-aware compilers**: separate compilers for OpenAPI 3.0, 3.1 and 3.2

```php
use OpenApi\Builder;
use OpenApi\Builder\Mode;

$result = (new Builder())
    ->setMode(Mode::SPEC)
    ->addSource('src/')
    ->build();

$result->toYaml();
```

Spec mode uses the `OpenApi\Spec` namespace (`use OpenApi\Spec as OA;`). See [Using Spec Attributes](/guide/spec-attributes) for a full guide.

## Hybrid {#hybrid}

Hybrid mode scans with the classic `Generator`, so existing `OpenApi\Attributes` work unchanged. It then bridges the result into the spec pipeline's augmenters and compilers. `OpenApi\Spec` attributes are built as in spec mode, so both can be mixed.

This gives you the augmenter pipeline and version-aware compilation without rewriting any attribute code.

```php
use OpenApi\Builder;

$result = (new Builder())
    ->addSource('src/')
    ->build();

$result->toYaml();
```

::: warning Custom processors
Custom processors run in hybrid mode only over the annotation instances as scanned. A project that depends on them stays on classic until they are rewritten as augmenters, see [Migrating to v7](/guide/migrating-to-v7#the-default-mode).
:::

## Switching modes

### CLI

```shell
./vendor/bin/openapi src/ --mode classic -o openapi.yaml
./vendor/bin/openapi src/ --mode spec -o openapi.yaml
```

### PHP

```php
use OpenApi\Builder;
use OpenApi\Builder\Mode;

$builder->setMode(Mode::CLASSIC);
// or: $builder->setMode('classic');
```

## Behavioral differences

The modes aim for equivalent output from the same source, but differ in what they accept, in how they can be configured and in some of the output:

| Behavior                                       | Classic                   | Hybrid                                               | Spec                                   |
| ---------------------------------------------- | ------------------------- | ---------------------------------------------------- | -------------------------------------- |
| Docblock annotations (`/** @OA\... */`)        | Yes                       | Yes                                                  | No                                     |
| `MergeJsonContent` / `MergeXmlContent`         | Yes                       | Yes                                                  | Yes (via `OA\MediaType\Json`)          |
| Processor chain (`withGenerator()`)            | Yes                       | Scanning only (`MergeJsonContent`/`MergeXmlContent`) | No                                     |
| Resolver (`withResolver()`)                    | No                        | Yes (`Resolver\Reflection` by default)               | Yes (`Resolver\Reflection` by default) |
| Augmenter pipeline (`withAugmenters()`)        | No                        | Yes                                                  | Yes                                    |
| Contributions (`withSpecification()`)          | No                        | Yes                                                  | Yes                                    |
| Version-aware compilation                      | No (single serializer)    | Yes                                                  | Yes                                    |
| Unreferenced components                        | Kept                      | Removed, with a notice                               | Removed, with a notice                 |
| `required` and `default` from PHP declarations | No                        | Spec attributes only                                 | Yes                                    |
| `-c` / `-D` keys                               | Processors, `generator.*` | Augmenters, `generator.*`                            | Augmenters                             |

Classic removes unreferenced components only when asked, with `-c cleanUnusedComponents.enabled=true`.
Hybrid and spec remove them by default and log how many at notice level. `-c cleanup.enabled=false`
keeps them, or in PHP:

```php
use OpenApi\Augmenter;
use OpenApi\Utils\Pipeline;

$builder->withAugmenters(fn (Pipeline $pipeline) => $pipeline->get(Augmenter\Cleanup::class)->setEnabled(false));
```

See [Augmenters](/reference/augmenters) for the `Cleanup` options.

Spec attributes read more from the PHP declarations than classic ones, in hybrid mode too.
[Other differences](/guide/spec-attributes#other-differences) shows that and the other ways spec
output differs from classic.

## Migration path

The recommended migration path is:

1. **Classic → Hybrid**: hybrid is the default, so this needs no code changes, and the augmenter pipeline becomes available. Output stays the same, with the exceptions listed in [Migrating to v7](/guide/migrating-to-v7#the-default-mode).

2. **Hybrid → Spec**: when starting new code, use `OpenApi\Spec` attributes. Existing `OpenApi\Attributes` code keeps working through hybrid mode. The spec attributes are not a one-for-one rename of the classic ones. A reusable attribute takes a single `component:` name, where classic spells the name field after its own type (`schema:`, `parameter:`, `request:`, `securityScheme:`). See [Components](/guide/spec-attributes#components).

3. **Full Spec**: once all code uses `OpenApi\Spec` attributes, the migration is done. Hybrid builds them as spec mode does, so no mode switch is needed.

::: tip Version timeline
- **v6**: spec and hybrid ship as opt-in beta. The spec attribute API is frozen within v6, and `Builder` is the stable entry point for every mode. Classic remains the default.
- **v7**: hybrid becomes the default mode, and spec and hybrid are no longer beta. Classic is still available. `setMode()` and all classic code are deprecated.
- **v8**: classic is removed, and so is `setMode()`. Spec becomes the default. Spec attributes move to `OpenApi\Attributes`. For code already written against `OpenApi\Spec`, that move is one `use` line per file, and `OpenApi\Spec` keeps working, deprecated, until v9. Coming from classic, the component name fields are renamed as well.
:::
