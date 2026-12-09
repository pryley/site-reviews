<?php

declare(strict_types=1);

namespace GeminiLabs\SiteReviews\PhpStan;

use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * The PHPStan rule that keeps decoded text from being printed as HTML. Text::decode() and
 * Text::attribute() return decoded text. The rule reports a call that decodes another way, and a
 * call to either of them or to a Tag Processor's get_attribute() or get_modifiable_text() in a
 * file the configuration doesn't list.
 *
 * @implements Rule<CallLike>
 */
class DecodedTextRule implements Rule
{
    /** @var string[] the methods of WP_HTML_Decoder that return decoded text */
    public const DECODER_METHODS = ['decode', 'decode_attribute', 'decode_text_node'];

    /** @var string[] */
    public const DECODERS = ['html_entity_decode', 'htmlspecialchars_decode', 'wp_specialchars_decode'];

    /** @var string[] the methods of a Tag Processor that return decoded text */
    public const PROCESSOR_METHODS = ['get_attribute', 'get_modifiable_text'];

    public const TEXT = 'GeminiLabs\SiteReviews\Helpers\Text';

    public const TEXT_FILE = 'plugin/Helpers/Text.php'; // where text is decoded

    /** @var string[] the methods of Text that return decoded text */
    public const TEXT_METHODS = ['attribute', 'decode'];

    /** @var string[] */
    protected array $attributeFiles;

    /** @var string[] */
    protected array $decodeFiles;

    /**
     * @param string[] $attributeFiles the files that may read a Tag Processor's attribute, as the end of their path
     * @param string[] $decodeFiles    the files that may call Text::decode() or Text::attribute(), as the end of their path
     */
    public function __construct(array $attributeFiles = [], array $decodeFiles = [])
    {
        $this->attributeFiles = $attributeFiles;
        $this->decodeFiles = $decodeFiles;
    }

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $message = $this->message($node, $scope);
        if ('' === $message) {
            return [];
        }
        return [
            RuleErrorBuilder::message($message)->identifier('siteReviews.decodedText')->build(),
        ];
    }

    /**
     * @param string[] $files
     */
    protected function isListed(Scope $scope, array $files): bool
    {
        $file = $scope->isInTrait() ? (string) $scope->getTraitReflection()->getFileName() : $scope->getFile();
        $path = str_replace('\\', '/', $file);
        foreach ($files as $file) {
            if (str_ends_with($path, $file)) {
                return true;
            }
        }
        return false;
    }

    protected function isMethodOf(MethodCall $node, Scope $scope, string $class): bool
    {
        return (new ObjectType($class))->isSuperTypeOf($scope->getType($node->var))->yes();
    }

    /**
     * What the call does wrong, or nothing.
     */
    protected function message(Node $node, Scope $scope): string
    {
        if ($node instanceof FuncCall && $node->name instanceof Name) {
            return $this->messageOfFunction(strtolower(ltrim($node->name->toString(), '\\')), $scope);
        }
        if ($node instanceof StaticCall && $node->class instanceof Name && $node->name instanceof Identifier) {
            return $this->messageOfStaticCall(ltrim($node->class->toString(), '\\'), $node->name->toString(), $scope);
        }
        if ($node instanceof MethodCall && $node->name instanceof Identifier) {
            return $this->messageOfMethod($node, $node->name->toString(), $scope);
        }
        return '';
    }

    protected function messageOfFunction(string $function, Scope $scope): string
    {
        if (!in_array($function, static::DECODERS, true) || $this->isListed($scope, [static::TEXT_FILE])) {
            return '';
        }
        return sprintf('%s() returns decoded text as a string; decode with Text::decode().', $function);
    }

    protected function messageOfMethod(MethodCall $node, string $method, Scope $scope): string
    {
        if (in_array($method, static::PROCESSOR_METHODS, true) && $this->isMethodOf($node, $scope, 'WP_HTML_Tag_Processor')) {
            return $this->isListed($scope, array_merge($this->attributeFiles, [static::TEXT_FILE]))
                ? ''
                : sprintf('%s() returns decoded text as a string; read the attribute with Text::attribute().', $method);
        }
        return '';
    }

    protected function messageOfStaticCall(string $class, string $method, Scope $scope): string
    {
        if (static::TEXT === $class && in_array($method, static::TEXT_METHODS, true)) {
            return $this->isListed($scope, array_merge($this->decodeFiles, [static::TEXT_FILE]))
                ? ''
                : sprintf('Text::%s() returns decoded text and is called in a file the rule does not list.', $method);
        }
        if ('WP_HTML_Decoder' !== $class || !in_array($method, static::DECODER_METHODS, true) || $this->isListed($scope, [static::TEXT_FILE])) {
            return '';
        }
        return sprintf('WP_HTML_Decoder::%s() returns decoded text as a string; decode with Text::decode().', $method);
    }
}
