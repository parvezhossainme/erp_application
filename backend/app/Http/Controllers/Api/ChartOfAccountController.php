<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChartOfAccount\StoreChartOfAccountRequest;
use App\Http\Requests\ChartOfAccount\UpdateChartOfAccountRequest;
use App\Http\Resources\ChartOfAccountResource;
use App\Http\Responses\ApiResponse;
use App\Models\ChartOfAccount;
use App\Services\AutomatedAccountService;
use App\Services\ChartOfAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChartOfAccountController extends Controller
{
    public function __construct(
        private readonly ChartOfAccountService $accountService,
        private readonly AutomatedAccountService $automatedAccounts,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $accounts = $this->accountService->paginate(
            $this->perPage($request),
            $request->string('search')->value() ?: null,
            $request->filled('account_type_id') ? $request->integer('account_type_id') : null,
            $request->filled('parent_id') ? $request->integer('parent_id') : null,
            $request->filled('active_status') ? $request->boolean('active_status') : null,
            $request->filled('is_transaction') ? $request->boolean('is_transaction') : null,
            $request->filled('is_closed') ? $request->boolean('is_closed') : null,
            $request->filled('approved') ? $request->boolean('approved') : null,
        );

        return ApiResponse::success([
            'accounts' => ChartOfAccountResource::collection($accounts),
            'meta' => [
                'current_page' => $accounts->currentPage(),
                'per_page' => $accounts->perPage(),
                'total' => $accounts->total(),
                'last_page' => $accounts->lastPage(),
            ],
        ]);
    }

    /**
     * Every account matching the index filters, unpaginated and trimmed to
     * the fields an account dropdown needs (no balances or audit details).
     */
    public function options(Request $request): JsonResponse
    {
        return ApiResponse::success($this->accountService->options(
            $request->string('search')->value() ?: null,
            $request->filled('account_type_id') ? $request->integer('account_type_id') : null,
            $request->filled('parent_id') ? $request->integer('parent_id') : null,
            $request->filled('active_status') ? $request->boolean('active_status') : null,
            $request->filled('is_transaction') ? $request->boolean('is_transaction') : null,
            $request->filled('is_closed') ? $request->boolean('is_closed') : null,
            $request->filled('approved') ? $request->boolean('approved') : null,
            $request->boolean('include_groups'),
        ));
    }

    /**
     * The open cash/bank (asset transaction) accounts money can be paid from
     * or received into, for screens whose users cannot browse the chart of
     * accounts (e.g. advance salary and salary payment).
     */
    public function paymentAccounts(): JsonResponse
    {
        return ApiResponse::success($this->accountService->paymentAccountOptions());
    }

    /**
     * The direct children of one level of the chart, so a picker can load
     * the hierarchy one level at a time: the top-level accounts of an
     * account type, or the open accounts under a parent account.
     */
    public function children(Request $request): JsonResponse
    {
        $parentId = $request->filled('parent_id') ? $request->integer('parent_id') : null;

        $accounts = ChartOfAccount::query()
            ->when(
                $parentId,
                fn ($query) => $query->where('parent_id', $parentId),
                fn ($query) => $query->whereNull('parent_id')->where('account_type_id', $request->integer('account_type_id')),
            )
            ->active()
            ->where('is_closed', false)
            ->with('accountType:id,normal_balance')
            ->withExists('children as has_children')
            ->withLedgerTotals()
            ->orderBy('account_number')
            ->orderBy('name')
            ->get(['id', 'account_type_id', 'parent_id', 'account_number', 'name', 'opening_balance', 'is_transaction'])
            ->map(fn (ChartOfAccount $account) => [
                'id' => $account->id,
                'account_type_id' => $account->account_type_id,
                'parent_id' => $account->parent_id,
                'account_number' => $account->account_number,
                'name' => $account->name,
                'is_transaction' => (bool) $account->is_transaction,
                'has_children' => (bool) $account->has_children,
                'balance' => $account->balance,
                'opening_balance' => (float) $account->opening_balance,
            ]);

        return ApiResponse::success($accounts);
    }

    public function show(ChartOfAccount $ledger_account): JsonResponse
    {
        return ApiResponse::success(new ChartOfAccountResource($this->accountService->find($ledger_account)));
    }

    public function store(StoreChartOfAccountRequest $request): JsonResponse
    {
        $account = $this->accountService->create($request->validated());

        return ApiResponse::success(new ChartOfAccountResource($account), __('Account created successfully.'), 201);
    }

    public function update(UpdateChartOfAccountRequest $request, ChartOfAccount $ledger_account): JsonResponse
    {
        $account = $this->accountService->update($ledger_account, $request->validated());

        return ApiResponse::success(new ChartOfAccountResource($account), __('Account updated successfully.'));
    }

    public function nextAccountNumber(ChartOfAccount $ledger_account): JsonResponse
    {
        return ApiResponse::success([
            'account_number' => $this->accountService->nextChildAccountNumber($ledger_account),
        ]);
    }

    public function destroy(ChartOfAccount $ledger_account): JsonResponse
    {
        if ($this->automatedAccounts->isAutomatedAccount($ledger_account)) {
            return ApiResponse::error(__('This account is used by automatic postings and cannot be deleted.'), 422);
        }

        if (! $ledger_account->canBeDeleted()) {
            return ApiResponse::error(__('This account is predefined, has child accounts, or has transactions posted against it and cannot be deleted.'), 422);
        }

        $this->accountService->delete($ledger_account);

        return ApiResponse::success(message: __('Account deleted successfully.'));
    }
}
