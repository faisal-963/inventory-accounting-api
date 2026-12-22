<?php

namespace Tests\Feature\MasterData;

use App\Models\Category;
use App\Models\Product;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Inventory\InventoryApiTestCase;

class CategoryCrudTest extends InventoryApiTestCase
{
    #[Test]
    public function a_category_is_created(): void
    {
        $response = $this->postJson('/api/categories', ['name' => 'Profiles', 'description' => 'Frame and sash profiles']);

        $response->assertCreated()->assertExactJson(['data' => [
            'id' => Category::sole()->id,
            'name' => 'Profiles',
            'description' => 'Frame and sash profiles',
            'products_count' => 0,
        ]]);
    }

    #[Test]
    public function the_description_is_optional(): void
    {
        $this->postJson('/api/categories', ['name' => 'Profiles'])
            ->assertCreated()
            ->assertJsonPath('data.description', null);
    }

    #[Test]
    public function categories_are_listed_by_name_with_their_product_counts(): void
    {
        $profiles = Category::create(['name' => 'Profiles']);
        Category::create(['name' => 'Accessories']);
        Product::factory()->count(2)->create(['category_id' => $profiles->id]);

        $response = $this->getJson('/api/categories')->assertOk();

        $this->assertSame(
            [['Accessories', 0], ['Profiles', 2]],
            collect($response->json('data'))->map(fn ($c) => [$c['name'], $c['products_count']])->all(),
        );
    }

    #[Test]
    public function a_category_is_updated(): void
    {
        $category = Category::create(['name' => 'Profiles']);
        Product::factory()->create(['category_id' => $category->id]);

        $this->putJson("/api/categories/{$category->id}", ['name' => 'PVC profiles', 'description' => 'All series'])
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $category->id,
                'name' => 'PVC profiles',
                'description' => 'All series',
                'products_count' => 1,
            ]]);

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'PVC profiles', 'description' => 'All series']);
    }

    #[Test]
    public function a_category_can_keep_its_own_name_on_update(): void
    {
        $category = Category::create(['name' => 'Profiles']);

        $this->putJson("/api/categories/{$category->id}", ['name' => 'Profiles', 'description' => 'New text'])
            ->assertOk()
            ->assertJsonPath('data.description', 'New text');
    }

    #[Test]
    public function a_name_used_by_another_category_is_rejected(): void
    {
        Category::create(['name' => 'Profiles']);
        $other = Category::create(['name' => 'Accessories']);

        $this->postJson('/api/categories', ['name' => 'Profiles'])
            ->assertStatus(422)->assertJsonValidationErrors('name');
        $this->putJson("/api/categories/{$other->id}", ['name' => 'Profiles'])
            ->assertStatus(422)->assertJsonValidationErrors('name');

        $this->assertDatabaseCount('categories', 2);
        $this->assertSame('Accessories', $other->fresh()->name);
    }

    /** [payload, field expected to fail] */
    public static function invalidInput(): array
    {
        return [
            'missing name' => [[], 'name'],
            'blank name' => [['name' => '   '], 'name'],
            'name too long' => [['name' => str_repeat('x', 101)], 'name'],
            'description too long' => [['name' => 'Profiles', 'description' => str_repeat('x', 256)], 'description'],
        ];
    }

    #[Test]
    #[DataProvider('invalidInput')]
    public function invalid_input_is_rejected_with_422(array $payload, string $invalidField): void
    {
        $this->postJson('/api/categories', $payload)
            ->assertStatus(422)
            ->assertOnlyJsonValidationErrors($invalidField);

        $this->assertDatabaseCount('categories', 0);
    }

    #[Test]
    public function an_empty_category_is_deleted(): void
    {
        $category = Category::create(['name' => 'Profiles']);

        $this->deleteJson("/api/categories/{$category->id}")->assertNoContent();

        $this->assertModelMissing($category);
    }

    #[Test]
    public function a_category_with_products_cannot_be_deleted(): void
    {
        $category = Category::create(['name' => 'Profiles']);
        $product = Product::factory()->create(['category_id' => $category->id]);

        $this->deleteJson("/api/categories/{$category->id}")
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertModelExists($category);
        $this->assertSame($category->id, $product->fresh()->category_id);
    }
}
