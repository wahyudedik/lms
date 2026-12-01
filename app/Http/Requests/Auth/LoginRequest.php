<?php

namespace App\Http\Requests\Auth;

use App\Support\LoginThrottle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * Rate limiting is handled by the named "login" rate limiter registered
     * on the POST /login route (`throttle:login`). Keeping a second limiter
     * inside this request object produced a duplicated, never-reset bucket
     * that surfaced as a hard 429 page. We therefore only dial the
     * credentials here.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authenticate(): void
    {
        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        // Successful login: reset the email+IP bucket of the named "login"
        // limiter so a student who mistyped a few times starts from zero and
        // is not punished for the rest of the minute.
        LoginThrottle::clearEmailBucket($this->input('email'), $this->ip());
    }
}
