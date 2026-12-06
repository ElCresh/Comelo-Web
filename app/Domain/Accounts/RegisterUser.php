<?php

namespace App\Domain\Accounts;

use App\Concerns\ProfileValidationRules;
use App\Domain\Households\CreateHousehold;
use App\Exceptions\CodedHttpException;
use App\Models\User;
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

    public function __construct(private readonly CreateHousehold $createHousehold) {}

    /**
     * @param  array<string, mixed>  $input  name, email, password.
     * @param  string  $locale  The person's language ("en" or "it").
     * @param  string|null  $invitationToken  Token of an invitation to join a household.
     *
     * @throws CodedHttpException 403 registration_closed.
     * @throws ValidationException
     */
    public function __invoke(array $input, string $locale, ?string $invitationToken = null): User
    {
        if (! config('entro.registration_open')) {
            // No invitation can be accepted yet, so a closed registration admits nobody.
            throw new CodedHttpException(403, 'registration_closed');
        }

        if ($invitationToken !== null) {
            throw ValidationException::withMessages([
                'invitation_token' => __('entro.invitations.invalid'),
            ]);
        }

        if (is_string($input['email'] ?? null)) {
            $input['email'] = Str::lower($input['email']);
        }

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => ['required', 'string', Password::default()],
        ])->validate();

        return DB::transaction(function () use ($input, $locale): User {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
                'locale' => $locale,
            ]);

            ($this->createHousehold)($user, __('entro.households.default_name', [], $locale), $locale);

            return $user;
        });
    }
}
