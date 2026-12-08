<?php

namespace Tests\Feature\Components;

use App\Models\Place;
use Tests\TestCase;

class PadTest extends TestCase
{
    public function test_product_names_are_escaped_in_pad_rows_and_sheet(): void
    {
        $row = $this->blade(
            '<x-comelo.pad-row :name="$name" quantity="1 pz" expiry-label="Mar 2027" urgency="later" href="#item" />',
            ['name' => '<b>x</b>'],
        );
        $row->assertSee('&lt;b&gt;x&lt;/b&gt;', false);
        $row->assertDontSee('<b>x</b>', false);

        $sheet = $this->blade('<x-comelo.sheet :title="$name" inline>Body</x-comelo.sheet>', ['name' => '<b>x</b>']);
        $sheet->assertSee('&lt;b&gt;x&lt;/b&gt;', false);
        $sheet->assertDontSee('<b>x</b>', false);
    }

    public function test_pad_row_puts_the_brand_inside_the_name_and_escapes_it(): void
    {
        $this->blade('<x-comelo.pad-row name="Arrosto" :brand="$brand" urgency="later" />', ['brand' => '<i>Lidl</i>'])
            ->assertSeeInOrder(['comelo-pad-row__name', 'Arrosto', 'comelo-pad-row__brand', '&lt;i&gt;Lidl&lt;/i&gt;', 'comelo-pad-row__quantity'], false);

        $this->blade('<x-comelo.pad-row name="Pane" urgency="later" />')->assertDontSee('comelo-pad-row__brand', false);
    }

    public function test_place_tab_reflects_place_type(): void
    {
        $freezer = new Place(['id' => 'f1', 'name' => 'Freezer', 'type' => 'freezer']);
        $pantry = new Place(['id' => 'p1', 'name' => 'Dispensa', 'type' => 'pantry']);
        $fridge = new Place(['id' => 'r1', 'name' => 'Frigo cucina', 'type' => 'fridge']);

        $tab = $this->blade('<x-comelo.place-tab :place="$place" active />', ['place' => $freezer]);
        $tab->assertSee('comelo-frost', false);
        $tab->assertSee('href="#place-f1"', false);
        $tab->assertSee('aria-current="true"', false);

        $this->blade('<x-comelo.place-tab :place="$place" />', ['place' => $pantry])
            ->assertSee('comelo-wood', false)
            ->assertDontSee('aria-current', false);

        $this->blade('<x-comelo.place-tab :place="$place" />', ['place' => $fridge])
            ->assertDontSee('comelo-frost', false)
            ->assertDontSee('comelo-wood', false);

        $this->blade('<x-comelo.place-divider :place="$place" />', ['place' => $freezer])
            ->assertSee('comelo-frost', false)
            ->assertSee('id="place-f1"', false)
            ->assertSeeText('Freezer');
    }

    public function test_sheet_closes_on_escape_and_traps_focus(): void
    {
        $sheet = $this->blade('<x-comelo.sheet title="Latte" show="open">Body</x-comelo.sheet>');

        $sheet->assertSee('x-on:keydown.escape', false);
        $sheet->assertSee('x-trap', false);
        $sheet->assertSee('role="dialog"', false);
        $sheet->assertSee('aria-modal="true"', false);
    }

    public function test_field_links_its_error_to_the_input(): void
    {
        $field = $this->blade('<x-comelo.field label="Name" name="name" error="Too long" />');

        $field->assertSee('aria-invalid="true"', false);
        $field->assertSee('aria-describedby="name-error"', false);
        $field->assertSee('id="name-error"', false);
        $field->assertSeeText('Too long');
    }
}
