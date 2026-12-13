<?php

namespace GeminiLabs\SiteReviews\Modules;

use GeminiLabs\SiteReviews\Arguments;
use GeminiLabs\SiteReviews\Contracts\CommandContract;
use GeminiLabs\SiteReviews\Contracts\FormContract;
use GeminiLabs\SiteReviews\Contracts\ValidatorContract;
use GeminiLabs\SiteReviews\Modules\Validators\AkismetValidator;
use GeminiLabs\SiteReviews\Modules\Validators\BlacklistValidator;
use GeminiLabs\SiteReviews\Modules\Validators\FriendlycaptchaV2Validator;
use GeminiLabs\SiteReviews\Modules\Validators\FriendlycaptchaValidator;
use GeminiLabs\SiteReviews\Modules\Validators\HcaptchaValidator;
use GeminiLabs\SiteReviews\Modules\Validators\HoneypotValidator;
use GeminiLabs\SiteReviews\Modules\Validators\LengthValidator;
use GeminiLabs\SiteReviews\Modules\Validators\ProcaptchaValidator;
use GeminiLabs\SiteReviews\Modules\Validators\RecaptchaV2InvisibleValidator;
use GeminiLabs\SiteReviews\Modules\Validators\RecaptchaV3Validator;
use GeminiLabs\SiteReviews\Modules\Validators\SignatureValidator;
use GeminiLabs\SiteReviews\Modules\Validators\TurnstileValidator;
use GeminiLabs\SiteReviews\Request;

class Validator
{
    protected bool $blacklisted = false;
    protected CommandContract $command;
    protected array $errors = [];
    protected string $message = '';
    protected Request $request;
    protected bool $valid = false;

    public function __construct()
    {
        glsr()->sessionPluck('form_errors');
        glsr()->sessionPluck('form_invalid');
        glsr()->sessionPluck('form_message');
        glsr()->sessionPluck('form_success');
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    public function result(): Arguments
    {
        return glsr()->args([
            'blacklisted' => $this->blacklisted,
            'errors' => $this->errors,
            'failed' => !$this->valid,
            'message' => $this->message,
        ]);
    }

    public function validate(CommandContract $command, ?array $validators = null, ?FormContract $form = null): static
    {
        $this->command = $command;
        $this->request = $command->request();
        $this->valid = true;
        foreach ($this->validators($validators) as $className) {
            $validator = $this->validator($className, $form);
            if (null === $validator) {
                continue;
            }
            if (!$validator->validate()->isValid()) {
                $this->errors = $validator->errors();
                $this->message = $validator->message();
                $this->valid = false;
                break;
            }
            if ($validator instanceof BlacklistValidator) {
                $this->blacklisted = $validator->isBlacklisted();
            }
            $this->request = $validator->request();
        }
        $this->saveToSession();
        return $this;
    }

    protected function saveToSession(): void
    {
        if ($this->valid) {
            glsr()->sessionClear();
            return;
        }
        glsr()->sessionSet('form_errors', $this->errors);
        glsr()->sessionSet('form_invalid', true);
        glsr()->sessionSet('form_message', $this->message);
        glsr()->sessionSet('form_values', $this->request->toArray());
    }

    protected function validator(string $className, ?FormContract $form): ?ValidatorContract
    {
        try {
            $reflection = new \ReflectionClass($className);
        } catch (\ReflectionException $e) {
            glsr_log()->error("Validator not found [$className]");
            return null;
        }
        if (!$reflection->implementsInterface(ValidatorContract::class)) {
            glsr_log()->error("Validator implementation invalid [$className]");
            return null;
        }
        return glsr($className, [
            'form' => $form,
            'request' => $this->request,
        ]);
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
