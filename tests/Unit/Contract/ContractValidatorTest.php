<?php

namespace Tests\Unit\Contract;

use App\Domain\Contract\ContractValidator;
use Tests\TestCase;

class ContractValidatorTest extends TestCase
{
    private ContractValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->validator = $this->app->make(ContractValidator::class);
    }

    public function test_valid_operation_passes(): void
    {
        $result = $this->validator->validateOperation($this->consumeOperation());

        $this->assertTrue($result->valid, json_encode($result->errors));
        $this->assertSame([], $result->errors);
    }

    public function test_operation_errors_carry_the_field_path(): void
    {
        $operation = $this->consumeOperation();
        $operation['data']['count'] = 0;

        $result = $this->validator->validateOperation($operation);

        $this->assertFalse($result->valid);
        $this->assertArrayHasKey('data.count', $result->errors);
        $this->assertNotEmpty($result->errors['data.count'][0]);
    }

    public function test_missing_and_extra_properties_are_keyed_by_property(): void
    {
        $operation = $this->consumeOperation();
        unset($operation['data']['item_id']);
        $operation['data']['colour'] = 'red';

        $result = $this->validator->validateOperation($operation);

        $this->assertFalse($result->valid);
        $this->assertArrayHasKey('data.item_id', $result->errors);
        $this->assertArrayHasKey('data.colour', $result->errors);
    }

    public function test_unknown_operation_type_is_not_known(): void
    {
        $this->assertFalse($this->validator->knowsOperationType('item.eat'));
        $this->assertTrue($this->validator->knowsOperationType('item.add'));
    }

    public function test_unknown_operation_type_is_invalid(): void
    {
        $operation = $this->consumeOperation();
        $operation['type'] = 'item.eat';

        $result = $this->validator->validateOperation($operation);

        $this->assertFalse($result->valid);
        $this->assertArrayHasKey('type', $result->errors);
    }

    public function test_const_type_must_match_the_schema(): void
    {
        $operation = $this->consumeOperation();
        $operation['type'] = 'item.add';

        $result = $this->validator->validate($operation, 'ItemConsumeOperation');

        $this->assertFalse($result->valid);
        $this->assertArrayHasKey('type', $result->errors);
    }

    public function test_nullable_31_types_are_accepted(): void
    {
        $operation = $this->addOperation();
        $operation['data']['expiry_date'] = null;

        $result = $this->validator->validateOperation($operation);

        $this->assertTrue($result->valid, json_encode($result->errors));

        $operation['data']['expiry_date'] = 20261220;

        $this->assertArrayHasKey('data.expiry_date', $this->validator->validateOperation($operation)->errors);
    }

    public function test_formats_are_checked(): void
    {
        $operation = $this->addOperation();
        $operation['id'] = 'not-a-uuid';
        $operation['data']['expiry_date'] = '2026-13-45';

        $result = $this->validator->validateOperation($operation);

        $this->assertArrayHasKey('id', $result->errors);
        $this->assertArrayHasKey('data.expiry_date', $result->errors);
    }

    public function test_sync_request_envelope(): void
    {
        $valid = $this->validator->validate([
            'cursor' => 0,
            'operations' => [$this->consumeOperation()],
        ], 'SyncRequest');
        $this->assertTrue($valid->valid, json_encode($valid->errors));

        $tooMany = $this->validator->validate([
            'cursor' => 0,
            'operations' => array_fill(0, 501, $this->consumeOperation()),
        ], 'SyncRequest');
        $this->assertFalse($tooMany->valid);
        $this->assertArrayHasKey('operations', $tooMany->errors);

        $negative = $this->validator->validate([
            'cursor' => -1,
            'operations' => [],
        ], 'SyncRequest');
        $this->assertFalse($negative->valid);
        $this->assertArrayHasKey('cursor', $negative->errors);
    }

    public function test_empty_body_is_an_object(): void
    {
        $result = $this->validator->validate([], 'HouseholdCreate');

        $this->assertFalse($result->valid);
        $this->assertSame(['name'], array_keys($result->errors));
    }

    public function test_required_properties_with_a_default_are_still_required(): void
    {
        $result = $this->validator->validate(['locale' => 'it'], 'Settings');

        $this->assertFalse($result->valid);
        $this->assertSame(
            ['timezone', 'showcase_threshold_days', 'notifications_enabled', 'notification_time', 'notification_scope', 'appearance'],
            array_keys($result->errors),
        );
    }

    public function test_unknown_schema_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->validator->validate([], 'NoSuchSchema');
    }

    /**
     * @return array<string, mixed>
     */
    private function consumeOperation(): array
    {
        return [
            'id' => '41d2a6f0-1b3c-4e5d-8f7a-9b0c1d2e3f46',
            'type' => 'item.consume',
            'occurred_at' => '2026-12-06T08:42:00Z',
            'data' => [
                'item_id' => 'b8d0f2a4-6c8e-4a1b-9d3f-5e7a9c1b3d5f',
                'count' => 1,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function addOperation(): array
    {
        return [
            'id' => '41d2a6f0-1b3c-4e5d-8f7a-9b0c1d2e3f45',
            'type' => 'item.add',
            'occurred_at' => '2026-12-06T07:35:00Z',
            'data' => [
                'item_id' => 'f1a3c5e7-9b0d-4f2a-8c4e-6a8b0c2d4e6f',
                'product_id' => '3f9d7b5a-1c3e-4a6f-8d2b-4e6a8c0e2f4a',
                'place_id' => '9b1f6c2e-4a7d-4e1b-8c3f-1d2e3f4a5b6c',
                'count' => 4,
                'expiry_date' => '2026-12-20',
            ],
        ];
    }
}
