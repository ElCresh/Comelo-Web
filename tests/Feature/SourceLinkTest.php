<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SourceLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_source_link_on_guest_and_app_pages(): void
    {
        config(['entro.source_url' => 'https://example.org/entro-fork']);

        $link = 'href="https://example.org/entro-fork"';

        $this->get('/login')->assertOk()->assertSee($link, false)->assertSee('Source code');

        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertOk()->assertSee($link, false)->assertSee('Source code');
    }

    public function test_source_link_is_translated(): void
    {
        app()->setLocale('it');

        $this->get('/login')->assertOk()->assertSee('Codice sorgente');
    }
}
