<?php

declare(strict_types=1);

namespace GeminiLabs\SiteReviews\PhpStan;

use GeminiLabs\SiteReviews\Helpers\Cast;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ArrayType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;

/**
 * The type Cast::to() returns when its cast is named by a constant string.
 */
class CastReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    public function getClass(): string
    {
        return Cast::class;
    }

    public function getTypeFromStaticMethodCall(MethodReflection $methodReflection, StaticCall $methodCall, Scope $scope): ?Type
    {
        return static::castType($methodCall->getArgs(), $scope);
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return 'to' === $methodReflection->getName();
    }

    /**
     * The type of the cast the first argument names, or null when the name isn't one constant
     * string Cast has a method for.
     *
     * @param Arg[] $args
     */
    public static function castType(array $args, Scope $scope): ?Type
    {
        if (!isset($args[0])) {
            return null;
        }
        $names = $scope->getType($args[0]->value)->getConstantStrings();
        if (1 !== count($names)) {
            return null;
        }
        return match (strtolower($names[0]->getValue())) {
            'array' => new ArrayType(new MixedType(), new MixedType()),
            'bool' => new BooleanType(),
            'float' => new FloatType(),
            'int' => new IntegerType(),
            'object' => new ObjectWithoutClassType(),
            'string' => new StringType(),
            default => null,
        };
    }
}
