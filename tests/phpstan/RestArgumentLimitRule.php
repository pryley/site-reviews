<?php

declare(strict_types=1);

namespace GeminiLabs\SiteReviews\PhpStan;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * The PHPStan rule that makes every REST argument declare its maximum: a string needs maxLength or
 * enum, a list maxItems, an object maxProperties with additionalProperties or properties. An argument
 * is an array literal with a type key in a REST controller, a class under Controllers/Api, or a file
 * that registers a route, a REST field or a meta key; a readonly property and a schema's links are
 * never sent.
 *
 * @implements Rule<ArrayItem>
 */
class RestArgumentLimitRule implements Rule
{
    /** @var array<string, bool> */
    protected static array $isRestFile = [];

    public function getNodeType(): string
    {
        return ArrayItem::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->value instanceof Array_ || !$this->isRestFile($scope->getFile())) {
            return [];
        }
        $function = $scope->getFunction();
        if (null !== $function && 'links' === $function->getName()) {
            return []; // a schema's links describe an action's body, which WordPress doesn't validate
        }
        $schema = $this->literalItems($node->value);
        if (!array_key_exists('type', $schema) || $this->isTrue($schema['readonly'] ?? null)) {
            return [];
        }
        if (($schema['show_in_rest'] ?? null) instanceof Array_) {
            return []; // a registered meta key whose REST schema is written out under show_in_rest
        }
        $types = $this->typeNames($schema['type']);
        if (null === $types) {
            return []; // a type the rule can't read, such as a variable
        }
        $missing = [];
        if (in_array('string', $types, true) && !isset($schema['maxLength']) && !isset($schema['enum'])) {
            $missing[] = 'a string needs maxLength or enum';
        }
        if (in_array('array', $types, true) && !isset($schema['maxItems'])) {
            $missing[] = 'a list needs maxItems';
        }
        if (in_array('object', $types, true) && (!isset($schema['maxProperties']) || (!isset($schema['additionalProperties']) && !isset($schema['properties'])))) {
            $missing[] = 'an object needs maxProperties and additionalProperties or properties';
        }
        if (empty($missing)) {
            return [];
        }
        $name = $node->key instanceof String_ ? $node->key->value : 'argument';
        return [
            RuleErrorBuilder::message(sprintf('The REST argument "%s" has no maximum (%s); declare it, or ignore this line with the reason only an administrator reaches the route.', $name, implode('; ', $missing)))
                ->identifier('siteReviews.restArgumentLimit')
                ->build(),
        ];
    }

    protected function isRestFile(string $file): bool
    {
        if (!array_key_exists($file, static::$isRestFile)) {
            $path = str_replace('\\', '/', $file);
            static::$isRestFile[$file] = str_contains($path, '/plugin/Controllers/Api/')
                || 1 === preg_match('#/Rest[A-Za-z]*Controller\.php$#', $path)
                || 1 === preg_match('/\bregister_(rest_route|rest_field|post_meta|term_meta|meta)\(/', (string) file_get_contents($file));
        }
        return static::$isRestFile[$file];
    }

    protected function isTrue(?Expr $value): bool
    {
        return $value instanceof ConstFetch && 'true' === $value->name->toLowerString();
    }

    /**
     * The items of an array literal that have a string key.
     *
     * @return array<string, Expr>
     */
    protected function literalItems(Array_ $array): array
    {
        $items = [];
        foreach ($array->items as $item) {
            if ($item instanceof ArrayItem && $item->key instanceof String_) {
                $items[$item->key->value] = $item->value;
            }
        }
        return $items;
    }

    /**
     * The type names of a type value, or null when the value isn't written out.
     *
     * @return string[]|null
     */
    protected function typeNames(Expr $type): ?array
    {
        if ($type instanceof String_) {
            return [$type->value];
        }
        if (!$type instanceof Array_) {
            return null;
        }
        $names = [];
        foreach ($type->items as $item) {
            if (!$item instanceof ArrayItem || !$item->value instanceof String_) {
                return null;
            }
            $names[] = $item->value->value;
        }
        return $names;
    }
}
