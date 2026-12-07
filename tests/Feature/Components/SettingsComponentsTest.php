<?php

namespace Tests\Feature\Components;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class SettingsComponentsTest extends TestCase
{
    private function styleguide(): string
    {
        $this->app->detectEnvironment(fn () => 'local');

        return $this->get('/styleguide')->assertOk()->getContent();
    }

    private function compiledCss(): string
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath, 'Run npm run build first.');
        $manifest = json_decode(file_get_contents($manifestPath), true);

        return file_get_contents(public_path('build/'.$manifest['resources/css/app.css']['file']));
    }

    public function test_every_new_component_renders_on_the_styleguide(): void
    {
        $html = $this->styleguide();

        foreach ([
            'comelo-settings', 'comelo-settings-menu', 'comelo-door', 'comelo-list-row', 'comelo-confirm',
            'comelo-choice', 'comelo-switch', 'type="time"',
        ] as $class) {
            $this->assertStringContainsString($class, $html);
        }
    }

    public function test_menu_marks_the_active_item_with_aria_current(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-comelo.settings-menu :items="[['account', 'Account', '/settings/account'], ['security', 'Security', '/settings/security']]" active="security" />
        BLADE);

        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/href="\/settings\/security"[^>]*aria-current="page"/', $html);
    }

    public function test_choice_group_is_a_radiogroup_with_one_checked_option(): void
    {
        $html = Blade::render('<x-comelo.choice-group name="appearance" label="Appearance" :options="[\'light\' => \'Day\', \'dark\' => \'Evening\', \'system\' => \'Automatic\']" value="dark" />');

        $this->assertStringContainsString('role="radiogroup"', $html);
        $this->assertSame(3, substr_count($html, 'type="radio"'));
        $this->assertSame(1, substr_count($html, 'checked'));
        $this->assertMatchesRegularExpression('/value="dark"[^>]*checked/', $html);
    }

    public function test_switch_exposes_role_and_state(): void
    {
        $on = Blade::render('<x-comelo.switch name="reminders" label="Reminders" :checked="true" />');
        $off = Blade::render('<x-comelo.switch name="reminders" label="Reminders" />');

        $this->assertStringContainsString('role="switch"', $on);
        $this->assertStringContainsString('aria-checked="true"', $on);
        $this->assertStringContainsString('aria-checked="false"', $off);
    }

    public function test_fields_link_the_error_to_the_input(): void
    {
        $time = Blade::render('<x-comelo.time-field name="at" label="Time" error="Pick a time." />');
        $choice = Blade::render('<x-comelo.choice-group name="l" label="Language" :options="[\'en\' => \'English\']" error="Pick one." />');

        $this->assertStringContainsString('type="time"', $time);
        $this->assertStringContainsString('aria-describedby="at-error"', $time);
        $this->assertStringContainsString('aria-describedby="l-error"', $choice);
        $this->assertStringContainsString('id="l-error"', $choice);
    }

    public function test_components_pass_livewire_and_alpine_bindings_through(): void
    {
        $this->assertStringContainsString('wire:model="at"', Blade::render('<x-comelo.time-field name="at" label="Time" wire:model="at" />'));
        $this->assertStringContainsString('x-model="on"', Blade::render('<x-comelo.switch name="s" label="S" x-model="on" />'));
        $this->assertStringContainsString('wire:model="mode"', Blade::render('<x-comelo.choice-group name="m" label="M" :options="[\'a\' => \'A\']" wire:model="mode" />'));
    }

    public function test_confirm_sheet_is_a_dialog_with_a_danger_button(): void
    {
        $html = Blade::render('<div x-data="{ open: true }"><x-comelo.confirm-sheet id="del" title="Delete?" message="Gone for good." confirm-label="Delete" danger show="open" /></div>');

        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('Gone for good.', $html);
        $this->assertStringContainsString('comelo-button--danger', $html);
    }

    public function test_new_css_uses_no_hexadecimal_colours(): void
    {
        $css = file_get_contents(resource_path('css/comelo-components.css'));
        $start = strpos($css, '/* Settings layout');
        $this->assertNotFalse($start);

        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b(?![^(]*\))/', preg_replace('/url\([^)]*\)/', '', substr($css, $start)));
    }

    public function test_the_card_is_straight_on_narrow_screens_and_with_reduced_motion(): void
    {
        $css = $this->compiledCss();

        preg_match_all('/-1\.2deg/', $css, $matches, PREG_OFFSET_CAPTURE);
        $this->assertCount(1, $matches[0], 'The card angle must be declared exactly once.');

        $before = substr($css, 0, $matches[0][0][1]);
        $media = substr($before, (int) strrpos($before, '@media'));

        $this->assertStringContainsString('prefers-reduced-motion:no-preference', str_replace(' ', '', $media));
        $this->assertMatchesRegularExpression('/min-width:48rem|width>=48rem/', str_replace(' ', '', $media));
    }

    public function test_switch_follows_its_real_state_when_bound_to_a_model(): void
    {
        $html = Blade::render('<x-comelo.switch name="reminders" label="Reminders" wire:model="reminders" />');

        $this->assertStringContainsString('wire:model="reminders"', $html);
        $this->assertStringContainsString('aria-checked="false"', $html);
        $this->assertStringContainsString('x-init=', $html);
        $this->assertStringContainsString('$el.checked', $html);
    }

    public function test_confirm_sheet_message_is_the_description_of_the_dialog(): void
    {
        $html = Blade::render('<div x-data="{ open: true }"><x-comelo.confirm-sheet id="del" title="Delete?" message="Gone." confirm-label="Delete" show="open" /></div>');

        $this->assertStringContainsString('aria-describedby="del-message"', $html);
        $this->assertStringContainsString('id="del-message"', $html);
    }

    public function test_danger_button_keeps_ink_lettering_that_reaches_aa_in_day_and_evening(): void
    {
        $css = $this->compiledCss();

        // The minifier may split the rule in several blocks.
        $this->assertGreaterThan(0, preg_match_all('/\.comelo-button--danger\{([^}]*)\}/', $css, $blocks));
        $declarations = implode(';', $blocks[1]);
        $this->assertMatchesRegularExpression('/(^|;)color:var\(--comelo-color-ink\)/', $declarations);
        $this->assertDoesNotMatchRegularExpression('/(^|;)color:var\(--comelo-color-urgent\)/', $declarations);

        $tokens = file_get_contents(base_path('node_modules/comelo-shared/css/tokens.css'));
        [$day, $evening] = explode('.dark {', $tokens, 2) + [1 => ''];
        $token = fn (string $css, string $name): ?string => preg_match('/--comelo-color-'.$name.':\s*(#[0-9a-fA-F]{6})\s*;/', $css, $m) ? $m[1] : null;

        foreach ([$day, $day.$evening] as $scope => $source) {
            // Evening may override the ink; the last declaration wins.
            $ink = $scope === 0 ? $token($day, 'ink') : ($token($evening, 'ink') ?? $token($day, 'ink'));
            foreach (['sheet-button-top', 'sheet-button-bottom'] as $name) {
                $fill = ($scope === 1 ? $token($evening, $name) : null) ?? $token($day, $name);
                $this->assertGreaterThanOrEqual(4.5, $this->contrast($ink, $fill), "ink on $name, scope $scope");
            }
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
