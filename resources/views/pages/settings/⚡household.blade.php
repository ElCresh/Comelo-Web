<?php

use App\Domain\Contract\ContractValidator;
use App\Domain\Households\CancelInvitation;
use App\Domain\Households\CreateInvitation;
use App\Domain\Households\DeleteHousehold;
use App\Domain\Households\HouseholdFor;
use App\Domain\Households\PendingInvitations;
use App\Domain\Households\RemoveMemberAs;
use App\Domain\Households\RenameHousehold;
use App\Domain\Households\RequireOwner;
use App\Domain\Households\SetNotificationsMuted;
use App\Domain\Households\TransferOwnership;
use App\Exceptions\CodedHttpException;
use App\Models\Household;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

new class extends Component {
    /**
     * The household of the page. Every action loads it again for the signed-in person: a person
     * who is not a member gets a 404 whatever this value says.
     */
    #[Locked]
    public string $householdId = '';

    /**
     * The invitation link, kept only for the response that creates it: the server stores nothing
     * but a hash, so the link cannot be shown again.
     */
    #[Locked]
    public ?string $invitationUrl = null;

    #[Locked]
    public string $error = '';

    #[Locked]
    public bool $saved = false;

    public string $name = '';

    public bool $muted = false;

    public function mount(string $household): void
    {
        $household = app(HouseholdFor::class)(Auth::user(), $household);

        $this->householdId = $household->getKey();
        $this->name = $household->name;
        $this->muted = (bool) $household->pivot->notifications_muted;
    }

    /**
     * Each request starts without the one-time link and the messages of the previous one.
     */
    public function hydrate(): void
    {
        $this->invitationUrl = null;
        $this->error = '';
        $this->saved = false;
    }

    public function rename(ContractValidator $contract, RenameHousehold $rename): void
    {
        $this->attempt(function () use ($contract, $rename): void {
            $household = $this->loadHousehold();
            app(RequireOwner::class)($household, Auth::user());

            $name = trim($this->name);

            $this->resetErrorBag();

            $result = $contract->validate(['name' => $name], 'HouseholdUpdate');

            if (! $result->valid) {
                $this->addError('name', $result->errors['name'][0] ?? __('The name is not valid.'));

                return;
            }

            $rename($household, $name);

            $this->name = $name;
            $this->saved = true;
        });
    }

    public function removeMember(int $userId, RemoveMemberAs $removeMember): void
    {
        $this->attempt(function () use ($userId, $removeMember): void {
            // Leaving has its own action, its own confirmation and its own redirect.
            if ($userId === Auth::id()) {
                throw new CodedHttpException(403, 'forbidden');
            }

            $removeMember($this->loadHousehold(), Auth::user(), $userId);
        });
    }

    public function transferOwnership(int $userId, TransferOwnership $transfer): void
    {
        $this->attempt(function () use ($userId, $transfer): void {
            $household = $this->loadHousehold();
            app(RequireOwner::class)($household, Auth::user());

            $transfer($household, Auth::id(), $userId);
        });
    }

    public function leave(RemoveMemberAs $removeMember): void
    {
        $this->attempt(function () use ($removeMember): void {
            $removeMember($this->loadHousehold(), Auth::user(), Auth::id());

            $this->redirect(route('settings.households'), navigate: true);
        });
    }

    public function deleteHousehold(DeleteHousehold $delete): void
    {
        $this->attempt(function () use ($delete): void {
            $household = $this->loadHousehold();
            app(RequireOwner::class)($household, Auth::user());

            $delete($household);

            $this->redirect(route('settings.households'), navigate: true);
        });
    }

    public function createInvitation(CreateInvitation $create): void
    {
        $this->attempt(function () use ($create): void {
            $household = $this->loadHousehold();
            app(RequireOwner::class)($household, Auth::user());

            ['token' => $token] = $create($household, Auth::user());

            $this->invitationUrl = rtrim(config('app.url'), '/').'/invite/'.$token;
        });
    }

    public function cancelInvitation(string $invitationId, CancelInvitation $cancel): void
    {
        $this->attempt(function () use ($invitationId, $cancel): void {
            $household = $this->loadHousehold();
            app(RequireOwner::class)($household, Auth::user());

            try {
                $cancel($household, $invitationId);
            } catch (NotFoundHttpException) {
                // Already used, cancelled or expired: the list below shows what is left.
            }
        });
    }

    /**
     * Mute or unmute the notifications of this household, for the signed-in person only.
     */
    public function updatedMuted(SetNotificationsMuted $setMuted): void
    {
        $setMuted(Auth::user(), $this->loadHousehold(), $this->muted);
    }

    /**
     * The household for the signed-in person, read again on every call.
     */
    private function loadHousehold(): Household
    {
        return app(HouseholdFor::class)(Auth::user(), $this->householdId);
    }

    /**
     * Run an action; a refusal with a code (not the owner, the last member...) becomes a notice.
     */
    private function attempt(callable $action): void
    {
        try {
            $action();
        } catch (CodedHttpException $exception) {
            $this->error = $exception->getMessage();
        } catch (ValidationException $exception) {
            $this->error = (string) collect($exception->errors())->flatten()->first();
        }
    }

    public function render()
    {
        $household = $this->loadHousehold();
        $isOwner = $household->pivot->role === 'owner';
        $members = $household->members()->orderByPivot('joined_at')->orderBy('users.id')->get();

        return $this->view([
            'household' => $household,
            'isOwner' => $isOwner,
            'isLastMember' => $members->count() === 1,
            // Who becomes the owner if the owner leaves: the first to join, as RemoveMember decides.
            'nextOwner' => $isOwner ? $members->first(fn ($member) => ! $member->is(Auth::user())) : null,
            'members' => $members,
            'invitations' => $isOwner ? app(PendingInvitations::class)($household) : collect(),
        ])
            ->layout('layouts::settings', [
                'active' => 'households',
                'backTo' => [route('settings.households'), __('Households')],
            ])
            ->title(__('Household'));
    }
};
?>

<main class="entro-settings-page" x-data="{ leaveOpen: false, deleteOpen: false }">
    <h2 class="entro-settings-page__title">{{ $household->name }}</h2>

    <div role="status">
        @if ($saved)
            <x-entro.notice type="info">{{ __('Saved.') }}</x-entro.notice>
        @endif
    </div>

    @if ($error !== '')
        <x-entro.notice type="error" data-test="household-error">{{ $error }}</x-entro.notice>
    @endif

    @if ($isOwner)
        <section class="entro-settings-section" aria-labelledby="rename-title">
            <h3 id="rename-title" class="entro-settings-section__title">{{ __('Name') }}</h3>

            <form wire:submit="rename" class="entro-settings-section" novalidate data-test="rename-household">
                <x-entro.field
                    name="name"
                    id="household-name"
                    :label="__('Household name')"
                    wire:model="name"
                    :error="$errors->first('name')"
                    required
                    maxlength="100"
                    autocomplete="off"
                />

                <div class="entro-settings-section__actions">
                    <x-entro.button variant="primary" type="submit">{{ __('Save') }}</x-entro.button>
                </div>
            </form>
        </section>
    @endif

    <section class="entro-settings-section" aria-labelledby="members-title">
        <h3 id="members-title" class="entro-settings-section__title">{{ __('Members') }}</h3>

        <ul class="entro-settings-list">
            @foreach ($members as $member)
                @php
                    $isYou = $member->is(auth()->user());
                    $subtitle = ($member->pivot->role === 'owner' ? __('Owner') : __('Member')).($isYou ? ' · '.__('You') : '');
                @endphp
                <li x-data="{ removeOpen: false, transferOpen: false }">
                    <x-entro.list-row :title="$member->name" :subtitle="$subtitle">
                        @if ($isOwner && ! $isYou)
                            <x-slot:actions>
                                <x-entro.button type="button" x-on:click="transferOpen = true" data-test="make-owner">{{ __('Make owner') }}<span class="entro-sr-only"> {{ $member->name }}</span></x-entro.button>
                                <x-entro.button type="button" variant="danger" x-on:click="removeOpen = true" data-test="remove-member">{{ __('Remove') }}<span class="entro-sr-only"> {{ $member->name }}</span></x-entro.button>
                            </x-slot:actions>
                        @endif
                    </x-entro.list-row>

                    @if ($isOwner && ! $isYou)
                        <x-entro.confirm-sheet
                            :id="'transfer-'.$member->id"
                            show="transferOpen"
                            :title="__('Make this person the owner?')"
                            :message="__('Make :name the owner of :household? You become a regular member and cannot undo it yourself.', ['name' => $member->name, 'household' => $household->name])"
                            :confirm-label="__('Make owner')"
                            wire:click="transferOwnership({{ $member->id }})"
                            x-on:click="transferOpen = false"
                            data-test="confirm-make-owner"
                        />

                        <x-entro.confirm-sheet
                            :id="'remove-'.$member->id"
                            show="removeOpen"
                            :title="__('Remove this member?')"
                            :message="__('Remove :name from :household? They lose access to everything in it.', ['name' => $member->name, 'household' => $household->name])"
                            :confirm-label="__('Remove')"
                            danger
                            wire:click="removeMember({{ $member->id }})"
                            x-on:click="removeOpen = false"
                            data-test="confirm-remove-member"
                        />
                    @endif
                </li>
            @endforeach
        </ul>
    </section>

    @if ($isOwner)
        <section class="entro-settings-section" aria-labelledby="invitations-title">
            <h3 id="invitations-title" class="entro-settings-section__title">{{ __('Invitations') }}</h3>
            <p class="entro-settings-section__text">{{ __('Create a link and send it to the person you want to invite. It works once and expires after :days days. It is shown only once: create another if you lose it.', ['days' => CreateInvitation::VALID_DAYS]) }}</p>

            <div class="entro-settings-section__actions">
                <x-entro.button type="button" wire:click="createInvitation" data-test="create-invitation">{{ __('Create invitation link') }}</x-entro.button>
            </div>

            @if ($invitationUrl !== null)
                <div class="entro-settings-section" x-data="{ copied: false }" data-test="new-invitation">
                    <x-entro.field
                        name="invitation-link"
                        id="invitation-link"
                        :label="__('Invitation link')"
                        :hint="__('Copy it now: it will not be shown again.')"
                        :value="$invitationUrl"
                        x-ref="link"
                        readonly
                        autocomplete="off"
                        x-on:focus="$el.select()"
                    />
                    <div class="entro-settings-section__actions">
                        <x-entro.button
                            type="button"
                            variant="primary"
                            data-test="copy-invitation"
                            x-on:click="const link = $refs.link; link.select(); (navigator.clipboard ? navigator.clipboard.writeText(link.value) : Promise.reject()).catch(() => document.execCommand('copy')).finally(() => copied = true)"
                        >{{ __('Copy') }}</x-entro.button>
                    </div>
                    <p class="entro-settings-section__text" role="status"><span x-show="copied" x-cloak>{{ __('Copied.') }}</span></p>
                </div>
            @endif

            @if ($invitations->isNotEmpty())
                <ul class="entro-settings-list" data-test="pending-invitations">
                    @foreach ($invitations as $invitation)
                        <li>
                            <x-entro.list-row
                                :title="__('Pending invitation')"
                                :subtitle="__('Expires :date', ['date' => $invitation->expires_at->timezone(auth()->user()->timezone)->isoFormat('LLL')])"
                            >
                                <x-slot:actions>
                                    <x-entro.button type="button" wire:click="cancelInvitation('{{ $invitation->id }}')" data-test="cancel-invitation">{{ __('Cancel') }}<span class="entro-sr-only"> {{ __('invitation') }}</span></x-entro.button>
                                </x-slot:actions>
                            </x-entro.list-row>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <section class="entro-settings-section" aria-labelledby="household-notifications-title">
        <h3 id="household-notifications-title" class="entro-settings-section__title">{{ __('Notifications') }}</h3>

        <x-entro.switch
            name="muted"
            id="household-muted"
            :label="__('Mute notifications for this household')"
            :hint="__('Only you are affected; the other members keep theirs.')"
            :checked="$muted"
            wire:model.live="muted"
            data-test="notifications-muted"
        />
    </section>

    <section class="entro-settings-section" aria-labelledby="household-leave-title">
        <h3 id="household-leave-title" class="entro-settings-section__title">{{ $isLastMember ? __('Delete household') : __('Leave or delete') }}</h3>

        @if ($isLastMember)
            <p id="leave-household-hint" class="entro-settings-section__text">{{ __('You are the only member, so you cannot leave. Use "Delete the household" instead.') }}</p>
        @endif

        <div class="entro-settings-section__actions">
            <x-entro.button
                type="button"
                x-on:click="leaveOpen = true"
                data-test="leave-household"
                :disabled="$isLastMember"
                :aria-describedby="$isLastMember ? 'leave-household-hint' : null"
            >{{ __('Leave household') }}</x-entro.button>
            @if ($isOwner)
                <x-entro.button type="button" variant="danger" x-on:click="deleteOpen = true" data-test="delete-household">{{ $isLastMember ? __('Delete the household') : __('Delete household') }}</x-entro.button>
            @endif
        </div>

        @unless ($isLastMember)
            <x-entro.confirm-sheet
                id="leave-household"
                show="leaveOpen"
                :title="__('Leave this household?')"
                :message="$nextOwner === null
                    ? __('Leave :household? You lose access to everything in it.', ['household' => $household->name])
                    : __('Leave :household? You lose access to everything in it. :name becomes the owner.', ['household' => $household->name, 'name' => $nextOwner->name])"
                :confirm-label="__('Leave household')"
                danger
                wire:click="leave"
                x-on:click="leaveOpen = false"
                data-test="confirm-leave-household"
            />
        @endunless

        @if ($isOwner)
            <x-entro.confirm-sheet
                id="delete-household"
                show="deleteOpen"
                :title="__('Delete this household?')"
                :message="__('Delete :household? All its members lose access and everything in it is deleted. This cannot be undone.', ['household' => $household->name])"
                :confirm-label="__('Delete household')"
                danger
                wire:click="deleteHousehold"
                x-on:click="deleteOpen = false"
                data-test="confirm-delete-household"
            />
        @endif
    </section>
</main>
