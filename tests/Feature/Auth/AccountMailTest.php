<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Traits\Localizable;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class AccountMailTest extends TestCase
{
    use Localizable;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.name' => 'Comelo', 'app.url' => 'https://comeloapp.com', 'mail.default' => 'array']);
    }

    public function test_user_prefers_their_saved_locale(): void
    {
        $this->assertSame('it', User::factory()->make(['locale' => 'it'])->preferredLocale());
        $this->assertSame('en', User::factory()->make(['locale' => 'en'])->preferredLocale());
        $this->assertNull(User::factory()->make(['locale' => 'fr'])->preferredLocale());
    }

    public function test_reset_mail_reaches_an_italian_user_in_italian(): void
    {
        $user = User::factory()->make(['locale' => 'it']);

        $user->notify(new ResetPassword('token'));

        $email = $this->lastEmail();
        $this->assertSame('Reimposta la password', $email->getSubject());
        $this->assertStringContainsString('Ricevi questa email perché', $email->getHtmlBody());
        $this->assertStringContainsString('Il team di Comelo', $email->getHtmlBody());
        $this->assertStringNotContainsString('Laravel', $email->getHtmlBody());
        $this->assertStringNotContainsString('Laravel', $email->getTextBody());
        $this->assertSame('en', App::getLocale());
    }

    public function test_reset_mail_reaches_an_english_user_in_english(): void
    {
        $user = User::factory()->make(['locale' => 'en']);

        $user->notify(new ResetPassword('token'));

        $email = $this->lastEmail();
        $this->assertSame('Reset your password', $email->getSubject());
        $this->assertStringContainsString('The Comelo team', $email->getHtmlBody());
        $this->assertStringNotContainsString('Laravel', $email->getHtmlBody());
    }

    public function test_reset_mail_is_rendered_in_italian(): void
    {
        $user = User::factory()->make(['locale' => 'it']);

        $html = $this->withLocale($user->preferredLocale(), fn () => (string) (new ResetPassword('token'))->toMail($user)->render());

        $this->assertStringContainsString('Reimposta la password', $html);
        $this->assertStringContainsString('lang="it"', $html);
        $this->assertStringContainsString('Se il pulsante', $html);
        $this->assertStringNotContainsString('Reset Password', $html);
        $this->assertStringNotContainsString('Laravel', $html);
    }

    public function test_reset_mail_carries_the_comelo_look(): void
    {
        $user = User::factory()->make(['locale' => 'en']);

        $html = (string) (new ResetPassword('token'))->toMail($user)->render();

        $this->assertStringContainsString('Reset Password', $html);
        $this->assertMatchesRegularExpression('/class="wordmark"[^>]*>\s*Comelo\s*</', $html);
        $this->assertStringContainsString('background-color: #5b3a1c', $html);
        $this->assertStringContainsString('background-color: #fffdf3', $html);
        $this->assertStringContainsString('color: #f5e6c8 !important', $html);
        $this->assertStringContainsString('Comelo · <a href="https://comeloapp.com"', $html);
        $this->assertStringContainsString('comeloapp.com</a>', $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
        $this->assertStringNotContainsString('Laravel', $html);
    }

    public function test_verification_mail_is_rendered_in_italian(): void
    {
        $user = User::factory()->make(['id' => 1, 'locale' => 'it']);

        // The verification route exists only when the instance enables verification.
        VerifyEmail::createUrlUsing(fn () => 'https://comeloapp.com/email/verify/1/hash');

        try {
            $html = $this->withLocale('it', fn () => (string) (new VerifyEmail)->toMail($user)->render());
        } finally {
            VerifyEmail::createUrlUsing(null);
        }

        $this->assertStringContainsString("Verifica l'indirizzo email", htmlspecialchars_decode($html, ENT_QUOTES));
        $this->assertStringContainsString('Il team di Comelo', $html);
        $this->assertStringNotContainsString('Laravel', $html);
    }

    public function test_verification_mail_reaches_each_user_in_their_language(): void
    {
        VerifyEmail::createUrlUsing(fn () => 'https://comeloapp.com/email/verify/1/hash');

        try {
            User::factory()->make(['id' => 1, 'locale' => 'it'])->notify(new VerifyEmail);
            $italian = $this->lastEmail();

            User::factory()->make(['id' => 2, 'locale' => 'en'])->notify(new VerifyEmail);
            $english = $this->lastEmail();
        } finally {
            VerifyEmail::createUrlUsing(null);
        }

        $this->assertSame('Verifica il tuo indirizzo email', $italian->getSubject());
        $this->assertStringContainsString('Fai clic sul pulsante', $italian->getHtmlBody());
        $this->assertStringContainsString('Il team di Comelo', $italian->getTextBody());

        $this->assertSame('Verify your email address', $english->getSubject());
        $this->assertStringContainsString('Please click the button below', $english->getHtmlBody());
        $this->assertStringContainsString('The Comelo team', $english->getTextBody());
        $this->assertSame('en', App::getLocale());
    }

    private function lastEmail(): Email
    {
        /** @var SentMessage|null $sent */
        $sent = app('mailer')->getSymfonyTransport()->messages()->last();
        $this->assertNotNull($sent, 'No mail was sent.');

        $email = $sent->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);

        return $email;
    }
}
