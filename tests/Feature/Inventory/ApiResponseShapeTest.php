<?php

namespace Tests\Feature\Inventory;

use PHPUnit\Framework\Attributes\Test;

/**
 * Regression tests for response details: status codes, the morph type exposed
 * for journal entry sources, and defaults applied when optional fields are null.
 */
class ApiResponseShapeTest extends InventoryApiTestCase
{
    #[Test]
    public function stock_movements_return_201_created(): void
    {
        $this->receive(10, '5.00')->assertCreated();
        $this->issue(1)->assertCreated();
    }

    #[Test]
    public function a_journal_entry_names_its_source_with_a_short_morph_alias(): void
    {
        $this->receive(10, '5.00')
            ->assertJsonPath('data.journal_entry.source.type', 'stock_movement');
    }

    #[Test]
    public function a_product_created_with_a_null_unit_defaults_to_pcs(): void
    {
        $this->postJson('/api/products', ['sku' => 'NEW-1', 'name' => 'New product', 'unit' => null])
            ->assertCreated()
            ->assertJsonPath('data.unit', 'pcs');
    }
}
