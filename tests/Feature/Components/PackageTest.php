<?php

namespace Tests\Feature\Components;

use Tests\TestCase;

class PackageTest extends TestCase
{
    public function test_product_names_are_escaped_in_labels_and_svg(): void
    {
        $view = $this->blade(
            '<x-comelo.package :name="$name" urgency="soon" expiry-label="3 days" shape="jar" uid="p1" />',
            ['name' => '<b>x</b>'],
        );

        $view->assertSee('&lt;b&gt;x&lt;/b&gt;', false);
        $view->assertDontSee('<b>x</b>', false);
        $view->assertSee('<svg', false);
        $view->assertSee('id="p1-', false);
    }

    public function test_urgency_is_written_as_text(): void
    {
        app()->setLocale('it');

        $view = $this->blade('<x-comelo.package name="Latte" urgency="today" shape="carton" uid="p2" />');
        $view->assertSeeText('Oggi');
        $view->assertSee('data-urgency="today"', false);

        $view = $this->blade('<x-comelo.package name="Latte" urgency="expired" shape="carton" uid="p3" />');
        $view->assertSeeText('Scaduto');

        $view = $this->blade('<x-comelo.pad-row name="Latte" urgency="tomorrow" />');
        $view->assertSeeText('Domani');

        app()->setLocale('en');
        $view = $this->blade('<x-comelo.package name="Milk" urgency="today" shape="carton" uid="p4" />');
        $view->assertSeeText('Today');
    }

    public function test_urgency_word_stays_when_a_date_is_given(): void
    {
        app()->setLocale('it');

        $this->blade('<x-comelo.package name="Latte" urgency="expired" expiry-label="3 mar" shape="carton" uid="p7" />')
            ->assertSeeText('Scaduto')
            ->assertSeeText('3 mar');

        $this->blade('<x-comelo.pad-row name="Latte" urgency="expired" expiry-label="3 mar" />')
            ->assertSeeText('Scaduto')
            ->assertSeeText('3 mar');

        $this->blade('<x-comelo.pad-row name="Latte" urgency="today" expiry-label="6 dic" />')
            ->assertSeeText('Oggi');
    }

    public function test_due_line_is_left_out_when_there_is_nothing_to_write(): void
    {
        $this->blade('<x-comelo.package name="Riso" urgency="later" shape="box" uid="p8" />')
            ->assertDontSee('comelo-package__due', false);
    }

    public function test_label_sits_on_the_label_zone_of_the_shape(): void
    {
        // jar label zone: x 11, y 38, w 42, h 26 on a 64 x 80 drawing.
        $view = $this->blade('<x-comelo.package name="Sugo" urgency="later" expiry-label="Mar 2027" shape="jar" uid="p5" />');

        $view->assertSee('--label-x: 50%', false);
        $view->assertSee('--label-w: 65.625%', false);
    }

    public function test_unknown_urgency_and_shape_fall_back(): void
    {
        $view = $this->blade('<x-comelo.package name="Pane" urgency="whatever" shape="nope" uid="p6" />');

        $view->assertSee('data-urgency="none"', false);
        $view->assertSee('data-shape="generic"', false);
    }
}
