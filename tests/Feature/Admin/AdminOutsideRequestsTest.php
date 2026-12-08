<?php

namespace Tests\Feature\Admin;

use App\Filament\InitialsAvatarProvider;
use App\Models\OffProduct;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminOutsideRequestsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function pages(): array
    {
        return [
            'dashboard' => ['/admin'],
            'products' => ['/admin/off-products'],
            'product' => ['/admin/off-products/20158408'],
            'to send' => ['/admin/off-contributions'],
            'users' => ['/admin/users'],
        ];
    }

    #[DataProvider('pages')]
    public function test_panel_pages_load_nothing_from_outside_hosts(string $path): void
    {
        OffProduct::create([
            'barcode' => '20158408',
            'found' => true,
            'data' => ['product_name_en' => 'Skyr', 'brands' => 'Milbona', 'quantity' => '450 g'],
            'fetched_at' => now(),
        ]);

        $html = $this->actingAs(User::factory()->create(['is_admin' => true, 'name' => 'Ada Lovelace']))
            ->get($path)->assertOk()->getContent();

        $this->assertStringNotContainsString('ui-avatars.com', $html);
        $this->assertStringNotContainsString('fonts.bunny.net', $html);

        // Images, stylesheets, scripts and other loaded resources come from this instance only.
        preg_match_all('/<(?:img|script|link|source|iframe)\b[^>]*\b(?:src|href)="(https?:\/\/[^"]+)"/i', $html, $matches);
        $host = parse_url(config('app.url'), PHP_URL_HOST);
        foreach ($matches[1] as $url) {
            $this->assertSame($host, parse_url($url, PHP_URL_HOST), "Outside resource on $path: $url");
        }
    }

    public function test_default_avatar_is_an_inline_picture_with_the_initials(): void
    {
        $this->assertSame(InitialsAvatarProvider::class, Filament::getPanel('admin')->getDefaultAvatarProvider());

        $avatar = (new InitialsAvatarProvider)->get(User::factory()->make(['name' => 'Ada Lovelace']));

        $this->assertStringStartsWith('data:image/svg+xml', $avatar);
        $this->assertStringContainsString('AL', rawurldecode($avatar));
    }
}
