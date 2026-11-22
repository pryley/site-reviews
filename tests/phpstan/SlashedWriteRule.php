<?php

declare(strict_types=1);

namespace GeminiLabs\SiteReviews\PhpStan;

use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;

/**
 * The PHPStan rule that keeps a backslash in a value WordPress writes. The write functions below
 * strip one layer of backslashes from the arguments listed, so each is given wp_slash() of its
 * value, or a value that can't hold a backslash. The methods of the Post and Meta classes below
 * slash their value, so they are never given wp_slash().
 *
 * @implements Rule<CallLike>
 */
class SlashedWriteRule implements Rule
{
    /** @var array<string, array<string, int>> the 0-based position of the value each method slashes */
    public const SLASHING_METHODS = [
        'GeminiLabs\SiteReviews\Database\Meta' => ['add' => 2, 'addPrefixed' => 2, 'set' => 2, 'setPrefixed' => 2],
        'GeminiLabs\SiteReviews\Database\Post' => ['create' => 0, 'relate' => 1, 'update' => 1],
    ];

    /** @var array<string, int[]> the 0-based positions of the arguments each writer unslashes (WordPress 7.1.5) */
    public const WRITERS = [
        'add_comment_meta' => [2],
        'add_metadata' => [3],
        'add_post_meta' => [2],
        'add_site_meta' => [2],
        'add_term_meta' => [2],
        'add_user_meta' => [2],
        'delete_comment_meta' => [2],
        'delete_metadata' => [3],
        'delete_post_meta' => [2],
        'delete_site_meta' => [2],
        'delete_term_meta' => [2],
        'delete_user_meta' => [2],
        'media_handle_sideload' => [2, 3],
        'media_handle_upload' => [2],
        'media_sideload_image' => [2],
        'update_comment_meta' => [2],
        'update_metadata' => [3],
        'update_post_meta' => [2],
        'update_site_meta' => [2],
        'update_term_meta' => [2],
        'update_user_meta' => [2],
        'update_user_option' => [2],
        'wp_add_object_terms' => [1],
        'wp_add_post_tags' => [1],
        'wp_create_categories' => [0],
        'wp_create_category' => [0],
        'wp_create_term' => [0],
        'wp_insert_attachment' => [0],
        'wp_insert_category' => [0],
        'wp_insert_comment' => [0],
        'wp_insert_link' => [0],
        'wp_insert_post' => [0],
        'wp_insert_term' => [0, 2],
        'wp_insert_user' => [0],
        'wp_new_comment' => [0],
        'wp_set_object_terms' => [1],
        'wp_set_post_categories' => [1],
        'wp_set_post_tags' => [1],
        'wp_set_post_terms' => [1],
        'wp_update_category' => [0],
        'wp_update_comment' => [0],
        'wp_update_link' => [0],
        'wp_update_nav_menu_item' => [2],
        'wp_update_post' => [0],
        'wp_update_term' => [2],
        'wp_update_user' => [0],
    ];

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node instanceof FuncCall && $node->name instanceof Name) {
            return $this->checkWriter($node, $scope);
        }
        if ($node instanceof MethodCall && $node->name instanceof Identifier) {
            return $this->checkSlashingMethod($node, $scope);
        }
        return [];
    }

    protected function checkSlashingMethod(MethodCall $node, Scope $scope): array
    {
        $class = $this->className($node->var, $scope);
        $method = $node->name instanceof Identifier ? $node->name->toString() : '';
        foreach (static::SLASHING_METHODS as $parent => $methods) {
            if ('' === $class || !isset($methods[$method]) || !(new ObjectType($parent))->isSuperTypeOf(new ObjectType($class))->yes()) {
                continue;
            }
            $value = $node->getArgs()[$methods[$method]]->value ?? null;
            if (!$value instanceof Node || !$this->isSlashCall($value)) {
                return [];
            }
            $name = substr((string) strrchr($class, '\\'), 1);
            return [
                RuleErrorBuilder::message(sprintf('%s::%s() slashes the value it is given; pass the value unslashed.', $name, $method))
                    ->identifier('siteReviews.slashedWrite')
                    ->build(),
            ];
        }
        return [];
    }

    protected function checkWriter(FuncCall $node, Scope $scope): array
    {
        $function = strtolower(ltrim($node->name->toString(), '\\'));
        if (!array_key_exists($function, static::WRITERS)) {
            return [];
        }
        $args = $node->getArgs();
        $errors = [];
        foreach (static::WRITERS[$function] as $position) {
            if (!isset($args[$position])) {
                continue;
            }
            $value = $args[$position]->value;
            if ($this->isSlashCall($value) || !$this->mayHoldBackslash($scope->getType($value))) {
                continue;
            }
            $errors[] = RuleErrorBuilder::message(sprintf('%s() unslashes argument %d; pass wp_slash() of the value.', $function, $position + 1))
                ->identifier('siteReviews.slashedWrite')
                ->build();
        }
        return $errors;
    }

    /**
     * The class of the variable, read from its type or from the class named in glsr().
     */
    protected function className(Node $var, Scope $scope): string
    {
        $names = $scope->getType($var)->getObjectClassNames();
        if (1 === count($names)) {
            return $names[0];
        }
        if (!$var instanceof FuncCall || !$var->name instanceof Name || 'glsr' !== strtolower($var->name->toString())) {
            return '';
        }
        $arg = $var->getArgs()[0]->value ?? null;
        if ($arg instanceof ClassConstFetch && $arg->class instanceof Name && $arg->name instanceof Identifier && 'class' === $arg->name->toString()) {
            return ltrim($arg->class->toString(), '\\');
        }
        if (!$arg instanceof String_) {
            return '';
        }
        $name = ltrim($arg->value, '\\');
        return str_starts_with($name, 'GeminiLabs\\') ? $name : "GeminiLabs\\SiteReviews\\{$name}"; // glsr() takes the short form
    }

    protected function isSlashCall(Node $value): bool
    {
        return $value instanceof FuncCall
            && $value->name instanceof Name
            && 'wp_slash' === strtolower(ltrim($value->name->toString(), '\\'));
    }

    /**
     * Whether a value of the type can hold a backslash: a string that isn't numeric or a known
     * constant without one, an object, or an array of such values.
     */
    protected function mayHoldBackslash(Type $type, int $depth = 0): bool
    {
        if ($depth > 8 || $type instanceof MixedType) {
            return true;
        }
        if ($type instanceof UnionType) {
            foreach ($type->getTypes() as $inner) {
                if ($this->mayHoldBackslash($inner, $depth + 1)) {
                    return true;
                }
            }
            return false;
        }
        if ($type->isArray()->yes()) {
            return $this->mayHoldBackslash($type->getIterableValueType(), $depth + 1);
        }
        $strings = $type->getConstantStrings();
        if (!empty($strings)) {
            foreach ($strings as $string) {
                if (str_contains($string->getValue(), '\\')) {
                    return true;
                }
            }
            return false;
        }
        if ($type->isNumericString()->yes()) {
            return false;
        }
        return !$type->isString()->no() || !$type->isObject()->no() || !$type->isArray()->no();
    }
}
