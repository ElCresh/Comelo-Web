<?php

namespace App\Domain\Accounts;

use App\Concerns\ProfileValidationRules;
use App\Domain\Households\AcceptInvitation;
use App\Domain\Households\CreateHousehold;
use App\Domain\Households\InvitationLookup;
use App\Exceptions\CodedHttpException;
use App\Models\User;
use DateTimeZone;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Creates an account with its own household ("My home" in the person's language),
 * for both the API and the web registration form.
 */
class RegisterUser
{
    use ProfileValidationRules;

    public function __construct(
        private readonly CreateHousehold $createHousehold,
        private readonly AcceptInvitation $acceptInvitation,
        private readonly InvitationLookup $invitations,
    ) {}

    /**
     * @param  array<string, mixed>  $input  name, email, password.
     * @param  string  $locale  The person's language ("en" or "it").
     * @param  string|null  $invitationToken  Token of an invitation to join a household.
     * @param  string|null  $timezone  time zone identifier proposed by the browser (aliases such as Asia/Calcutta included); anything else becomes UTC.
     *
     * @throws CodedHttpException 403 registration_closed.
     * @throws ValidationException
     */
    public function __invoke(array $input, string $locale, ?string $invitationToken = null, ?string $timezone = null): User
    {
        $open = (bool) config('entro.registration_open');
        $invitationToken = $invitationToken === '' ? null : $invitationToken;
        $usable = $invitationToken !== null && $this->invitations->findValid($invitationToken) !== null;

        // A closed registration admits only people with a usable invitation.
        if (! $open && ! $usable) {
            throw new CodedHttpException(403, 'registration_closed');
        }

        if ($invitationToken !== null && ! $usable) {
            throw $this->invalidInvitation();
        }

        if (is_string($input['email'] ?? null)) {
            $input['email'] = Str::lower($input['email']);
        }

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => ['required', 'string', Password::default()],
        ])->validate();

        $timezone = in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) ? $timezone : 'UTC';

        return DB::transaction(function () use ($input, $locale, $timezone, $invitationToken, $open): User {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
                'locale' => $locale,
                'timezone' => $timezone,
            ]);

            ($this->createHousehold)($user, __('entro.households.default_name', [], $locale), $locale);

            if ($invitationToken !== null) {
                try {
                    ($this->acceptInvitation)($user, $invitationToken);
                } catch (ModelNotFoundException) {
                    // Used or revoked since the check; the transaction rolls back.
                    throw $open ? $this->invalidInvitation() : new CodedHttpException(403, 'registration_closed');
                }
            }

            return $user;
        });
    }

    private function invalidInvitation(): ValidationException
    {
        return ValidationException::withMessages(['invitation_token' => __('entro.invitations.invalid')]);
    }
}
