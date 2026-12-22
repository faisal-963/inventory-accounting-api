<?php

namespace Tests\Unit;

use App\Exceptions\UnbalancedJournalEntryException;
use App\Services\Accounting\JournalPoster;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * JournalPoster is the only way to write to the general ledger. It must refuse
 * any entry that is not balanced double-entry, and refuse it before anything is saved.
 * (Uses the Laravel TestCase because posting needs the database and chart of accounts.)
 */
class JournalPosterTest extends TestCase
{
    use RefreshDatabase;

    private JournalPoster $poster;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ChartOfAccountsSeeder::class);
        $this->poster = new JournalPoster();
    }

    #[Test]
    public function it_posts_a_balanced_entry(): void
    {
        $entry = $this->poster->post(Carbon::parse('2026-12-01'), 'Goods received', [
            ['account' => '1300', 'debit' => 5000],
            ['account' => '2100', 'credit' => 5000],
        ]);

        $this->assertSame('Goods received', $entry->description);
        $this->assertCount(2, $entry->lines);
        $this->assertSame(5000, $entry->lines->sum('debit'));
        $this->assertSame(5000, $entry->lines->sum('credit'));
        $this->assertSame(['1300', '2100'], $entry->lines->pluck('account.code')->all());
    }

    #[Test]
    public function it_accepts_an_entry_with_more_than_two_lines(): void
    {
        // e.g. one purchase split over two expense accounts
        $entry = $this->poster->post(Carbon::parse('2026-12-01'), 'Split entry', [
            ['account' => '5100', 'debit' => 3000],
            ['account' => '5200', 'debit' => 2000],
            ['account' => '1300', 'credit' => 5000],
        ]);

        $this->assertCount(3, $entry->lines);
    }

    /** Each case is an invalid set of lines (amounts in cents). */
    public static function invalidEntries(): array
    {
        return [
            'debits do not equal credits' => [[
                ['account' => '1300', 'debit' => 10000],
                ['account' => '2100', 'credit' => 9000],
            ]],
            'single line' => [[
                ['account' => '1300', 'debit' => 10000],
            ]],
            'no lines' => [[]],
            // Totals balance (100 = 100), but line 1 is both a debit and a credit.
            'line with both debit and credit' => [[
                ['account' => '1300', 'debit' => 10000, 'credit' => 5000],
                ['account' => '2100', 'credit' => 5000],
            ]],
            'line with neither debit nor credit' => [[
                ['account' => '1300', 'debit' => 0, 'credit' => 0],
                ['account' => '2100', 'debit' => 5000],
                ['account' => '5100', 'credit' => 5000],
            ]],
            'negative amount' => [[
                ['account' => '1300', 'debit' => -5000],
                ['account' => '2100', 'credit' => -5000],
            ]],
        ];
    }

    #[Test]
    #[DataProvider('invalidEntries')]
    public function it_rejects_an_invalid_entry_and_saves_nothing(array $lines): void
    {
        $this->assertThrows(
            fn () => $this->poster->post(Carbon::parse('2026-12-01'), 'Invalid', $lines),
            UnbalancedJournalEntryException::class,
        );

        $this->assertDatabaseCount('journal_entries', 0);
        $this->assertDatabaseCount('journal_lines', 0);
    }

    #[Test]
    public function an_unknown_account_rolls_back_the_whole_entry(): void
    {
        // The entry header and first line are written before the unknown account
        // is found; the transaction must undo them.
        $this->assertThrows(
            fn () => $this->poster->post(Carbon::parse('2026-12-01'), 'Unknown account', [
                ['account' => '1300', 'debit' => 5000],
                ['account' => '9999', 'credit' => 5000],
            ]),
            ModelNotFoundException::class,
        );

        $this->assertDatabaseCount('journal_entries', 0);
        $this->assertDatabaseCount('journal_lines', 0);
    }
}
