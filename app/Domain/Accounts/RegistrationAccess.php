<?php

namespace App\Domain\Accounts;

use App\Domain\Households\InvitationLookup;

/**
 * Who may see the registration page: everyone while registration is open, otherwise only a
 * person holding a usable invitation.
 */
class RegistrationAccess
{
    public function __construct(private readonly InvitationLookup $invitations) {}

    public function allows(mixed $invitationToken): bool
    {
        if (config('comelo.registration_open')) {
            return true;
        }

        return is_string($invitationToken) && $this->invitations->findValid($invitationToken) !== null;
    }
}
