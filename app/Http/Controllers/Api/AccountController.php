<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\AccountRequest;
use App\Http\Resources\AccountResource;
use App\Models\Account;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Chart of accounts. The list is flat; clients build the tree from parent_code. */
class AccountController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return AccountResource::collection($this->withFigures(Account::query())->orderBy('code')->get());
    }

    public function store(AccountRequest $request): JsonResponse
    {
        $account = Account::create($request->accountData());

        return (new AccountResource($this->reload($account)))->response()->setStatusCode(201);
    }

    public function update(AccountRequest $request, Account $account): AccountResource
    {
        $data = $request->accountData();

        // Posted entries refer to this account: its code and type are part of the accounting history.
        if ($account->lines()->exists() && ($data['code'] !== $account->code || $data['type'] !== $account->type->value)) {
            throw new ConflictException(__('messages.account.has_entries_locked'));
        }

        if ($data['type'] !== $account->type->value && $account->children()->exists()) {
            throw new ConflictException(__('messages.account.children_type'));
        }

        // Without parent_code the account keeps its parent, which has the old type.
        if ($data['type'] !== $account->type->value && $account->parent_id && ! array_key_exists('parent_id', $data)) {
            throw new ConflictException(__('messages.account.parent_code_needed'));
        }

        if ($account->isSystemAccount() && ($data['code'] !== $account->code || $data['type'] !== $account->type->value)) {
            throw new ConflictException(__('messages.account.system_locked'));
        }

        $account->update($data);

        return new AccountResource($this->reload($account));
    }

    public function destroy(Account $account): Response
    {
        $reason = match (true) {
            $account->isSystemAccount() => 'system',
            $account->lines()->exists() => 'entries',
            $account->children()->exists() => 'children',
            default => null,
        };

        if ($reason) {
            throw new ConflictException(__("messages.account.cannot_delete.{$reason}", ['code' => $account->code]));
        }

        $account->delete();

        return response()->noContent();
    }

    /** Debit/credit totals, whether it has lines, and how many sub-accounts. */
    private function withFigures(Builder $query): Builder
    {
        return $query->with('parent:id,code')
            ->withSum('lines as debit', 'debit')
            ->withSum('lines as credit', 'credit')
            ->withExists('lines')
            ->withCount('children');
    }

    private function reload(Account $account): Account
    {
        return $this->withFigures(Account::query())->findOrFail($account->id);
    }
}
