<?php

namespace App\Support;

/**
 * How soon a product must be used. Every level is also written as text, never shown by colour alone.
 */
enum Urgency: string
{
    case Expired = 'expired';
    case Today = 'today';
    case Tomorrow = 'tomorrow';
    case Soon = 'soon';
    case Later = 'later';
    case None = 'none';

    public static function fromValue(self|string|null $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        return self::tryFrom((string) $value) ?? self::None;
    }

    /**
     * Words for the levels that have a fixed one; the others are written as a date by the caller.
     */
    public function text(): ?string
    {
        return match ($this) {
            self::Expired => __('Expired'),
            self::Today => __('Today'),
            self::Tomorrow => __('Tomorrow'),
            self::None => __('No date'),
            default => null,
        };
    }
}
