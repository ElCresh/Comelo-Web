<?php

namespace Tests\Feature\Components;

use Tests\TestCase;

class StepperTest extends TestCase
{
    public function test_it_has_a_less_button_the_field_and_a_more_button(): void
    {
        $html = (string) $this->blade(
            '<x-comelo.stepper label="Packs" name="count" id="add-count" :value="2" :min="1" wire:model.live="count" data-test="add-count" />',
        );

        $this->assertMatchesRegularExpression('/aria-label="One less: Packs".*<input.*aria-label="One more: Packs"/s', $html);
        $this->assertMatchesRegularExpression('/<label for="add-count"[^>]*>Packs<\/label>/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*id="add-count"[^>]*wire:model.live="count"/s', $html);
        $this->assertMatchesRegularExpression('/<div[^>]*data-test="add-count"/', $html);
        $this->assertStringContainsString('comelo-stepper', $html);
        // A live model sends each step at once.
        $this->assertStringContainsString("\$wire.\$set('count'", $html);
        $this->assertStringContainsString(', true)', $html);
    }

    public function test_more_is_disabled_at_the_maximum(): void
    {
        $atMax = (string) $this->blade('<x-comelo.stepper label="Jars in each" name="units" :value="99" :min="1" :max="99" wire:model="units" />');
        $below = (string) $this->blade('<x-comelo.stepper label="Jars in each" name="units" :value="98" :min="1" :max="99" wire:model="units" />');

        $this->assertMatchesRegularExpression('/<button[^>]*aria-label="One more: Jars in each"[^>]*\sdisabled/s', $atMax);
        $this->assertDoesNotMatchRegularExpression('/<button[^>]*aria-label="One more: Jars in each"[^>]*\sdisabled/s', $below);
    }

    public function test_less_is_disabled_at_the_minimum(): void
    {
        $atMin = (string) $this->blade('<x-comelo.stepper label="Packs" name="count" :value="1" :min="1" wire:model="count" />');
        $above = (string) $this->blade('<x-comelo.stepper label="Packs" name="count" :value="2" :min="1" wire:model="count" />');

        $this->assertMatchesRegularExpression('/<button[^>]*aria-label="One less: Packs"[^>]*\sdisabled/s', $atMin);
        $this->assertDoesNotMatchRegularExpression('/<button[^>]*aria-label="One less: Packs"[^>]*\sdisabled/s', $above);
        // No maximum: "more" is never disabled.
        $this->assertDoesNotMatchRegularExpression('/<button[^>]*aria-label="One more: Packs"[^>]*\sdisabled/s', $atMin);
    }

    public function test_hint_and_error_are_written_under_the_counter(): void
    {
        $html = (string) $this->blade(
            '<x-comelo.stepper label="How many" name="count" id="c" :value="1" :max="3" hint="Out of 3" error="Too many" wire:model="count" />',
        );

        $this->assertStringContainsString('id="c-hint"', $html);
        $this->assertStringContainsString('Out of 3', $html);
        $this->assertStringContainsString('id="c-error"', $html);
        $this->assertStringContainsString('Too many', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertStringContainsString('has-error', $html);
    }

    public function test_shown_state_goes_on_the_counter_and_focus_on_the_field(): void
    {
        $html = (string) $this->blade(
            '<x-comelo.stepper label="How many" name="count" :value="1" wire:model="count" x-show="$wire.mode !== \'edit\'" autofocus />',
        );

        $this->assertMatchesRegularExpression('/<div[^>]*class="comelo-stepper[^"]*"[^>]*x-show="\$wire.mode !== \'edit\'"/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*autofocus/s', $html);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*x-show/s', $html);
    }

    public function test_the_buttons_are_named_in_italian(): void
    {
        app()->setLocale('it');

        $this->blade('<x-comelo.stepper label="Confezioni" name="count" :value="1" wire:model="count" />')
            ->assertSee('Una in meno: Confezioni')
            ->assertSee('Una in più: Confezioni');
    }

    public function test_two_steppers_on_one_form_have_distinguishable_button_names(): void
    {
        $html = (string) $this->blade(
            '<x-comelo.stepper label="Packs" name="count" wire:model="count" /><x-comelo.stepper label="Jars in each" name="units" wire:model="units" />',
        );

        foreach (['One less: Packs', 'One more: Packs', 'One less: Jars in each', 'One more: Jars in each'] as $name) {
            $this->assertSame(1, substr_count($html, 'aria-label="'.$name.'"'), $name);
        }
    }
}
