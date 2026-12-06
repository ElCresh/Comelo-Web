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
            'entro-settings', 'entro-settings-menu', 'entro-door', 'entro-list-row', 'entro-confirm',
            'entro-choice', 'entro-switch', 'type="time"',
        ] as $class) {
            $this->assertStringContainsString($class, $html);
        }
    }

    public function test_menu_marks_the_active_item_with_aria_current(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-entro.settings-menu :items="[['account', 'Account', '/settings/account'], ['security', 'Security', '/settings/security']]" active="security" />
        BLADE);

        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/href="\/settings\/security"[^>]*aria-current="page"/', $html);
    }

    public function test_choice_group_is_a_radiogroup_with_one_checked_option(): void
    {
        $html = Blade::render('<x-entro.choice-group name="appearance" label="Appearance" :options="[\'light\' => \'Day\', \'dark\' => \'Evening\', \'system\' => \'Automatic\']" value="dark" />');

        $this->assertStringContainsString('role="radiogroup"', $html);
        $this->assertSame(3, substr_count($html, 'type="radio"'));
        $this->assertSame(1, substr_count($html, 'checked'));
        $this->assertMatchesRegularExpression('/value="dark"[^>]*checked/', $html);
    }

    public function test_switch_exposes_role_and_state(): void
    {
        $on = Blade::render('<x-entro.switch name="reminders" label="Reminders" :checked="true" />');
        $off = Blade::render('<x-entro.switch name="reminders" label="Reminders" />');

        $this->assertStringContainsString('role="switch"', $on);
        $this->assertStringContainsString('aria-checked="true"', $on);
        $this->assertStringContainsString('aria-checked="false"', $off);
    }

    public function test_fields_link_the_error_to_the_input(): void
    {
        $time = Blade::render('<x-entro.time-field name="at" label="Time" error="Pick a time." />');
        $choice = Blade::render('<x-entro.choice-group name="l" label="Language" :options="[\'en\' => \'English\']" error="Pick one." />');

        $this->assertStringContainsString('type="time"', $time);
        $this->assertStringContainsString('aria-describedby="at-error"', $time);
        $this->assertStringContainsString('aria-describedby="l-error"', $choice);
        $this->assertStringContainsString('id="l-error"', $choice);
    }

    public function test_components_pass_livewire_and_alpine_bindings_through(): void
    {
        $this->assertStringContainsString('wire:model="at"', Blade::render('<x-entro.time-field name="at" label="Time" wire:model="at" />'));
        $this->assertStringContainsString('x-model="on"', Blade::render('<x-entro.switch name="s" label="S" x-model="on" />'));
        $this->assertStringContainsString('wire:model="mode"', Blade::render('<x-entro.choice-group name="m" label="M" :options="[\'a\' => \'A\']" wire:model="mode" />'));
    }

    public function test_confirm_sheet_is_a_dialog_with_a_danger_button(): void
    {
        $html = Blade::render('<div x-data="{ open: true }"><x-entro.confirm-sheet id="del" title="Delete?" message="Gone for good." confirm-label="Delete" danger show="open" /></div>');

        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('Gone for good.', $html);
        $this->assertStringContainsString('entro-button--danger', $html);
    }

    public function test_new_css_uses_no_hexadecimal_colours(): void
    {
        $css = file_get_contents(resource_path('css/entro-components.css'));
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
}
