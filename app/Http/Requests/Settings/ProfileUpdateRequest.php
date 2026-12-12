<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (config('fortify.lowercase_usernames') && is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = $this->profileRules($this->user()->id);

        // Replacing a confirmed address takes the password too, so an open
        // session on someone else's computer cannot move the account.
        if ($this->changesConfirmedEmail()) {
            $rules['current_password'] = ['required', 'string', 'current_password'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Enter your password to change your email address.',
            'current_password.current_password' => 'That password is not right.',
        ];
    }

    public function changesConfirmedEmail(): bool
    {
        $user = $this->user();

        return $user->email_verified_at !== null
            && is_string($this->input('email'))
            && Str::lower($this->input('email')) !== Str::lower($user->email);
    }
}
