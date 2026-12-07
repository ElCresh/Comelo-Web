<?php

namespace Tests\Feature\Components;

use Tests\TestCase;

class StyleguideTest extends TestCase
{
    public function test_styleguide_is_hidden_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.debug' => false]);

        $this->get('/styleguide')->assertNotFound();
    }

    public function test_styleguide_renders_every_component_in_local(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $response = $this->get('/styleguide')->assertOk();

        foreach ([
            'comelo-bar', 'comelo-wall', 'comelo-shelf', 'comelo-package', 'comelo-pad', 'comelo-pad-row',
            'comelo-place-tab', 'comelo-place-divider', 'comelo-button', 'comelo-field', 'comelo-sheet', 'comelo-notice',
        ] as $class) {
            $response->assertSee($class, false);
        }

        foreach (['expired', 'today', 'tomorrow', 'soon', 'later', 'none'] as $urgency) {
            $response->assertSee('data-urgency="'.$urgency.'"', false);
        }

        foreach (['fridge', 'freezer', 'pantry', 'other'] as $type) {
            $response->assertSee('data-place-type="'.$type.'"', false);
        }

        foreach (['jar', 'bottle', 'can', 'box', 'carton', 'bag', 'tray', 'egg-carton', 'generic'] as $shape) {
            $response->assertSee('data-shape="'.$shape.'"', false);
        }

        // Day and evening side by side, the evening forced with a .dark wrapper.
        $response->assertSee('class="styleguide-column dark', false);
    }

    public function test_styleguide_is_available_with_debug_outside_local(): void
    {
        $this->app->detectEnvironment(fn () => 'staging');
        config(['app.debug' => true]);

        $this->get('/styleguide')->assertOk();
    }
}
