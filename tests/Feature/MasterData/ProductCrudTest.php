<?php

namespace Tests\Feature\MasterData;

use App\Models\Category;
use App\Models\Product;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Inventory\InventoryApiTestCase;

class ProductCrudTest extends InventoryApiTestCase
{
    private const VALID = ['sku' => 'HND-01', 'name' => 'Window handle', 'unit' => 'pcs', 'reorder_level' => 5, 'is_active' => true];

    /** SKUs returned by GET /products for the given query string. */
    private function listedSkus(array $query): array
    {
        return $this->getJson('/api/products?'.http_build_query($query))->assertOk()->json('data.*.sku');
    }

    // ----- Create and read ---------------------------------------------------

    #[Test]
    public function a_product_is_created(): void
    {
        $category = Category::create(['name' => 'Accessories']);

        $response = $this->postJson('/api/products', [
            'sku' => 'HND-01',
            'name' => 'Window handle',
            'unit' => 'box',
            'category_id' => $category->id,
            'reorder_level' => 5,
            'is_active' => false,
        ]);

        $response->assertCreated()->assertExactJson(['data' => [
            'id' => Product::where('sku', 'HND-01')->sole()->id,
            'sku' => 'HND-01',
            'name' => 'Window handle',
            'unit' => 'box',
            'category' => ['id' => $category->id, 'name' => 'Accessories'],
            'reorder_level' => 5,
            'is_active' => false,
            'quantity_on_hand' => 0,
            'stock_value' => '0.00',
            'is_low_stock' => true,
            'has_movements' => false,
        ]]);
    }

    #[Test]
    public function omitted_optional_fields_get_defaults_on_create(): void
    {
        $this->postJson('/api/products', ['sku' => 'HND-01', 'name' => 'Window handle'])
            ->assertCreated()
            ->assertJsonPath('data.unit', 'pcs')
            ->assertJsonPath('data.category', null)
            ->assertJsonPath('data.reorder_level', 0)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.is_low_stock', false);
    }

    #[Test]
    public function a_product_is_read_by_sku_with_its_stock_figures(): void
    {
        $this->receive(10, '5.00');
        $this->receive(4, '7.50', 'WS2');
        $this->issue(3);

        // 7 x 5.00 + 4 x 7.50, over both warehouses.
        $this->getJson('/api/products/'.self::SKU)
            ->assertOk()
            ->assertJsonPath('data.sku', self::SKU)
            ->assertJsonPath('data.quantity_on_hand', 11)
            ->assertJsonPath('data.stock_value', '65.00')
            ->assertJsonPath('data.has_movements', true);

        $this->getJson('/api/products/NO-SUCH-SKU')->assertNotFound();
    }

    // ----- List --------------------------------------------------------------

    #[Test]
    public function the_list_carries_stock_figures_per_product(): void
    {
        Product::factory()->create(['sku' => 'AAA']);
        $this->receive(10, '5.00');

        $response = $this->getJson('/api/products')->assertOk();

        $this->assertSame(
            [['AAA', 0, '0.00', false], [self::SKU, 10, '50.00', true]],
            collect($response->json('data'))
                ->map(fn ($p) => [$p['sku'], $p['quantity_on_hand'], $p['stock_value'], $p['has_movements']])
                ->all(),
        );
    }

    #[Test]
    public function the_list_is_paginated_25_per_page(): void
    {
        Product::factory()->count(26)->create(); // 27 with the product from setUp()

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonCount(25, 'data')
            ->assertJsonStructure(['data', 'links' => ['first', 'last', 'prev', 'next'], 'meta'])
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 25)
            ->assertJsonPath('meta.total', 27);

        $this->getJson('/api/products?page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 2);
    }

    #[Test]
    public function pagination_links_keep_the_filters(): void
    {
        Product::factory()->count(26)->create(['is_active' => false]);

        $next = $this->getJson('/api/products?status=inactive')->assertJsonPath('meta.total', 26)->json('links.next');

        $this->assertStringContainsString('status=inactive', $next);
        $this->getJson($next)->assertOk()->assertJsonCount(1, 'data');
    }

    #[Test]
    public function search_matches_part_of_the_sku_or_the_name(): void
    {
        Product::factory()->create(['sku' => 'HND-01', 'name' => 'Window handle']);
        Product::factory()->create(['sku' => 'GLS-04', 'name' => 'Clear glass 4mm']);

        $this->assertSame(['GLS-04'], $this->listedSkus(['search' => 'GLS']));
        $this->assertSame(['HND-01'], $this->listedSkus(['search' => 'handle']));
        $this->assertSame(['HND-01', self::SKU], $this->listedSkus(['search' => 'window']));
        $this->assertSame([], $this->listedSkus(['search' => 'nothing like this']));
    }

    #[Test]
    public function products_are_filtered_by_category(): void
    {
        $category = Category::create(['name' => 'Accessories']);
        Product::factory()->create(['sku' => 'HND-01', 'category_id' => $category->id]);

        $this->assertSame(['HND-01'], $this->listedSkus(['category_id' => $category->id]));
    }

    #[Test]
    public function products_are_filtered_by_status(): void
    {
        Product::factory()->create(['sku' => 'OLD-01', 'is_active' => false]);

        $this->assertSame([self::SKU], $this->listedSkus(['status' => 'active']));
        $this->assertSame(['OLD-01'], $this->listedSkus(['status' => 'inactive']));
        $this->assertSame(['OLD-01', self::SKU], $this->listedSkus([]));
    }

    #[Test]
    public function the_low_stock_filter_returns_only_products_that_need_reordering(): void
    {
        Product::where('sku', self::SKU)->update(['reorder_level' => 5]);
        Product::factory()->create(['sku' => 'LOW-01', 'reorder_level' => 1]);
        Product::factory()->create(['sku' => 'NO-ALERT', 'reorder_level' => 0]);
        $this->receive(6, '5.00');

        $this->assertSame(['LOW-01'], $this->listedSkus(['low_stock' => 1]));
        $this->assertCount(3, $this->listedSkus(['low_stock' => 0]));
    }

    #[Test]
    public function filters_combine_with_the_search(): void
    {
        // The OR inside the search must not bypass the other filters.
        Product::factory()->create(['sku' => 'WIN-OLD', 'name' => 'Window handle', 'is_active' => false]);

        $this->assertSame([self::SKU], $this->listedSkus(['search' => 'win', 'status' => 'active']));
    }

    /** [reorder level, quantity on hand, expected is_low_stock] */
    public static function stockLevels(): array
    {
        return [
            'above the reorder level' => [5, 6, false],
            'at the reorder level' => [5, 5, true],
            'below the reorder level' => [5, 4, true],
            'out of stock' => [5, 0, true],
            'no reorder level, out of stock' => [0, 0, false],
            'no reorder level, in stock' => [0, 3, false],
        ];
    }

    #[Test]
    #[DataProvider('stockLevels')]
    public function is_low_stock_compares_stock_with_the_reorder_level(int $reorderLevel, int $quantity, bool $isLow): void
    {
        Product::where('sku', self::SKU)->update(['reorder_level' => $reorderLevel]);
        if ($quantity > 0) {
            $this->receive($quantity, '5.00')->assertCreated();
        }

        $this->getJson('/api/products/'.self::SKU)
            ->assertJsonPath('data.quantity_on_hand', $quantity)
            ->assertJsonPath('data.is_low_stock', $isLow);

        // The list filter and the report apply the same rule.
        $this->assertSame($isLow ? [self::SKU] : [], $this->listedSkus(['low_stock' => 1]));
        $this->getJson('/api/reports/low-stock')->assertOk()->assertJsonCount($isLow ? 1 : 0, 'data');
    }

    // ----- Update ------------------------------------------------------------

    #[Test]
    public function a_product_without_movements_can_change_every_field(): void
    {
        $category = Category::create(['name' => 'Accessories']);

        $this->putJson('/api/products/'.self::SKU, [
            'sku' => 'HND-01',
            'name' => 'Window handle',
            'unit' => 'box',
            'category_id' => $category->id,
            'reorder_level' => 8,
            'is_active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.sku', 'HND-01')
            ->assertJsonPath('data.name', 'Window handle')
            ->assertJsonPath('data.unit', 'box')
            ->assertJsonPath('data.category', ['id' => $category->id, 'name' => 'Accessories'])
            ->assertJsonPath('data.reorder_level', 8)
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/products/HND-01')->assertOk();
        $this->getJson('/api/products/'.self::SKU)->assertNotFound();
    }

    #[Test]
    public function a_product_can_be_removed_from_its_category(): void
    {
        $category = Category::create(['name' => 'Accessories']);
        Product::factory()->create(['sku' => 'HND-01', 'category_id' => $category->id]);

        $this->putJson('/api/products/HND-01', ['category_id' => null] + self::VALID)
            ->assertOk()
            ->assertJsonPath('data.category', null);
    }

    #[Test]
    public function the_sku_is_locked_once_the_product_has_movements(): void
    {
        $this->receive(10, '5.00');

        $this->putJson('/api/products/'.self::SKU, ['name' => 'Renamed'] + self::VALID)
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertDatabaseMissing('products', ['sku' => 'HND-01']);
        $this->assertDatabaseHas('products', ['sku' => self::SKU, 'name' => 'Window frame profile 6m, white', 'reorder_level' => 0]);
    }

    #[Test]
    public function other_fields_stay_editable_once_the_product_has_movements(): void
    {
        $this->receive(10, '5.00');

        $this->putJson('/api/products/'.self::SKU, ['sku' => self::SKU, 'name' => 'Renamed profile', 'reorder_level' => 3] + self::VALID)
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed profile')
            ->assertJsonPath('data.reorder_level', 3)
            ->assertJsonPath('data.quantity_on_hand', 10);
    }

    // ----- Validation --------------------------------------------------------

    /** [fields that override the valid payload, field expected to fail] */
    public static function invalidInput(): array
    {
        return [
            'missing sku' => [['sku' => null], 'sku'],
            'sku with a space' => [['sku' => 'HND 01'], 'sku'],
            'sku with a slash' => [['sku' => 'HND/01'], 'sku'],
            'sku too long' => [['sku' => str_repeat('X', 51)], 'sku'],
            'missing name' => [['name' => null], 'name'],
            'unit too long' => [['unit' => str_repeat('x', 21)], 'unit'],
            'unknown category' => [['category_id' => 999], 'category_id'],
            'negative reorder level' => [['reorder_level' => -1], 'reorder_level'],
            'fractional reorder level' => [['reorder_level' => 1.5], 'reorder_level'],
            'is_active not a boolean' => [['is_active' => 'maybe'], 'is_active'],
        ];
    }

    #[Test]
    #[DataProvider('invalidInput')]
    public function invalid_input_is_rejected_with_422(array $overrides, string $invalidField): void
    {
        $payload = array_merge(self::VALID, $overrides);

        $this->postJson('/api/products', $payload)
            ->assertStatus(422)->assertOnlyJsonValidationErrors($invalidField);
        $this->putJson('/api/products/'.self::SKU, $payload)
            ->assertStatus(422)->assertOnlyJsonValidationErrors($invalidField);

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseHas('products', ['sku' => self::SKU, 'name' => 'Window frame profile 6m, white']);
    }

    #[Test]
    public function a_sku_used_by_another_product_is_rejected(): void
    {
        Product::factory()->create(['sku' => 'HND-01']);

        $this->postJson('/api/products', self::VALID)
            ->assertStatus(422)->assertJsonValidationErrors('sku');
        $this->putJson('/api/products/'.self::SKU, self::VALID)
            ->assertStatus(422)->assertJsonValidationErrors('sku');

        $this->assertDatabaseCount('products', 2);
    }

    // ----- Delete ------------------------------------------------------------

    #[Test]
    public function a_product_without_movements_is_deleted(): void
    {
        $this->deleteJson('/api/products/'.self::SKU)->assertNoContent();

        $this->assertDatabaseMissing('products', ['sku' => self::SKU]);
    }

    #[Test]
    public function a_product_with_movements_cannot_be_deleted_even_when_out_of_stock(): void
    {
        $this->receive(10, '5.00');
        $this->issue(10);

        $this->deleteJson('/api/products/'.self::SKU)
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertDatabaseHas('products', ['sku' => self::SKU]);
        $this->assertDatabaseCount('stock_movements', 2);
    }
}
