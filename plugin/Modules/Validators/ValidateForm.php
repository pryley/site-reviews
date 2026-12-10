<?php

namespace GeminiLabs\SiteReviews\Modules\Validators;

use GeminiLabs\SiteReviews\Arguments;
use GeminiLabs\SiteReviews\Contracts\CommandContract;
use GeminiLabs\SiteReviews\Contracts\FormContract;
use GeminiLabs\SiteReviews\Contracts\ValidatorContract;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Request;

class ValidateForm
{
    protected CommandContract $command;
    protected Request $request;

    public function __construct()
    {
        glsr()->sessionPluck('form_blacklisted');
        glsr()->sessionPluck('form_errors');
        glsr()->sessionPluck('form_invalid');
        glsr()->sessionPluck('form_message');
        glsr()->sessionPluck('form_success');
    }

    public function result(): Arguments
    {
        return glsr()->args([
            'blacklisted' => glsr()->session()->cast('form_blacklisted', 'bool'),
            'errors' => glsr()->session()->array('form_errors'),
            'failed' => glsr()->session()->cast('form_invalid', 'bool'),
            'message' => glsr()->session()->cast('form_message', 'string'),
        ]);
    }

    public function isValid(): bool
    {
        if (false === $this->result()->failed) {
            glsr()->sessionClear();
            return true;
        }
        return false;
    }

    public function validate(CommandContract $command, ?array $validators = null, ?FormContract $form = null): static
    {
        $this->command = $command;
        $this->request = $command->request();
        foreach ($this->validators($validators) as $className) {
            try {
                $validator = new \ReflectionClass($className);
            } catch (\ReflectionException $e) {
                glsr_log()->error("Validator not found [$className]");
                continue;
            }
            if (!$validator->implementsInterface(ValidatorContract::class)) {
                glsr_log()->error("Validator implementation invalid [$className]");
                continue;
            }
            $args = [
                'form' => $form,
                'request' => $this->request,
            ];
            $this->request = glsr($className, $args)->validate()->request();
        }
        return $this;
    }

    protected function validators(?array $validators = null): array
    {
        $validators ??= [ // order is intentional
            LengthValidator::class,
            SignatureValidator::class,
            HoneypotValidator::class,
            AkismetValidator::class,
            FriendlycaptchaValidator::class,
            FriendlycaptchaV2Validator::class,
            HcaptchaValidator::class,
            ProcaptchaValidator::class,
            RecaptchaV2InvisibleValidator::class,
            RecaptchaV3Validator::class,
            TurnstileValidator::class,
        ];
        return glsr()->filterArray('validators', $validators, $this->command);
    }
}
