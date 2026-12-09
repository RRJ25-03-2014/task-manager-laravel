<?php

namespace App\Http\Requests\Auth;

use App\Services\CaptchaService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::min(8)->letters()->mixedCase()->numbers()->symbols(),
            ],
            'captcha_id' => ['required', 'string'],
            'captcha_code' => ['required', 'string', 'size:6'],
        ];
    }

    public function messages(): array
    {
        return [
            'captcha_code.size' => 'The captcha code must be 6 characters.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['captcha_id', 'captcha_code'])) {
                    return;
                }

                $captchaService = app(CaptchaService::class);
                $valid = $captchaService->verify(
                    (string) $this->input('captcha_id'),
                    (string) $this->input('captcha_code')
                );

                if (! $valid) {
                    $validator->errors()->add('captcha_code', 'Invalid or expired captcha code.');
                }
            },
        ];
    }
}
