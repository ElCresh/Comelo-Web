<?php

namespace App\Domain\Accounts;

use DateTimeZone;

/**
 * Time zone names the accounts accept. Browsers may still report a legacy name (Asia/Calcutta);
 * whether the host's tz database lists it varies, so those names are mapped explicitly to the
 * current one and only the current names are stored.
 */
class TimeZones
{
    /**
     * Legacy name => current name.
     *
     * @var array<string, string>
     */
    private const ALIASES = [
        'Asia/Calcutta' => 'Asia/Kolkata',
        'Asia/Saigon' => 'Asia/Ho_Chi_Minh',
        'Asia/Katmandu' => 'Asia/Kathmandu',
        'Asia/Rangoon' => 'Asia/Yangon',
        'Asia/Dacca' => 'Asia/Dhaka',
        'Asia/Thimbu' => 'Asia/Thimphu',
        'Asia/Macao' => 'Asia/Macau',
        'Asia/Ujung_Pandang' => 'Asia/Makassar',
        'Asia/Ulan_Bator' => 'Asia/Ulaanbaatar',
        'Europe/Kiev' => 'Europe/Kyiv',
        'America/Buenos_Aires' => 'America/Argentina/Buenos_Aires',
        'America/Catamarca' => 'America/Argentina/Catamarca',
        'America/Cordoba' => 'America/Argentina/Cordoba',
        'America/Jujuy' => 'America/Argentina/Jujuy',
        'America/Mendoza' => 'America/Argentina/Mendoza',
        'America/Indianapolis' => 'America/Indiana/Indianapolis',
        'America/Godthab' => 'America/Nuuk',
        'Atlantic/Faeroe' => 'Atlantic/Faroe',
        'Pacific/Truk' => 'Pacific/Chuuk',
        'Pacific/Ponape' => 'Pacific/Pohnpei',
        'Africa/Asmera' => 'Africa/Asmara',
        'Australia/Canberra' => 'Australia/Sydney',
    ];

    /**
     * @return array<string, string> Legacy name => current name.
     */
    public function aliases(): array
    {
        return self::ALIASES;
    }

    /**
     * The name to store for a time zone: the name itself when the host lists it, else the
     * current name of a known legacy one when the host lists that; null otherwise.
     */
    public function canonical(mixed $timezone): ?string
    {
        if (! is_string($timezone) || $timezone === '') {
            return null;
        }

        $known = DateTimeZone::listIdentifiers();

        if (in_array($timezone, $known, true)) {
            return $timezone;
        }

        $current = self::ALIASES[$timezone] ?? null;

        return $current !== null && in_array($current, $known, true) ? $current : null;
    }
}
