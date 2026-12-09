<?php

namespace App\Models;

use Carbon\CarbonInterface;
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
     * Hours after which a queued contribution counts as stuck (the queue was cleared or no worker
     * ran): longer than all the retries of the job together.
     */
    public const STUCK_AFTER_HOURS = 2;

    /** The statuses that an administrator may still change or reset by hand. */
    public const EDITABLE = [self::TO_SEND, self::DISCARDED, self::FAILED];

    /**
     * Queues the contribution with the reviewed values if it is still in the status $from, in one
     * conditional update: of two requests for the same code only one succeeds. From self::QUEUED
     * only a stuck contribution is taken. The time of an earlier write is kept when sending
     * again, so that a write which reached Open Food Facts still counts as sent.
     *
     * @param  array{name: ?string, lang: string, brand: ?string, quantity: ?string}  $values
     */
    public static function claimForSending(string $barcode, string $from, array $values, int $decidedBy): bool
    {
        $changes = [
            'status' => self::QUEUED,
            'sent_values' => json_encode($values),
            'decided_by' => $decidedBy,
            'decided_at' => now(),
            'error' => null,
        ];

        if ($from === self::TO_SEND) {
            $changes['write_attempted_at'] = null;
        }

        return self::whereKey($barcode)
            ->where('status', $from)
            ->when($from === self::QUEUED, fn ($query) => $query->where('decided_at', '<', self::stuckBefore()))
            ->update($changes) === 1;
    }

    /** Whether the contribution waits in the queue for longer than any retry would. */
    public function isStuck(): bool
    {
        return $this->status === self::QUEUED
            && $this->decided_at !== null
            && $this->decided_at->lessThan(self::stuckBefore());
    }

    private static function stuckBefore(): CarbonInterface
    {
        return now()->subHours(self::STUCK_AFTER_HOURS);
    }

    /** Whether an Open Food Facts account is configured to send products. */
    public static function canSend(): bool
    {
        return filled(config('comelo.off_write.user')) && filled(config('comelo.off_write.password'));
    }
}
