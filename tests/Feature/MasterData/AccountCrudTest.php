<?php

namespace Tests\Feature\MasterData;

use App\Models\Account;
use App\Services\Accounting\JournalPoster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Inventory\InventoryApiTestCase;

/**
 * Chart of accounts. Starts from ChartOfAccountsSeeder: 1000 Assets > 1300 Inventory,
 * 2000 Liabilities > 2100 Accounts Payable, 3000 Equity, and so on.
 */
class AccountCrudTest extends InventoryApiTestCase
{
    private const CASH = ['code' => '1100', 'name' => 'Cash', 'type' => 'asset', 'parent_code' => '1000'];

    private function createAccount(array $overrides = []): void
    {
        $this->postJson('/api/accounts', $overrides + self::CASH)->assertCreated();
    }

    private function account(string $code): array
    {
        return collect($this->getJson('/api/accounts')->assertOk()->json('data'))->firstWhere('code', $code);
    }

    // ----- Create and list ---------------------------------------------------

    #[Test]
    public function an_account_is_created_under_a_parent(): void
    {
        $response = $this->postJson('/api/accounts', self::CASH);

        $response->assertCreated()->assertExactJson(['data' => [
            'id' => Account::byCode('1100')->id,
            'code' => '1100',
            'name' => 'Cash',
            'type' => 'asset',
            'parent_code' => '1000',
            'debit' => '0.00',
            'credit' => '0.00',
            'balance' => '0.00',
            'is_system' => false,
            'has_entries' => false,
            'children_count' => 0,
        ]]);
        $this->assertSame(2, $this->account('1000')['children_count']);
    }

    #[Test]
    public function an_account_without_a_parent_is_a_root_account(): void
    {
        $this->postJson('/api/accounts', ['code' => '6000', 'name' => 'Other expenses', 'type' => 'expense'])
            ->assertCreated()
            ->assertJsonPath('data.parent_code', null);
    }

    #[Test]
    public function accounts_are_listed_flat_in_code_order(): void
    {
        $response = $this->getJson('/api/accounts')->assertOk();

        $this->assertSame(
            ['1000', '1300', '2000', '2100', '3000', '4000', '4900', '5000', '5100', '5200'],
            $response->json('data.*.code'),
        );
        $this->assertSame('1000', $this->account('1300')['parent_code']);
        $this->assertTrue($this->account('1300')['is_system']);
        $this->assertFalse($this->account('1000')['is_system']);
    }

    #[Test]
    public function balances_are_shown_on_the_normal_side_of_each_account(): void
    {
        $this->receive(10, '5.00');  // Dr 1300 50 / Cr 2100 50
        $this->issue(4);             // Dr 5100 20 / Cr 1300 20
        $this->adjust(1, '3.00');    // Dr 1300  3 / Cr 4900  3

        $figures = fn (string $code) => collect($this->account($code))->only(['debit', 'credit', 'balance', 'has_entries'])->all();

        $this->assertSame(['debit' => '53.00', 'credit' => '20.00', 'balance' => '33.00', 'has_entries' => true], $figures('1300'));
        $this->assertSame(['debit' => '0.00', 'credit' => '50.00', 'balance' => '50.00', 'has_entries' => true], $figures('2100'));
        $this->assertSame(['debit' => '0.00', 'credit' => '3.00', 'balance' => '3.00', 'has_entries' => true], $figures('4900'));
        $this->assertSame(['debit' => '20.00', 'credit' => '0.00', 'balance' => '20.00', 'has_entries' => true], $figures('5100'));
        $this->assertSame(['debit' => '0.00', 'credit' => '0.00', 'balance' => '0.00', 'has_entries' => false], $figures('3000'));
    }

    // ----- Validation --------------------------------------------------------

    /** [fields that override the valid payload, field expected to fail] */
    public static function invalidInput(): array
    {
        return [
            'missing code' => [['code' => null], 'code'],
            'code with a space' => [['code' => '11 00'], 'code'],
            'code too long' => [['code' => str_repeat('1', 21)], 'code'],
            'code already used' => [['code' => '1300'], 'code'],
            'missing name' => [['name' => null], 'name'],
            'missing type' => [['type' => null, 'parent_code' => null], 'type'],
            'unknown type' => [['type' => 'income', 'parent_code' => null], 'type'],
            'unknown parent' => [['parent_code' => '9999'], 'parent_code'],
            'parent of another type' => [['parent_code' => '2000'], 'parent_code'],
        ];
    }

    #[Test]
    #[DataProvider('invalidInput')]
    public function invalid_input_is_rejected_with_422(array $overrides, string $invalidField): void
    {
        $payload = array_merge(self::CASH, $overrides);

        $this->postJson('/api/accounts', $payload)
            ->assertStatus(422)->assertOnlyJsonValidationErrors($invalidField);
        $this->putJson('/api/accounts/3000', $payload)
            ->assertStatus(422)->assertOnlyJsonValidationErrors($invalidField);

        $this->assertDatabaseCount('accounts', 10);
        $this->assertDatabaseHas('accounts', ['code' => '3000', 'name' => 'Equity', 'type' => 'equity', 'parent_id' => null]);
    }

    #[Test]
    public function an_account_cannot_be_moved_under_itself_or_a_descendant(): void
    {
        // 1000 Assets > 1100 Cash > 1110 Petty cash
        $this->createAccount();
        $this->createAccount(['code' => '1110', 'name' => 'Petty cash', 'parent_code' => '1100']);

        foreach (['itself' => '1000', 'child' => '1100', 'grandchild' => '1110'] as $parentCode) {
            $this->putJson('/api/accounts/1000', ['code' => '1000', 'name' => 'Assets', 'type' => 'asset', 'parent_code' => $parentCode])
                ->assertStatus(422)
                ->assertOnlyJsonValidationErrors('parent_code');
        }

        $this->assertNull($this->account('1000')['parent_code']);
    }

    // ----- Update ------------------------------------------------------------

    #[Test]
    public function an_account_without_entries_can_change_every_field(): void
    {
        $this->createAccount();

        $this->putJson('/api/accounts/1100', ['code' => '2200', 'name' => 'Loans', 'type' => 'liability', 'parent_code' => '2000'])
            ->assertOk()
            ->assertJsonPath('data.code', '2200')
            ->assertJsonPath('data.name', 'Loans')
            ->assertJsonPath('data.type', 'liability')
            ->assertJsonPath('data.parent_code', '2000');

        $this->assertDatabaseMissing('accounts', ['code' => '1100']);
    }

    #[Test]
    public function an_account_can_move_to_a_sibling_or_to_the_root(): void
    {
        $this->createAccount();
        $this->createAccount(['code' => '1200', 'name' => 'Bank']);

        $this->putJson('/api/accounts/1200', ['code' => '1200', 'name' => 'Bank', 'parent_code' => '1100'] + self::CASH)
            ->assertOk()->assertJsonPath('data.parent_code', '1100');
        $this->putJson('/api/accounts/1200', ['code' => '1200', 'name' => 'Bank', 'parent_code' => null] + self::CASH)
            ->assertOk()->assertJsonPath('data.parent_code', null);
    }

    /** [field that changes on an account with journal lines] */
    public static function lockedChanges(): array
    {
        return [
            'code' => [['code' => '3900']],
            'type' => [['type' => 'liability']],
        ];
    }

    #[Test]
    #[DataProvider('lockedChanges')]
    public function code_and_type_are_locked_once_the_account_has_journal_lines(array $change): void
    {
        $this->postLinesToEquity();

        // 3000 is not a system account, so only the journal lines can lock it.
        $this->putJson('/api/accounts/3000', $change + ['code' => '3000', 'name' => 'Renamed', 'type' => 'equity'])
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertDatabaseHas('accounts', ['code' => '3000', 'name' => 'Equity', 'type' => 'equity']);
    }

    #[Test]
    public function the_name_stays_editable_once_the_account_has_journal_lines(): void
    {
        $this->postLinesToEquity();

        $this->putJson('/api/accounts/3000', ['code' => '3000', 'name' => "Owner's equity", 'type' => 'equity'])
            ->assertOk()
            ->assertJsonPath('data.name', "Owner's equity")
            ->assertJsonPath('data.has_entries', true);
    }

    #[Test]
    public function the_code_of_a_system_account_cannot_change(): void
    {
        // Automatic postings look the account up by code, even before the first entry.
        $this->putJson('/api/accounts/1300', ['code' => '1310', 'name' => 'Inventory', 'type' => 'asset', 'parent_code' => '1000'])
            ->assertConflict();

        $this->assertTrue($this->account('1300')['is_system']);
    }

    #[Test]
    public function the_type_of_an_account_with_children_cannot_change(): void
    {
        // Otherwise the children would end up under a parent of another type.
        $this->putJson('/api/accounts/1000', ['code' => '1000', 'name' => 'Assets', 'type' => 'expense'])
            ->assertConflict();

        $this->assertSame('asset', $this->account('1000')['type']);
    }

    // ----- Delete ------------------------------------------------------------

    #[Test]
    public function an_ordinary_leaf_account_is_deleted(): void
    {
        $this->createAccount();

        $this->deleteJson('/api/accounts/1100')->assertNoContent();

        $this->assertDatabaseMissing('accounts', ['code' => '1100']);
    }

    #[Test]
    public function system_accounts_cannot_be_deleted(): void
    {
        foreach (config('accounting.accounts') as $code) {
            $this->deleteJson("/api/accounts/{$code}")
                ->assertConflict()
                ->assertJsonStructure(['message']);

            $this->assertDatabaseHas('accounts', ['code' => $code]);
        }
    }

    #[Test]
    public function an_account_with_journal_lines_cannot_be_deleted(): void
    {
        $this->postLinesToEquity();

        $this->deleteJson('/api/accounts/3000')
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertDatabaseHas('accounts', ['code' => '3000']);
        $this->assertDatabaseCount('journal_lines', 2);
    }

    #[Test]
    public function an_account_with_children_cannot_be_deleted(): void
    {
        $this->createAccount();
        $this->createAccount(['code' => '1110', 'name' => 'Petty cash', 'parent_code' => '1100']);

        $this->deleteJson('/api/accounts/1100')
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertSame('1100', $this->account('1110')['parent_code']);
    }

    /** Dr Inventory / Cr Equity 100.00: gives the non-system account 3000 a journal line. */
    private function postLinesToEquity(): void
    {
        app(JournalPoster::class)->post(now(), 'Opening stock', [
            ['account' => '1300', 'debit' => 10000],
            ['account' => '3000', 'credit' => 10000],
        ]);
    }
}
