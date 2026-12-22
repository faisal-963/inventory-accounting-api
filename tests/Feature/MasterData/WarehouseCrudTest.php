<?php

namespace Tests\Feature\MasterData;

use App\Models\Warehouse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Inventory\InventoryApiTestCase;

class WarehouseCrudTest extends InventoryApiTestCase
{
    private const VALID = ['code' => 'NORTH', 'name' => 'North Warehouse', 'address' => 'Industrial zone', 'is_active' => true];

    #[Test]
    public function a_warehouse_is_created(): void
    {
        $response = $this->postJson('/api/warehouses', ['is_active' => false] + self::VALID);

        $response->assertCreated()->assertExactJson(['data' => [
            'id' => Warehouse::where('code', 'NORTH')->sole()->id,
            'code' => 'NORTH',
            'name' => 'North Warehouse',
            'address' => 'Industrial zone',
            'is_active' => false,
            'quantity_on_hand' => 0,
            'stock_value' => '0.00',
            'has_movements' => false,
        ]]);
    }

    #[Test]
    public function a_new_warehouse_is_active_by_default(): void
    {
        $this->postJson('/api/warehouses', ['code' => 'NORTH', 'name' => 'North Warehouse'])
            ->assertCreated()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.address', null);
    }

    #[Test]
    public function warehouses_are_listed_by_code_with_their_own_stock_figures(): void
    {
        Warehouse::factory()->create(['code' => 'AAA']);
        $this->receive(10, '5.00');
        $this->receive(2, '7.00');
        $this->transfer(4, 'MAIN', 'WS2');

        $response = $this->getJson('/api/warehouses')->assertOk();

        // MAIN keeps 6 x 5.00 + 2 x 7.00; the 4 transferred units keep their cost.
        $this->assertSame(
            [['AAA', 0, '0.00', false], ['MAIN', 8, '44.00', true], ['WS2', 4, '20.00', true]],
            collect($response->json('data'))
                ->map(fn ($w) => [$w['code'], $w['quantity_on_hand'], $w['stock_value'], $w['has_movements']])
                ->all(),
        );
    }

    #[Test]
    public function a_warehouse_is_read_by_code(): void
    {
        $this->receive(10, '5.00');

        $this->getJson('/api/warehouses/MAIN')
            ->assertOk()
            ->assertJsonPath('data.name', 'Main Warehouse')
            ->assertJsonPath('data.quantity_on_hand', 10)
            ->assertJsonPath('data.stock_value', '50.00');

        $this->getJson('/api/warehouses/NOWHERE')->assertNotFound();
    }

    #[Test]
    public function a_warehouse_without_movements_can_change_every_field(): void
    {
        $this->putJson('/api/warehouses/WS2', ['is_active' => false] + self::VALID)
            ->assertOk()
            ->assertJsonPath('data.code', 'NORTH')
            ->assertJsonPath('data.name', 'North Warehouse')
            ->assertJsonPath('data.address', 'Industrial zone')
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/warehouses/WS2')->assertNotFound();
    }

    #[Test]
    public function the_code_is_locked_once_the_warehouse_has_movements(): void
    {
        $this->receive(10, '5.00');
        $this->transfer(4, 'MAIN', 'WS2');

        // WS2 only ever received a transfer, which counts as a movement too.
        foreach (['MAIN' => 'Main Warehouse', 'WS2' => 'Workshop Store'] as $code => $name) {
            $this->putJson("/api/warehouses/{$code}", self::VALID)
                ->assertConflict()
                ->assertJsonStructure(['message']);

            $this->assertDatabaseHas('warehouses', ['code' => $code, 'name' => $name, 'address' => null]);
        }
    }

    #[Test]
    public function other_fields_stay_editable_once_the_warehouse_has_movements(): void
    {
        $this->receive(10, '5.00');

        $this->putJson('/api/warehouses/MAIN', ['code' => 'MAIN'] + self::VALID)
            ->assertOk()
            ->assertJsonPath('data.name', 'North Warehouse')
            ->assertJsonPath('data.quantity_on_hand', 10);
    }

    /** [fields that override the valid payload, field expected to fail] */
    public static function invalidInput(): array
    {
        return [
            'missing code' => [['code' => null], 'code'],
            'code with a space' => [['code' => 'NO RTH'], 'code'],
            'code too long' => [['code' => str_repeat('X', 21)], 'code'],
            'code already used' => [['code' => 'MAIN'], 'code'],
            'missing name' => [['name' => null], 'name'],
            'address too long' => [['address' => str_repeat('x', 256)], 'address'],
            'is_active not a boolean' => [['is_active' => 'maybe'], 'is_active'],
        ];
    }

    #[Test]
    #[DataProvider('invalidInput')]
    public function invalid_input_is_rejected_with_422(array $overrides, string $invalidField): void
    {
        $payload = array_merge(self::VALID, $overrides);

        $this->postJson('/api/warehouses', $payload)
            ->assertStatus(422)->assertOnlyJsonValidationErrors($invalidField);
        $this->putJson('/api/warehouses/WS2', $payload)
            ->assertStatus(422)->assertOnlyJsonValidationErrors($invalidField);

        $this->assertDatabaseCount('warehouses', 2);
        $this->assertDatabaseHas('warehouses', ['code' => 'WS2', 'name' => 'Workshop Store']);
    }

    #[Test]
    public function a_warehouse_without_movements_is_deleted(): void
    {
        $this->deleteJson('/api/warehouses/WS2')->assertNoContent();

        $this->assertDatabaseMissing('warehouses', ['code' => 'WS2']);
    }

    #[Test]
    public function a_warehouse_with_movements_cannot_be_deleted(): void
    {
        $this->receive(10, '5.00');

        $this->deleteJson('/api/warehouses/MAIN')
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertDatabaseHas('warehouses', ['code' => 'MAIN']);
    }

    #[Test]
    public function a_warehouse_that_only_received_transfers_cannot_be_deleted(): void
    {
        $this->receive(10, '5.00');
        $this->transfer(4, 'MAIN', 'WS2');
        $this->assertDatabaseMissing('stock_movements', ['warehouse_id' => Warehouse::where('code', 'WS2')->value('id')]);

        $this->deleteJson('/api/warehouses/WS2')
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->getJson('/api/warehouses/WS2')->assertOk()->assertJsonPath('data.quantity_on_hand', 4);
    }
}
