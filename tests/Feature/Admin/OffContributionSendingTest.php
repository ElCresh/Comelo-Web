<?php

namespace Tests\Feature\Admin;

use App\Models\OffContribution;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OffContributionSendingTest extends TestCase
{
    use RefreshDatabase;

    public function test_write_settings_default_to_production_and_no_account(): void
    {
        $this->assertSame('https://world.openfoodfacts.org', config('comelo.off_write.url'));
        $this->assertNull(config('comelo.off_write.user'));
        $this->assertNull(config('comelo.off_write.password'));
        $this->assertNull(config('comelo.off_write.basic_auth'));
    }

    public function test_contribution_keeps_what_was_sent(): void
    {
        OffContribution::create([
            'barcode' => '8001234567890',
            'status' => OffContribution::SENT,
            'decided_at' => now(),
            'sent_values' => ['name' => 'Yogurt', 'lang' => 'it'],
            'write_attempted_at' => now(),
            'sent_at' => now(),
        ]);

        $contribution = OffContribution::find('8001234567890');

        $this->assertSame('it', $contribution->sent_values['lang']);
        $this->assertInstanceOf(CarbonInterface::class, $contribution->write_attempted_at);
        $this->assertInstanceOf(CarbonInterface::class, $contribution->sent_at);
    }

    public function test_can_send_needs_user_and_password(): void
    {
        config(['comelo.off_write.user' => null, 'comelo.off_write.password' => null]);
        $this->assertFalse(OffContribution::canSend());

        config(['comelo.off_write.user' => 'someone', 'comelo.off_write.password' => null]);
        $this->assertFalse(OffContribution::canSend());

        config(['comelo.off_write.user' => 'someone', 'comelo.off_write.password' => 'secret']);
        $this->assertTrue(OffContribution::canSend());
    }
}
