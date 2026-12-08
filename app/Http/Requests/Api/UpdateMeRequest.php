<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\ContractRequest;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class UpdateMeRequest extends ContractRequest
{
    protected function schema(): string
    {
        return 'UserUpdate';
    }

    protected function afterContract(Validator $validator): void
    {
        $email = $this->validated('email');

        if ($email === null) {
            return;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $validator->errors()->add('email', __('validation.email', ['attribute' => 'email']));
        }

        $user = $this->user();

        $password = $this->validated('current_password');

        if (! is_string($password) || ! Hash::check($password, $user->password)) {
            $validator->errors()->add('current_password', __('validation.current_password'));
        }

        if (User::where('email', Str::lower($email))->whereKeyNot($user->getKey())->exists()) {
            $validator->errors()->add('email', __('validation.unique', ['attribute' => 'email']));
        }
    }
}
