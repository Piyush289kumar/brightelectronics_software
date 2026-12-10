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

            $purchaseIds = collect($items)
                ->pluck('purchase_order_id')
                ->filter()
                ->unique()
                ->values();

            // Save Payment Advice Items and link individual payment ledgers.
            foreach ($items as $row) {

                $this->record->items()->create([
                    'purchase_order_id' => $row['purchase_order_id'],
                    'po_date' => $row['po_date'],
                    'invoice_no' => $row['place_of_supply'],
                    'amount' => $row['amount'],
                    'payment_doc_no' => $row['payment_doc_no'],
                ]);

                // Existing individual payment handling.
                $payment = Payment::query()
                    ->where('payable_id', $row['purchase_order_id'])
                    ->where('payable_type', Invoice::class)
                    ->where('type', 'outgoing')
                    ->where('status', 'completed')
                    ->latest()
                    ->first();

                if ($payment) {
                    Ledger::query()
                        ->where('ledgerable_type', Payment::class)
                        ->where('ledgerable_id', $payment->id)
                        ->whereNull('payment_advice_id')
                        ->update([
                            'payment_advice_id' => $this->record->id,
                        ]);
                }
            }

            /*
             * Handle consolidated bulk purchase payment ledger.
             */

            $advicePurchaseNumbers = Invoice::query()
                ->whereIn('id', $purchaseIds)
                ->pluck('number')
                ->filter()
                ->map(fn($number) => (string) $number)
                ->values()
                ->all();

            if (empty($advicePurchaseNumbers)) {
                return;
            }

            $bulkLedgers = Ledger::query()
                ->whereNull('payment_advice_id')
                ->where('narration', 'like', 'Bulk Purchase Payment for %')
                ->get();

            foreach ($bulkLedgers as $ledger) {

                // Remove optional notes from the narration.
                $baseNarration = explode(' — ', (string) $ledger->narration, 2)[0];

                $prefix = 'Bulk Purchase Payment for ';

                if (!str_starts_with($baseNarration, $prefix)) {
                    continue;
                }

                // Extract purchase invoice numbers.
                $ledgerPurchaseNumbers = array_values(array_filter(
                    array_map(
                        'trim',
                        explode(',', substr($baseNarration, strlen($prefix)))
                    )
                ));

                // Every invoice covered by this bulk ledger must be
                // included in the current Payment Advice.
                $allIncluded = empty(array_diff(
                    $ledgerPurchaseNumbers,
                    $advicePurchaseNumbers
                ));

                if ($allIncluded && !empty($ledgerPurchaseNumbers)) {

                    $ledger->update([
                        'payment_advice_id' => $this->record->id,
                    ]);
                }
            }
        });
    }


}
