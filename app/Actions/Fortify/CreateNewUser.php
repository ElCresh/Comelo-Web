<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Domain\Accounts\RegisterUser;
use App\Domain\Households\InvitationLookup;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(
        private readonly RegisterUser $registerUser,
        private readonly Request $request,
        private readonly InvitationLookup $invitations,
    ) {}

    /**
     * Validate and create a newly registered user, with their own household.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        // The /invite/{token} page keeps the token in the session; one that is no longer usable is dropped.
        $token = $this->request->hasSession() ? $this->request->session()->get('invitation_token') : null;

        if (is_string($token) && $this->invitations->findValid($token) === null) {
            $token = null;
        }

        $user = ($this->registerUser)($input, SetLocale::fromHeader($this->request), $token);

        if ($this->request->hasSession()) {
            $this->request->session()->forget('invitation_token');
        }

        return $user;
    }
}
