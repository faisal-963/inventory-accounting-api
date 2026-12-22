<?php

namespace Tests\Feature\MasterData;

use App\Models\Supplier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Inventory\InventoryApiTestCase;

/** Supplier CRUD, and the optional supplier on stock receipts. */
class SupplierCrudTest extends InventoryApiTestCase
{
    private const VALID = [
        'code' => 'SUP-A',
        'name' => 'Alpha Profiles',
        'phone' => '555-0101',
        'email' => 'sales@alpha.example',
        'address' => '1 Factory Road',
    ];

    #[Test]
    public function a_supplier_is_created(): void
    {
        $response = $this->postJson('/api/suppliers', self::VALID);

        $response->assertCreated()->assertExactJson(['data' => [
            'id' => Supplier::sole()->id,
            ...self::VALID,
            'receipts_count' => 0,
            'total_received' => '0.00',
        ]]);
    }

    #[Test]
    public function contact_details_are_optional(): void
    {
        $this->postJson('/api/suppliers', ['code' => 'SUP-A', 'name' => 'Alpha Profiles'])
            ->assertCreated()
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.address', null);
    }

    #[Test]
    public function suppliers_are_listed_by_name_25_per_page(): void
    {
        Supplier::factory()->count(25)->create();
        Supplier::create(['name' => '000 First'] + self::VALID);

        $this->getJson('/api/suppliers')
            ->assertOk()
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('data.0.name', '000 First')
            ->assertJsonStructure(['data', 'links', 'meta'])
            ->assertJsonPath('meta.per_page', 25)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 26);

        $this->getJson('/api/suppliers?page=2')->assertOk()->assertJsonCount(1, 'data');
    }

    /** [search term, codes expected in the result] */
    public static function searches(): array
    {
        return [
            'code' => ['SUP-B', ['SUP-B']],
            'name' => ['alpha prof', ['SUP-A']],
            'email' => ['info@beta', ['SUP-B']],
            'phone' => ['0101', ['SUP-A']],
            'both' => ['SUP-', ['SUP-A', 'SUP-B']],
            'no match' => ['gamma', []],
        ];
    }

    #[Test]
    #[DataProvider('searches')]
    public function search_matches_code_name_email_and_phone(string $term, array $expected): void
    {
        Supplier::create(self::VALID);
        Supplier::create(['code' => 'SUP-B', 'name' => 'Beta Glass', 'phone' => '555-0202', 'email' => 'info@beta.example']);

        $this->assertSame($expected, $this->getJson('/api/suppliers?search='.urlencode($term))->assertOk()->json('data.*.code'));
    }

    #[Test]
    public function a_supplier_is_updated_and_can_keep_its_own_code(): void
    {
        $supplier = Supplier::create(self::VALID);

        $this->putJson("/api/suppliers/{$supplier->id}", ['name' => 'Alpha Group', 'phone' => null] + self::VALID)
            ->assertOk()
            ->assertJsonPath('data.code', 'SUP-A')
            ->assertJsonPath('data.name', 'Alpha Group')
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.email', 'sales@alpha.example');

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'name' => 'Alpha Group', 'phone' => null]);
    }

    /** [fields that override the valid payload, field expected to fail] */
    public static function invalidInput(): array
    {
        return [
            'missing code' => [['code' => null], 'code'],
            'code with a space' => [['code' => 'SUP A'], 'code'],
            'code too long' => [['code' => str_repeat('X', 21)], 'code'],
            'code already used' => [['code' => 'TAKEN'], 'code'],
            'missing name' => [['name' => null], 'name'],
            'invalid email' => [['email' => 'not-an-email'], 'email'],
            'phone too long' => [['phone' => str_repeat('1', 51)], 'phone'],
            'address too long' => [['address' => str_repeat('x', 256)], 'address'],
        ];
    }

    #[Test]
    #[DataProvider('invalidInput')]
    public function invalid_input_is_rejected_with_422(array $overrides, string $invalidField): void
    {
        Supplier::factory()->create(['code' => 'TAKEN']);
        $edited = Supplier::factory()->create(['code' => 'EDITED', 'name' => 'Before']);
        $payload = array_merge(self::VALID, $overrides);

        $this->postJson('/api/suppliers', $payload)
            ->assertStatus(422)->assertOnlyJsonValidationErrors($invalidField);
        $this->putJson("/api/suppliers/{$edited->id}", $payload)
            ->assertStatus(422)->assertOnlyJsonValidationErrors($invalidField);

        $this->assertDatabaseCount('suppliers', 2);
        $this->assertDatabaseHas('suppliers', ['code' => 'EDITED', 'name' => 'Before']);
    }

    #[Test]
    public function a_supplier_without_receipts_is_deleted(): void
    {
        $supplier = Supplier::create(self::VALID);

        $this->deleteJson("/api/suppliers/{$supplier->id}")->assertNoContent();

        $this->assertModelMissing($supplier);
    }

    #[Test]
    public function a_supplier_with_receipts_cannot_be_deleted(): void
    {
        $supplier = Supplier::create(self::VALID);
        $this->receive(10, '5.00', extra: ['supplier' => 'SUP-A']);

        $this->deleteJson("/api/suppliers/{$supplier->id}")
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertModelExists($supplier);
        $this->assertDatabaseHas('stock_movements', ['supplier_id' => $supplier->id]);
    }

    // ----- Receipts ----------------------------------------------------------

    #[Test]
    public function a_receipt_shows_its_supplier(): void
    {
        Supplier::create(self::VALID);
        $expected = ['code' => 'SUP-A', 'name' => 'Alpha Profiles'];

        $response = $this->receive(10, '5.00', extra: ['supplier' => 'SUP-A']);

        $response->assertCreated()->assertJsonPath('data.supplier', $expected);
        $this->getJson('/api/stock/movements/'.$response->json('data.id'))->assertJsonPath('data.supplier', $expected);
        $this->getJson('/api/stock/movements')->assertJsonPath('data.0.supplier', $expected);
    }

    #[Test]
    public function the_supplier_is_optional_on_a_receipt(): void
    {
        $this->receive(10, '5.00')->assertCreated()->assertJsonPath('data.supplier', null);
    }

    #[Test]
    public function an_unknown_supplier_is_rejected(): void
    {
        $this->receive(10, '5.00', extra: ['supplier' => 'NOBODY'])
            ->assertStatus(422)
            ->assertOnlyJsonValidationErrors('supplier');

        $this->assertDatabaseCount('stock_movements', 0);
    }

    #[Test]
    public function receipts_are_counted_and_totalled_per_supplier(): void
    {
        $alpha = Supplier::create(self::VALID);
        $beta = Supplier::factory()->create(['code' => 'SUP-B']);
        $this->receive(10, '5.00', extra: ['supplier' => 'SUP-A']);
        $this->receive(3, '1.25', 'WS2', ['supplier' => 'SUP-A']);
        $this->receive(1, '9.00', extra: ['supplier' => 'SUP-B']);
        $this->receive(1, '100.00');
        $this->issue(5); // issuing the goods does not change what was received

        foreach ([[$alpha, 2, '53.75'], [$beta, 1, '9.00']] as [$supplier, $count, $total]) {
            $this->getJson("/api/suppliers/{$supplier->id}")
                ->assertOk()
                ->assertJsonPath('data.receipts_count', $count)
                ->assertJsonPath('data.total_received', $total);
        }

        $this->getJson('/api/suppliers?search=SUP-A')
            ->assertJsonPath('data.0.receipts_count', 2)
            ->assertJsonPath('data.0.total_received', '53.75');
    }

    #[Test]
    public function movements_are_filtered_by_supplier_code(): void
    {
        Supplier::create(self::VALID);
        Supplier::factory()->create(['code' => 'SUP-B']);
        $id = $this->receive(10, '5.00', extra: ['supplier' => 'SUP-A'])->json('data.id');
        $this->receive(1, '9.00', extra: ['supplier' => 'SUP-B']);
        $this->receive(1, '9.00');

        $this->assertSame([$id], $this->getJson('/api/stock/movements?supplier=SUP-A')->assertOk()->json('data.*.id'));
        $this->getJson('/api/stock/movements?supplier=NOBODY')->assertOk()->assertJsonCount(0, 'data');
    }

    #[Test]
    public function movement_pagination_links_keep_the_supplier_filter(): void
    {
        Supplier::create(self::VALID);
        for ($i = 0; $i < 26; $i++) {
            $this->receive(1, '1.00', extra: ['supplier' => 'SUP-A']);
        }
        $this->receive(1, '1.00');

        $next = $this->getJson('/api/stock/movements?supplier=SUP-A')->assertJsonPath('meta.total', 26)->json('links.next');

        $this->getJson($next)->assertOk()->assertJsonPath('meta.total', 26)->assertJsonCount(1, 'data');
    }
}
