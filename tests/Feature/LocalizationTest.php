<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Arr;
use Tests\Feature\Inventory\InventoryApiTestCase;

/** The API answers in the language of the Accept-Language header; stored data stays as it is. */
class LocalizationTest extends InventoryApiTestCase
{
    public function test_validation_messages_are_arabic_for_an_arabic_request(): void
    {
        $this->arabic()->postJson('/api/categories', [])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'الاسم مطلوب.', 'errors' => ['name' => ['الاسم مطلوب.']]]);
    }

    public function test_the_summary_of_several_errors_is_arabic_too(): void
    {
        $this->arabic()->postJson('/api/stock/issues', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.quantity.0', 'حقل الكمية مطلوب.')
            ->assertJsonPath('message', 'رمز المنتج مطلوب. (وخطآن آخران)');
    }

    public function test_field_names_read_naturally_in_english(): void
    {
        $this->postJson('/api/stock/receipts', [])
            ->assertJsonPath('errors.sku.0', 'The SKU field is required.')
            ->assertJsonPath('errors.unit_cost.0', 'The unit cost field is required.');
    }

    public function test_custom_validation_messages_are_arabic(): void
    {
        Product::where('sku', self::SKU)->update(['is_active' => false]);

        $this->arabic()->postJson('/api/stock/receipts', ['sku' => self::SKU, 'warehouse' => 'MAIN', 'quantity' => 1, 'unit_cost' => '1.00'])
            ->assertJsonPath('errors.sku.0', 'المنتج المختار غير موجود أو غير نشط.');
    }

    public function test_insufficient_stock_is_explained_in_arabic(): void
    {
        $this->receive(2, '5.00');

        $this->arabic()->issue(9)
            ->assertUnprocessable()
            ->assertJsonPath('available', 2)
            ->assertJsonPath('errors.quantity.0', 'رصيد PRF-6000-WH في المخزن MAIN لا يكفي: المطلوب 9، والمتوفر 2.');
    }

    public function test_refusals_are_arabic(): void
    {
        $category = Category::create(['name' => 'Profiles']);
        Product::where('sku', self::SKU)->update(['category_id' => $category->id]);

        $this->arabic()->deleteJson("/api/categories/{$category->id}")
            ->assertConflict()
            ->assertExactJson(['message' => 'لا يزال التصنيف «Profiles» يحتوي على منتجات. انقلها إلى تصنيف آخر أولاً.']);

        $this->arabic()->deleteJson('/api/accounts/1300')
            ->assertConflict()
            ->assertExactJson(['message' => 'لا يمكن حذف الحساب 1300 لأنه يُستخدم في القيود الآلية (config/accounting.php).']);
    }

    public function test_english_refusals_keep_their_wording(): void
    {
        $this->deleteJson('/api/accounts/1300')
            ->assertExactJson(['message' => 'Account 1300 cannot be deleted: it is used for automatic postings (config/accounting.php).']);

        $this->deleteJson('/api/accounts/1000')
            ->assertExactJson(['message' => 'Account 1000 cannot be deleted: it has sub-accounts.']);
    }

    public function test_a_failed_login_is_explained_in_arabic(): void
    {
        User::factory()->create(['email' => 'known@example.com']);

        $this->arabic()->postJson('/api/login', ['email' => 'known@example.com', 'password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'البريد الإلكتروني أو كلمة المرور غير صحيحة.');
    }

    public function test_an_unknown_language_falls_back_to_english(): void
    {
        $this->withHeader('Accept-Language', 'fr-FR,fr;q=0.9')->postJson('/api/categories', [])
            ->assertJsonPath('errors.name.0', 'The name field is required.');
    }

    /** The dashboard translates these descriptions by their English opening (entryDescription in labels.js). */
    public function test_journal_descriptions_are_stored_in_english_whatever_the_language(): void
    {
        $this->arabic();

        $this->receive(5, '5.00')->assertJsonPath('data.journal_entry.description', 'Stock receipt '.self::SKU);
        $this->issue(1)->assertJsonPath('data.journal_entry.description', 'Stock issue '.self::SKU);
        $this->adjust(1, '5.00')->assertJsonPath('data.journal_entry.description', 'Stock count gain '.self::SKU);
        $this->adjust(-1)->assertJsonPath('data.journal_entry.description', 'Stock count loss '.self::SKU);
    }

    public function test_stored_names_are_not_translated(): void
    {
        $this->arabic()->getJson('/api/accounts')->assertJsonPath('data.1.name', Account::where('code', '1300')->value('name'));
    }

    public function test_both_languages_define_the_same_messages_with_the_same_placeholders(): void
    {
        $english = Arr::dot(require lang_path('en/messages.php'));
        $arabic = Arr::dot(require lang_path('ar/messages.php'));

        $this->assertEqualsCanonicalizing(array_keys($english), array_keys($arabic));

        foreach ($english as $key => $text) {
            $this->assertSame($this->placeholders($text), $this->placeholders($arabic[$key]), "Placeholders of messages.{$key}");
        }
    }

    private function arabic(): static
    {
        return $this->withHeader('Accept-Language', 'ar');
    }

    /** @return list<string> */
    private function placeholders(string $text): array
    {
        preg_match_all('/:([a-z]+)/', $text, $matches);
        sort($matches[1]);

        return $matches[1];
    }
}
