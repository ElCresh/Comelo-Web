<?php

namespace Tests\Unit;

use App\Domain\Contract\ContractValidator;
use App\Domain\Pantry\ContractErrorMap;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

class ContractErrorMapTest extends TestCase
{
    /**
     * @return array<string, list<string>>
     */
    private function contractErrors(array $data, string $type = 'item.add'): array
    {
        $result = app(ContractValidator::class)->validateOperation([
            'id' => '01939b7e-0f2a-7c3d-8e4f-5a6b7c8d9e0f',
            'type' => $type,
            'occurred_at' => '2026-12-06T10:00:00Z',
            'data' => $data,
        ]);

        $this->assertFalse($result->valid);

        return $result->errors;
    }

    public function test_maps_contract_paths_to_form_fields(): void
    {
        App::setLocale('it');
        $errors = $this->contractErrors([
            'item_id' => '01939b7e-0f2a-7c3d-8e4f-5a6b7c8d9e10',
            'product_id' => '01939b7e-0f2a-7c3d-8e4f-5a6b7c8d9e11',
            'place_id' => 'nope',
            'count' => 0,
            'expiry_date' => '2026-13-45',
        ]);

        $form = ContractErrorMap::toForm($errors, [
            'data.count' => 'quantity',
            'data.place_id' => 'form.place',
            'data.expiry_date' => 'expiry',
        ]);

        $this->assertEqualsCanonicalizing(['quantity', 'form.place', 'expiry'], array_keys($form));
        $this->assertSame(['Il campo quantità deve essere almeno 1.'], $form['quantity']);
        $this->assertSame(['Il campo posto deve essere un UUID valido.'], $form['form.place']);
        $this->assertStringContainsString('data di scadenza', $form['expiry'][0]);
        $this->assertStringNotContainsString('data.', implode(' ', array_merge(...array_values($form))));
    }

    public function test_labels_fall_back_to_readable_field_names(): void
    {
        App::setLocale('en');
        $errors = $this->contractErrors([
            'item_id' => '01939b7e-0f2a-7c3d-8e4f-5a6b7c8d9e10',
            'product_id' => '01939b7e-0f2a-7c3d-8e4f-5a6b7c8d9e11',
            'place_id' => 'nope',
            'count' => 0,
        ]);

        $form = ContractErrorMap::toForm($errors, ['data.count' => 'count', 'data.place_id' => 'place']);

        $this->assertSame(['The count field must be at least 1.'], $form['count']);
        $this->assertSame(['The place field must be a valid UUID.'], $form['place']);
    }

    public function test_unmapped_paths_go_to_a_general_error(): void
    {
        App::setLocale('en');
        $errors = $this->contractErrors([
            'item_id' => 'nope',
            'product_id' => '01939b7e-0f2a-7c3d-8e4f-5a6b7c8d9e11',
            'place_id' => '01939b7e-0f2a-7c3d-8e4f-5a6b7c8d9e12',
            'count' => 0,
            'colour' => 'red',
        ]);

        $form = ContractErrorMap::toForm($errors, ['data.count' => 'count']);

        $this->assertSame(['count', ContractErrorMap::GENERAL], array_keys($form));
        $this->assertCount(2, $form[ContractErrorMap::GENERAL]);
        $this->assertSame([], ContractErrorMap::toForm([], ['data.count' => 'count']));
    }

    public function test_the_other_field_of_a_dependent_message_is_labelled_too(): void
    {
        App::setLocale('it');
        $errors = $this->contractErrors([
            'item_id' => '01939b7e-0f2a-7c3d-8e4f-5a6b7c8d9e10',
            'expiry_date' => '2027-03-01',
        ], 'item.update');

        $form = ContractErrorMap::toForm($errors, ['data.expiry_month_only' => 'monthOnly']);

        $this->assertSame(['Il campo solo mese e anno è obbligatorio quando è presente data di scadenza.'], $form['monthOnly']);

        App::setLocale('en');
        $form = ContractErrorMap::toForm($this->contractErrors([
            'item_id' => '01939b7e-0f2a-7c3d-8e4f-5a6b7c8d9e10',
            'opened_shelf_life_days' => 3,
            'expiry_month_only' => false,
        ], 'item.update'), []);

        $this->assertSame(['The expiry date field is required when expiry month only is present.'], $form[ContractErrorMap::GENERAL]);
    }

    public function test_package_description_has_its_own_label(): void
    {
        App::setLocale('it');

        $this->assertSame('descrizione della confezione', ContractErrorMap::label('data.package_description'));
        $this->assertNotSame(ContractErrorMap::label('data.item_id'), ContractErrorMap::label('data.package_description'));
    }
}
