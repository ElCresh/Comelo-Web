<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminThemeTest extends TestCase
{
    use RefreshDatabase;

    private const THEME = 'resources/css/filament/admin/theme.css';

    private function admin(string $appearance = 'system'): User
    {
        return User::factory()->create(['is_admin' => true, 'appearance' => $appearance]);
    }

    private function htmlTag(string $html): string
    {
        $this->assertSame(1, preg_match('/<html\b[^>]*>/', $html, $match));

        return $match[0];
    }

    public function test_panel_uses_the_comelo_theme(): void
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $this->assertArrayHasKey(self::THEME, $manifest, 'Run npm run build first.');

        $this->actingAs($this->admin())->get('/admin/off-products')
            ->assertOk()
            ->assertSee('build/'.$manifest[self::THEME]['file'], false);
    }

    public function test_theme_has_no_hex_colours(): void
    {
        $css = file_get_contents(resource_path('css/filament/admin/theme.css'));
        $css = preg_replace(['/\/\*.*?\*\//s', '/url\([^)]*\)/'], '', $css);

        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $css);
    }

    public function test_evening_follows_appearance(): void
    {
        $dark = $this->actingAs($this->admin('dark'))->get('/admin/off-products')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="[^"]*\bdark\b/', $this->htmlTag($dark));

        $light = $this->actingAs($this->admin('light'))->get('/admin/off-products')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/\bdark\b/', $this->htmlTag($light));
        $this->assertStringNotContainsString("matchMedia('(prefers-color-scheme: dark)').matches) {", $light);

        // "system" follows the device with the same script as the site.
        $system = $this->actingAs($this->admin('system'))->get('/admin/off-products')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/\bdark\b/', $this->htmlTag($system));
        $this->assertStringContainsString("if (window.matchMedia('(prefers-color-scheme: dark)').matches) {", $system);
        $this->assertStringContainsString('window.comeloSetAppearance', $system);
    }

    public function test_panel_has_the_wood_bar_the_binder_tabs_and_a_sign_out(): void
    {
        $this->actingAs($this->admin())->get('/admin/off-products')
            ->assertOk()
            ->assertSee('Comelo · Administration')
            ->assertSee('Pantry')
            ->assertSeeInOrder(['admin-tabs', 'Open Food Facts products', 'To send to Open Food Facts', 'Users'], false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('Log out');
    }

    /**
     * Text and fill pairs that the theme adds, in day and evening.
     *
     * @return array<string, array{string, string}>
     */
    public static function pairs(): array
    {
        return [
            'headings on the red strip' => ['cream', 'pad-header-top'],
            'changed by Open Food Facts on a label' => ['urgent', 'label'],
            'changed by Open Food Facts on paper' => ['urgent', 'paper'],
            'ratified on a label' => ['frost-ink', 'label'],
            'ratified on paper' => ['frost-ink', 'paper'],
            'cardboard tab' => ['ink', 'package-box'],
            'muted text on paper' => ['ink-muted', 'paper'],
            'muted text on a label' => ['ink-muted', 'label'],
            'pressed filter' => ['cream', 'wood-dark-top'],
            'chosen row' => ['ink', 'postit'],
            'muted text on a chosen row' => ['ink-muted', 'postit'],
            'filter count on a paper button' => ['ink', 'sheet-button-bottom'],
        ];
    }

    #[DataProvider('pairs')]
    public function test_new_pairs_reach_aa_in_day_and_evening(string $text, string $fill): void
    {
        $tokens = file_get_contents(base_path('node_modules/comelo-shared/css/tokens.css'));
        [$day, $evening] = explode('.dark {', $tokens, 2) + [1 => ''];
        $token = fn (string $css, string $name): ?string => preg_match('/--comelo-color-'.$name.':\s*(#[0-9a-fA-F]{6})\s*;/', $css, $m) ? $m[1] : null;

        foreach (['day' => null, 'evening' => $evening] as $scope => $override) {
            $foreground = ($override !== null ? $token($override, $text) : null) ?? $token($day, $text);
            $background = ($override !== null ? $token($override, $fill) : null) ?? $token($day, $fill);
            $this->assertNotNull($foreground, $text);
            $this->assertNotNull($background, $fill);

            $this->assertGreaterThanOrEqual(4.5, $this->contrast($foreground, $background), "$text on $fill, $scope");
        }
    }

    private function contrast(string $a, string $b): float
    {
        $luminance = function (string $hex): float {
            $channels = array_map(function (string $part): float {
                $value = hexdec($part) / 255;

                return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }, str_split(ltrim($hex, '#'), 2));

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };
        [$light, $dark] = [max($luminance($a), $luminance($b)), min($luminance($a), $luminance($b))];

        return ($light + 0.05) / ($dark + 0.05);
    }
}
