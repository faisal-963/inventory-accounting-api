<?php

namespace Tests\Feature\MasterData;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Inventory\InventoryApiTestCase;

/**
 * Optional fields left out of an update keep their current value, and
 * odd query strings or codes are rejected or ignored instead of failing.
 */
class PartialUpdateTest extends InventoryApiTestCase
{
    #[Test]
    public function renaming_an_inactive_product_does_not_reactivate_it(): void
    {
        $url = '/api/products/'.self::SKU;
        $this->putJson($url, ['sku' => self::SKU, 'name' => 'Profile', 'unit' => 'bar', 'reorder_level' => 30, 'is_active' => false])->assertOk();

        $this->putJson($url, ['sku' => self::SKU, 'name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed')
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.reorder_level', 30)
            ->assertJsonPath('data.unit', 'bar');
    }

    #[Test]
    public function renaming_an_inactive_warehouse_does_not_reactivate_it(): void
    {
        $this->putJson('/api/warehouses/WS2', ['code' => 'WS2', 'name' => 'Store', 'is_active' => false])->assertOk();

        $this->putJson('/api/warehouses/WS2', ['code' => 'WS2', 'name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
    }

    #[Test]
    public function renaming_an_account_keeps_its_parent_and_an_explicit_null_moves_it_to_the_top(): void
    {
        $this->postJson('/api/accounts', ['code' => '1500', 'name' => 'Tools', 'type' => 'asset', 'parent_code' => '1000'])->assertCreated();

        $this->putJson('/api/accounts/1500', ['code' => '1500', 'name' => 'Equipment', 'type' => 'asset'])
            ->assertOk()->assertJsonPath('data.parent_code', '1000');

        $this->putJson('/api/accounts/1500', ['code' => '1500', 'name' => 'Equipment', 'type' => 'expense'])->assertConflict();

        $this->putJson('/api/accounts/1500', ['code' => '1500', 'name' => 'Equipment', 'type' => 'asset', 'parent_code' => null])
            ->assertOk()->assertJsonPath('data.parent_code', null);
    }

    #[Test]
    public function the_type_of_a_system_account_cannot_change_even_without_entries(): void
    {
        $this->putJson('/api/accounts/1300', ['code' => '1300', 'name' => 'Inventory', 'type' => 'expense', 'parent_code' => null])
            ->assertConflict();
    }

    public static function listsWithArrayFilters(): array
    {
        return [
            ['/api/products?search[]=x&category_id[]=1&status[]=active'],
            ['/api/suppliers?search[]=x'],
            ['/api/stock/movements?sku[]=x&type[]=issue&supplier[]=x'],
            ['/api/reports/inventory-valuation?warehouse[]=MAIN'],
        ];
    }

    #[Test]
    #[DataProvider('listsWithArrayFilters')]
    public function filters_that_are_not_text_are_ignored(string $url): void
    {
        $this->getJson($url)->assertOk();
    }

    #[Test]
    public function searching_for_zero_is_a_real_search(): void
    {
        $this->postJson('/api/products', ['sku' => 'ABC', 'name' => 'No digit'])->assertCreated();

        $this->assertSame([self::SKU], $this->getJson('/api/products?search=0')->json('data.*.sku'));
    }

    #[Test]
    public function codes_used_in_urls_must_start_with_a_letter_or_number(): void
    {
        $this->postJson('/api/products', ['sku' => '..', 'name' => 'X'])->assertJsonValidationErrors('sku');
        $this->postJson('/api/warehouses', ['code' => '..', 'name' => 'X'])->assertJsonValidationErrors('code');
        $this->postJson('/api/accounts', ['code' => '..', 'name' => 'X', 'type' => 'asset'])->assertJsonValidationErrors('code');
        $this->postJson('/api/products', ['sku' => 'OK', 'name' => 'X', 'reorder_level' => 5_000_000_000])->assertJsonValidationErrors('reorder_level');
    }
}
