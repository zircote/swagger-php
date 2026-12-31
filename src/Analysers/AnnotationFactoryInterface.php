<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Analysers;

use OpenApi\Annotations as OA;
use OpenApi\Context;
use OpenApi\GeneratorAwareInterface;

/**
 * @deprecated since 7.0, removed in 8.0
 */
interface AnnotationFactoryInterface extends GeneratorAwareInterface
{
    /**
     * Checks if this factory is supported by the current runtime.
     */
    public function isSupported(): bool;

    /**
     * @param \ReflectionClass<object>|\ReflectionClassConstant|\ReflectionFunctionAbstract|\ReflectionParameter|\ReflectionProperty $reflector
     *
     * @return list<OA\AbstractAnnotation> top level annotations
     */
    public function build(\Reflector $reflector, Context $context): array;
}
