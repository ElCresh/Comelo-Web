<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OffContribution extends Model
{
    public const TO_SEND = 'to_send';

    public const DISCARDED = 'discarded';

    public const QUEUED = 'queued';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const ALREADY_ON_OFF = 'already_on_off';

    protected $primaryKey = 'barcode';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $fillable = ['barcode', 'status', 'decided_by', 'decided_at', 'note',
        'sent_values', 'write_attempted_at', 'sent_at', 'error',
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
            'sent_values' => 'array',
            'write_attempted_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * Queues the contribution with the reviewed values if it is still in the status $from, in one
     * conditional update: of two requests for the same code only one succeeds.
     *
     * @param  array{name: ?string, lang: string, brand: ?string, quantity: ?string}  $values
     */
    public static function claimForSending(string $barcode, string $from, array $values, int $decidedBy): bool
    {
        return self::whereKey($barcode)
            ->where('status', $from)
            ->update([
                'status' => self::QUEUED,
                'sent_values' => json_encode($values),
                'decided_by' => $decidedBy,
                'decided_at' => now(),
                'error' => null,
                'write_attempted_at' => null,
            ]) === 1;
    }

    /** Whether an Open Food Facts account is configured to send products. */
    public static function canSend(): bool
    {
        return filled(config('comelo.off_write.user')) && filled(config('comelo.off_write.password'));
    }
}
