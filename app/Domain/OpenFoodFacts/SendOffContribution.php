<?php

namespace App\Domain\OpenFoodFacts;

use App\Models\OffContribution;
use App\Models\OffProduct;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Jobs\SyncJob;
use RuntimeException;
use Throwable;

/**
 * Sends one reviewed contribution to Open Food Facts. Before writing it asks Open Food Facts
 * again for the code: a product that appeared meanwhile is not overwritten, and a code found
 * after a write whose answer was lost counts as sent. Temporary errors are retried with growing
 * delays; a refusal ends the contribution at once.
 */
class SendOffContribution implements ShouldQueue
{
    use Queueable;

    public const PRODUCTION_URL = 'https://world.openfoodfacts.org';

    public int $tries = 5;

    public function __construct(public readonly string $barcode) {}

    /**
     * Seconds to wait before each retry.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(OffWriter $writer, ReloadOffProduct $reload): void
    {
        $contribution = OffContribution::whereKey($this->barcode)->where('status', OffContribution::QUEUED)->first();

        if ($contribution === null) {
            return;
        }

        if (! OffContribution::canSend()) {
            $this->markFailed($contribution, 'Open Food Facts credentials missing');

            return;
        }

        // A row that does not exist yet is not created here: the reload then only says whether
        // Open Food Facts knows the code.
        $cached = OffProduct::find($this->barcode) ?? new OffProduct(['barcode' => $this->barcode]);

        $known = $cached->found ? ReloadResult::Updated : $reload($cached);

        if ($known === ReloadResult::Updated) {
            if ($contribution->write_attempted_at !== null) {
                $contribution->status = OffContribution::SENT;
                $contribution->sent_at = now();
                $contribution->error = null;
            } else {
                $contribution->status = OffContribution::ALREADY_ON_OFF;
            }
            $contribution->save();

            return;
        }

        if ($known === ReloadResult::Unavailable) {
            $this->retryLater($contribution, 'Open Food Facts could not be reached.');

            return;
        }

        $contribution->write_attempted_at = now();
        $contribution->save();

        try {
            $result = $writer->write($this->barcode, (array) $contribution->sent_values);
        } catch (Throwable) {
            // The original text may hold the address or the request: it is not kept.
            throw new RuntimeException('Unexpected error while writing to Open Food Facts.');
        }

        match ($result->outcome) {
            WriteOutcome::Saved => $this->sent($contribution, $result->message, $cached, $reload),
            WriteOutcome::Temporary => $this->retryLater($contribution, (string) $result->message),
            WriteOutcome::Rejected => $this->markFailed($contribution, (string) $result->message),
        };
    }

    /**
     * Called by the queue when the job ends with an exception: only a generic message is kept.
     */
    public function failed(?Throwable $exception): void
    {
        OffContribution::whereKey($this->barcode)
            ->where('status', OffContribution::QUEUED)
            ->update([
                'status' => OffContribution::FAILED,
                'error' => 'Unexpected error while sending to Open Food Facts',
            ]);
    }

    private function sent(OffContribution $contribution, ?string $message, OffProduct $cached, ReloadOffProduct $reload): void
    {
        $contribution->status = OffContribution::SENT;
        $contribution->sent_at = now();
        $contribution->error = $message;
        $contribution->save();

        // Only the real Open Food Facts feeds the cache: a product written to a test server is
        // not there.
        if (rtrim((string) config('comelo.off_write.url'), '/') === self::PRODUCTION_URL && $cached->exists) {
            try {
                $reload($cached);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function retryLater(OffContribution $contribution, string $message): void
    {
        $attempts = $this->attempts();

        // The sync queue cannot wait and try again: the row would stay queued for ever, so it
        // fails at once and the panel offers Retry.
        if ($attempts >= $this->tries || $this->job === null || $this->job instanceof SyncJob) {
            $this->markFailed($contribution, $message);

            return;
        }

        $backoff = $this->backoff();
        $this->release($backoff[min(max($attempts, 1) - 1, count($backoff) - 1)]);
    }

    private function markFailed(OffContribution $contribution, string $message): void
    {
        $contribution->status = OffContribution::FAILED;
        $contribution->error = mb_substr($message, 0, 500);
        $contribution->save();
    }
}
