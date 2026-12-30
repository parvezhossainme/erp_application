<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierTransactionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'supplier_id' => $this->supplier_id,
            'supplier_name' => $this->whenLoaded('supplier', fn () => $this->supplier->name),
            'transaction_type' => $this->transaction_type,
            'invoice_no' => $this->invoice_no,
            'debit' => (float) $this->debit,
            'credit' => (float) $this->credit,
            'transaction_date' => $this->transaction_date?->toDateString(),
            'payment_account_id' => $this->payment_account_id,
            'payment_account_number' => $this->whenLoaded('paymentAccount', fn () => $this->paymentAccount?->account_number),
            'payment_account_name' => $this->whenLoaded('paymentAccount', fn () => $this->paymentAccount?->name),
            'offset_account_id' => $this->offset_account_id,
            'offset_account_number' => $this->whenLoaded('offsetAccount', fn () => $this->offsetAccount?->account_number),
            'offset_account_name' => $this->whenLoaded('offsetAccount', fn () => $this->offsetAccount?->name),
            'notes' => $this->notes,
            'status' => $this->status,
            'reversible' => ! $this->isDocumentLinked(),
            'created_by_name' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
