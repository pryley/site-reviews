<?php

declare(strict_types=1);

namespace GeminiLabs\SiteReviews\PhpStan;

use GeminiLabs\SiteReviews\Helpers\Arr;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\Type;

/**
 * The type Arr::getAs() returns when its cast is named by a constant string.
 */
class ArrGetAsReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    public function getClass(): string
    {
        return Arr::class;
    }

    public function getTypeFromStaticMethodCall(MethodReflection $methodReflection, StaticCall $methodCall, Scope $scope): ?Type
    {
        return CastReturnTypeExtension::castType($methodCall->getArgs(), $scope);
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return 'getAs' === $methodReflection->getName();
    }
}
