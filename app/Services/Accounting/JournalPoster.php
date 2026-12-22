<?php

namespace App\Services\Accounting;

use App\Exceptions\UnbalancedJournalEntryException;
use App\Models\Account;
use App\Models\JournalEntry;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The single entry point for writing to the general ledger.
 * Every entry is validated as balanced (total debits = total credits) before it is saved.
 */
class JournalPoster
{
    /** @var array<string, int> account code => id */
    private array $accountIds = [];

    /**
     * @param  list<array{account: string, debit?: int, credit?: int, memo?: string}>  $lines
     *         Account codes with amounts in minor units.
     */
    public function post(
        DateTimeInterface $date,
        string $description,
        array $lines,
        ?Model $source = null,
        ?int $userId = null,
    ): JournalEntry {
        $this->assertBalanced($lines);

        return DB::transaction(function () use ($date, $description, $lines, $source, $userId) {
            $entry = JournalEntry::create([
                'entry_date' => $date,
                'description' => $description,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'user_id' => $userId,
            ]);

            foreach ($lines as $line) {
                $entry->lines()->create([
                    'account_id' => $this->accountId($line['account']),
                    'debit' => $line['debit'] ?? 0,
                    'credit' => $line['credit'] ?? 0,
                    'memo' => $line['memo'] ?? null,
                ]);
            }

            return $entry->load('lines.account');
        });
    }

    private function assertBalanced(array $lines): void
    {
        if (count($lines) < 2) {
            throw new UnbalancedJournalEntryException('A journal entry needs at least two lines.');
        }

        $debits = $credits = 0;

        foreach ($lines as $line) {
            $debit = $line['debit'] ?? 0;
            $credit = $line['credit'] ?? 0;

            if ($debit < 0 || $credit < 0 || ($debit > 0) === ($credit > 0)) {
                throw new UnbalancedJournalEntryException(
                    "Each line must have either a positive debit or a positive credit (account {$line['account']})."
                );
            }

            $debits += $debit;
            $credits += $credit;
        }

        if ($debits !== $credits) {
            throw new UnbalancedJournalEntryException("Debits ({$debits}) do not equal credits ({$credits}).");
        }
    }

    private function accountId(string $code): int
    {
        return $this->accountIds[$code] ??= Account::byCode($code)->id;
    }
}
