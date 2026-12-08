<?php

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Domain\Households\DeleteAccount;
use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    use PasswordValidationRules, ProfileValidationRules;

    public string $name = '';

    public string $email = '';

    /**
     * The password that confirms the deletion of the account.
     */
    public string $password = '';

    public bool $saved = false;

    public bool $verificationSent = false;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['name', 'email'], true)) {
            $this->saved = false;
        }
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->saved = true;
        $this->verificationSent = false;
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirect(route('home'), navigate: true);

            return;
        }

        $user->sendEmailVerificationNotification();

        $this->verificationSent = true;
    }

    /**
     * Delete the account with the same rules as the API: owners hand their households over, or
     * delete them when nobody else is left.
     */
    public function deleteAccount(DeleteAccount $deleteAccount): void
    {
        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        $user = Auth::user();

        $deleteAccount($user);

        // Not the guard's logout(): it saves the user to rotate the remember token, which would
        // write the deleted row again.
        Auth::forgetUser();
        Cookie::queue(Cookie::forget(Auth::guard()->getRecallerName()));
        Session::invalidate();
        Session::regenerateToken();

        $this->redirect('/');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    /**
     * Whether deleting the account would leave the instance without administrators.
     */
    #[Computed]
    public function isLastAdmin(): bool
    {
        return Auth::user()->is_admin && User::where('is_admin', true)->count() === 1;
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! $this->hasUnverifiedEmail;
    }

    public function render()
    {
        return $this->view()
            ->layout('layouts::settings', ['active' => 'account'])
            ->title(__('Account'));
    }
};
?>

<main class="comelo-settings-page" x-data="{ open: false }">
    <h2 class="comelo-settings-page__title">{{ __('Account') }}</h2>

    <section class="comelo-settings-section" aria-labelledby="profile-title">
        <h3 id="profile-title" class="comelo-settings-section__title">{{ __('Profile') }}</h3>
        <p class="comelo-settings-section__text">{{ __('Update your name and email address') }}</p>

        <form wire:submit="updateProfileInformation" class="comelo-settings-section" novalidate>
            <x-comelo.field
                name="name"
                :label="__('Name')"
                wire:model="name"
                :error="$errors->first('name')"
                required
                autocomplete="name"
            />

            <x-comelo.field
                name="email"
                type="email"
                :label="__('Email')"
                wire:model="email"
                :error="$errors->first('email')"
                required
                autocomplete="email"
            />

            @if ($this->hasUnverifiedEmail)
                <x-comelo.notice type="warning">
                    {{ __('Your email address is unverified.') }}
                    <button type="button" class="comelo-door__link comelo-focus" wire:click="resendVerificationNotification">{{ __('Click here to re-send the verification email.') }}</button>
                </x-comelo.notice>
            @endif

            @if ($verificationSent)
                <x-comelo.notice type="info">{{ __('A new verification link has been sent to your email address.') }}</x-comelo.notice>
            @endif

            <div class="comelo-settings-section__actions">
                <x-comelo.button variant="primary" type="submit" data-test="update-profile-button">{{ __('Save') }}</x-comelo.button>
            </div>

            <div role="status">
                @if ($saved)
                    <x-comelo.notice type="info">{{ __('Saved.') }}</x-comelo.notice>
                @endif
            </div>
        </form>
    </section>

    @if ($this->showDeleteUser)
        <section class="comelo-settings-section" aria-labelledby="delete-title">
            <h3 id="delete-title" class="comelo-settings-section__title">{{ __('Delete account') }}</h3>
            <p class="comelo-settings-section__text">{{ __('Delete your account and all of its resources') }}</p>

            @if ($this->isLastAdmin)
                <x-comelo.notice type="warning">{{ __('This instance will have no administrators.') }}</x-comelo.notice>
            @endif

            <form class="comelo-settings-section" x-on:submit.prevent="open = true" novalidate>
                <x-comelo.field
                    name="password"
                    type="password"
                    :label="__('Password')"
                    :hint="__('Enter your password to confirm.')"
                    wire:model="password"
                    :error="$errors->first('password')"
                    autocomplete="current-password"
                />

                <div class="comelo-settings-section__actions">
                    <x-comelo.button variant="danger" type="submit" data-test="delete-user-button">{{ __('Delete account') }}</x-comelo.button>
                </div>
            </form>

            <x-comelo.confirm-sheet
                id="delete-account"
                :title="__('Delete your account?')"
                :message="__('Your account will be deleted for good and this cannot be undone. A household where you are the only member is deleted with everything in it. In a household with other members where you are the owner, ownership passes to the member who joined first.')"
                :confirm-label="__('Delete account')"
                danger
                wire:click="deleteAccount"
                x-on:click="open = false"
                data-test="confirm-delete-user-button"
            />
        </section>
    @endif
</main>
