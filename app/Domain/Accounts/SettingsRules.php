<?php

namespace App\Domain\Accounts;

use App\Domain\Contract\ContractValidator;
use DateTimeZone;

/**
 * The rules of the personal settings, shared by the API (PUT /me/settings) and the web pages:
 * the Settings schema of the contract plus what a schema cannot express.
 */
class SettingsRules
{
    public function __construct(private readonly ContractValidator $contract) {}

    /**
     * Validates a full settings body.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, list<string>> Messages keyed by field; empty when the settings are valid.
     */
    public function errors(array $settings): array
    {
        $result = $this->contract->validate($settings, 'Settings');

        if (! $result->valid) {
            return $result->errors;
        }

        $zone = $this->timezoneError($settings['timezone'] ?? null);

        return $zone === null ? [] : ['timezone' => [$zone]];
    }

    /**
     * The message for a time zone that is not an accepted identifier (IANA names and their backward-compatible aliases), or null when it is one.
     */
    public function timezoneError(mixed $timezone): ?string
    {
        return in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            ? null
            : __('validation.timezone', ['attribute' => 'timezone']);
    }
}
