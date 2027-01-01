<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\Supplier;
use App\Models\SupplierTransaction;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierTransactionService
{
    public function __construct(private readonly LedgerPostingService $ledgerPostingService) {}

    public function listForSupplier(Supplier $supplier, int $perPage = 15, ?string $fromDate = null, ?string $toDate = null): LengthAwarePaginator
    {
        return $supplier->transactions()
            ->with(['creator:id,name', 'paymentAccount:id,account_number,name', 'offsetAccount:id,account_number,name', 'accountTransaction:id,source_type,source_id'])
            ->when($fromDate && $toDate, fn ($query) => $query->whereBetween('transaction_date', [$fromDate, $toDate]))
            ->latest('transaction_date')
            ->paginate($perPage);
    }

    /**
     * Post a new ledger entry for a supplier and refresh its running balance.
     *
     * Used both for a manually recorded transaction (e.g. a standalone bill
     * payment) and internally by PurchaseService to post the "Purchase" entry
     * a new purchase invoice generates.
     *
     * `account_transaction_id` links the entry to the journal entry that
     * posted it to the general ledger, if any.
     *
     * @param  array{transaction_type: string, invoice_no?: ?string, debit?: ?float, credit?: ?float, payment_account_id?: ?int, offset_account_id?: ?int, account_transaction_id?: ?int, transaction_date: string, notes?: ?string}  $data
     */
    public function create(Supplier $supplier, array $data): SupplierTransaction
    {
        return DB::transaction(function () use ($supplier, $data) {
            $transaction = $supplier->transactions()->create([
                'transaction_type' => $data['transaction_type'],
                'invoice_no' => $data['invoice_no'] ?? null,
                'debit' => $data['debit'] ?? 0,
                'credit' => $data['credit'] ?? 0,
                'payment_account_id' => $data['payment_account_id'] ?? null,
                'offset_account_id' => $data['offset_account_id'] ?? null,
                'account_transaction_id' => $data['account_transaction_id'] ?? null,
                'transaction_date' => $data['transaction_date'],
                'notes' => $data['notes'] ?? null,
                // Set explicitly rather than relying on the DB column default,
                // which the in-memory model wouldn't see until a fresh fetch.
                'status' => true,
                'branch_office_id' => $supplier->branch_office_id,
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]);

            $this->postBillPaymentToLedger($transaction);
            $this->postPurchaseToLedger($transaction);

            return $transaction;
        });
    }

    /**
     * Update an existing ledger entry's amounts in place (rather than
     * reversing and recreating it) and refresh the owning supplier's balance.
     * Used by PurchaseService to keep a purchase's linked ledger entry in
     * sync when the purchase itself is edited.
     *
     * @param  array{transaction_type?: string, invoice_no?: ?string, debit?: ?float, credit?: ?float, transaction_date?: string, notes?: ?string}  $data
     */
    public function updateAmounts(SupplierTransaction $transaction, array $data): SupplierTransaction
    {
        return DB::transaction(function () use ($transaction, $data) {
            $transaction->fill([...$data, 'updated_by' => Auth::id()]);
            $transaction->save();

            return $transaction;
        });
    }

    /**
     * Reverse a transaction's effect on the supplier's balance instead of
     * deleting it, so the ledger keeps a full, auditable history.
     */
    public function reverse(SupplierTransaction $transaction): SupplierTransaction
    {
        if ($transaction->isDocumentLinked()) {
            throw ValidationException::withMessages([
                'transaction' => __('This entry comes from a purchase or bill payment. Reverse or delete that document instead.'),
            ]);
        }

        return DB::transaction(function () use ($transaction) {
            if ($transaction->status && ($transaction->payment_account_id || $transaction->offset_account_id || $transaction->account_transaction_id)) {
                $this->ledgerPostingService->reverse($transaction);
            }

            return $this->deactivateForDocument($transaction);
        });
    }

    /**
     * Mark a supplier transaction as reversed without touching the ledger. The
     * owning document (purchase or bill payment) is responsible for reversing
     * its own journal entry.
     */
    public function deactivateForDocument(SupplierTransaction $transaction): SupplierTransaction
    {
        if (! $transaction->status) {
            return $transaction;
        }

        $transaction->status = false;
        $transaction->notes = trim(($transaction->notes ? $transaction->notes."\n" : '')."Reversed on {$this->today()}.");
        $transaction->updated_by = Auth::id();
        $transaction->save();

        return $transaction;
    }

    private function today(): string
    {
        return now()->toDateString();
    }

    /**
     * Post a standalone bill payment to the general ledger and link it to the
     * supplier ledger entry.
     */
    private function postBillPaymentToLedger(SupplierTransaction $transaction): void
    {
        if (! $transaction->payment_account_id) {
            return;
        }

        $amount = (float) $transaction->debit;
        $payable = $this->ledgerPostingService->automatedAccount(AutomatedAccountService::ACCOUNTS_PAYABLE)
            ?? throw new \RuntimeException(__('The automated account :key is missing. Set it from Automated Accounts.', ['key' => AutomatedAccountService::ACCOUNTS_PAYABLE]));

        $entry = $this->ledgerPostingService->post($transaction, [
            'tr_no' => $transaction->invoice_no,
            'date' => $transaction->transaction_date->toDateString(),
            'general_particular' => $transaction->notes,
        ], [
            ['account_id' => $payable->id, 'debit' => $amount, 'particular' => "{$amount} dr {$payable->id}"],
            ['account_id' => $transaction->payment_account_id, 'credit' => $amount, 'particular' => "{$amount} cr {$transaction->payment_account_id}"],
        ]);

        $transaction->update(['account_transaction_id' => $entry->id]);
    }

    /**
     * Post a manually entered Purchase transaction (not one generated by a
     * Purchase document) to the general ledger: debit the chosen offset
     * account, or Purchases by default, and credit Accounts Payable.
     */
    private function postPurchaseToLedger(SupplierTransaction $transaction): void
    {
        if ($transaction->transaction_type !== 'Purchase'
            || $transaction->account_transaction_id
            || (float) $transaction->credit <= 0) {
            return;
        }

        $amount = (float) $transaction->credit;
        $payable = $this->ledgerPostingService->automatedAccount(AutomatedAccountService::ACCOUNTS_PAYABLE)
            ?? throw new \RuntimeException(__('The automated account :key is missing. Set it from Automated Accounts.', ['key' => AutomatedAccountService::ACCOUNTS_PAYABLE]));

        $offset = $transaction->offset_account_id
            ? ChartOfAccount::find($transaction->offset_account_id)
            : $this->ledgerPostingService->automatedAccount(AutomatedAccountService::PURCHASES);

        if (! $offset) {
            throw new \RuntimeException(__('The automated account :key is missing. Set it from Automated Accounts.', ['key' => AutomatedAccountService::PURCHASES]));
        }

        $entry = $this->ledgerPostingService->post($transaction, [
            'tr_no' => $transaction->invoice_no,
            'date' => $transaction->transaction_date->toDateString(),
            'general_particular' => $transaction->notes,
        ], [
            ['account_id' => $offset->id, 'debit' => $amount, 'particular' => "{$amount} dr {$offset->account_number}"],
            ['account_id' => $payable->id, 'credit' => $amount, 'particular' => "{$amount} cr {$payable->account_number}"],
        ]);

        $transaction->update(['account_transaction_id' => $entry->id]);
    }
}
