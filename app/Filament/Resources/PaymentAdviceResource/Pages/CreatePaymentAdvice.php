<?php

namespace App\Filament\Resources\PaymentAdviceResource\Pages;

use App\Filament\Resources\PaymentAdviceResource;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\Payment;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\DB;

class CreatePaymentAdvice extends CreateRecord
{
    protected static string $resource = PaymentAdviceResource::class;

    // protected function afterCreate(): void
    // {
    //     $items = $this->data['items_data'] ?? [];

    //     foreach ($items as $row) {
    //         $this->record->items()->create([
    //             'purchase_order_id' => $row['purchase_order_id'],
    //             'po_date' => $row['po_date'],                
    //             'invoice_no' => $row['place_of_supply'],
    //             'amount' => $row['amount'],
    //             'payment_doc_no' => $row['payment_doc_no'],
    //         ]);
    //     }
    // }


    protected function afterCreate(): void
    {
        $items = $this->data['items_data'] ?? [];

        DB::transaction(function () use ($items) {

            foreach ($items as $row) {

                // Save Payment Advice Item
                $this->record->items()->create([
                    'purchase_order_id' => $row['purchase_order_id'],
                    'po_date' => $row['po_date'],
                    'invoice_no' => $row['place_of_supply'],
                    'amount' => $row['amount'],
                    'payment_doc_no' => $row['payment_doc_no'],
                ]);

                // Find completed payment for this Purchase Order
                $payment = Payment::query()
                    ->where('payable_id', $row['purchase_order_id'])
                    ->where('payable_type', Invoice::class)
                    ->where('type', 'outgoing')
                    ->where('status', 'completed')
                    ->latest()
                    ->first();

                if (!$payment) {
                    continue;
                }

                // Update the existing Ledger entry
                Ledger::query()
                    ->where('ledgerable_type', Payment::class)
                    ->where('ledgerable_id', $payment->id)
                    ->update([
                        'payment_advice_id' => $this->record->id,
                    ]);
            }
        });
    }

}
