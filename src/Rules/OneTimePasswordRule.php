<?php

namespace Spatie\OneTimePasswords\Rules;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Validation\ValidationRule;
use Spatie\OneTimePasswords\Actions\ConsumeOneTimePasswordAction;
use Spatie\OneTimePasswords\Support\Config;

class OneTimePasswordRule implements ValidationRule
{
    public function __construct(protected Authenticatable $user) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $action = Config::getAction('consume_one_time_password', ConsumeOneTimePasswordAction::class);

        $result = $action->execute($this->user, $value, request());

        if ($result->isOk()) {
            return;
        }

        $fail($result->validationMessage());
    }
}
