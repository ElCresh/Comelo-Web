<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Domain\Accounts\RegisterUser;
use App\Domain\Households\InvitationLookup;
use App\Domain\Pantry\ActiveHousehold;
use App\Exceptions\CodedHttpException;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(
        private readonly RegisterUser $registerUser,
        private readonly Request $request,
        private readonly InvitationLookup $invitations,
        private readonly ActiveHousehold $activeHousehold,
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
        $hadToken = is_string($token);
        $invitation = $hadToken ? $this->invitations->findValid($token) : null;

        if ($invitation === null) {
            $token = null;
        }

        $timezone = is_string($input['timezone'] ?? null) ? $input['timezone'] : null;

        try {
            $user = ($this->registerUser)($input, SetLocale::fromHeader($this->request), $token, $timezone);
        } catch (CodedHttpException $e) {
            // The invitation that opened the form ran out before it was sent: show it on the form.
            if ($hadToken && $e->errorCode === 'registration_closed') {
                throw ValidationException::withMessages(['email' => $e->getMessage()]);
            }

            throw $e;
        }

        if ($invitation !== null) {
            // Land in the pantry of the household that was joined.
            $this->activeHousehold->remember($user, $invitation->household);
        }

        if ($this->request->hasSession()) {
            $this->request->session()->forget('invitation_token');
        }

        return $user;
    }
}
