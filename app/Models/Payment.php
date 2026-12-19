<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Permission\Traits\HasRoles;

class Payment extends Model
{
    use HasFactory, SoftDeletes, HasRoles;

    public bool $skipLedger = false;

    protected $fillable = [
        'payable_id',
        'payable_type',
        'invoice_id',
        'account_id',
        'type',
        'amount',
        'payment_date',
        'method',
        'reference_no',
        'currency',
        'exchange_rate',
        'status',
        'notes',
        'attachment',
        'received_by',
        'created_by',
        'updated_by',
    ];

    /**
     * 🔹 Polymorphic relation (Invoice, VendorBill, Purchase, etc.)
     */
    public function payable()
    {
        return $this->morphTo();
    }

    /**
     * 🔹 Optional direct link to invoice
     */
    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * 🔹 User who received/processed the payment
     */
    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * 🔹 User who created the payment entry
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * 🔹 User who last updated the payment entry
     */
    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // protected static function booted()
    // {
    //     static::saved(function ($payment) {
    //         $invoice = $payment->payable;
    //         if (!$invoice)
    //             return;

    //         $totalPaid = $invoice->payments()->where('status', 'completed')->sum('amount');

    //         if ($invoice->document_type === 'purchase') {
    //             if ($totalPaid >= $invoice->total_amount) {
    //                 $invoice->update(['status' => 'paid']);
    //             } elseif ($totalPaid > 0) {
    //                 $invoice->update(['status' => 'partial']);
    //             } else {
    //                 $invoice->update(['status' => 'pending']);
    //             }
    //         } else {
    //             $received = $invoice->amount_received;
    //             if ($received >= $invoice->total_amount) {
    //                 $invoice->update(['status' => 'paid']);
    //             } elseif ($received > 0) {
    //                 $invoice->update(['status' => 'partial']);
    //             } else {
    //                 $invoice->update(['status' => 'pending']);
    //             }
    //         }
    //     });

    //     static::created(function ($payment) {

    //         // Only create ledger for completed payments with an account.
    //         if (
    //             !$payment->account_id ||
    //             $payment->status !== 'completed'
    //         ) {
    //             return;
    //         }

    //         $account = Account::find($payment->account_id);

    //         if (!$account) {
    //             return;
    //         }

    //         Ledger::create([
    //             'account_id' => $account->id,
    //             'store_id' => $account->store_id,
    //             'date' => $payment->payment_date,
    //             'transaction_type' => $payment->type === 'outgoing'
    //                 ? 'credit'
    //                 : 'debit',
    //             'payment_mode' => $payment->method,
    //             'amount' => $payment->amount,
    //             'reference' => $payment->reference_no,
    //             'narration' => 'Payment for Invoice #' . $payment->invoice_id,
    //         ]);
    //     });
    // }

    protected static function booted()
    {
        static::saved(function ($payment) {
            $invoice = $payment->payable;
            if (!$invoice) {
                return;
            }

            $totalPaid = $invoice->payments()->where('status', 'completed')->sum('amount');

            if ($invoice->document_type === 'purchase') {
                if ($totalPaid >= $invoice->total_amount) {
                    $invoice->update(['status' => 'paid']);
                } elseif ($totalPaid > 0) {
                    $invoice->update(['status' => 'partial']);
                } else {
                    $invoice->update(['status' => 'pending']);
                }
            } else {
                $received = $invoice->amount_received;
                if ($received >= $invoice->total_amount) {
                    $invoice->update(['status' => 'paid']);
                } elseif ($received > 0) {
                    $invoice->update(['status' => 'partial']);
                } else {
                    $invoice->update(['status' => 'pending']);
                }
            }
        });

        static::created(function ($payment) {
            if ($payment->skipLedger) {
                return;
            }

            // Only create ledger for completed payments with an account.
            if (
                !$payment->account_id ||
                $payment->status !== 'completed'
            ) {
                return;
            }

            $account = Account::find($payment->account_id);

            if (!$account) {
                return;
            }

            $purchaseNo = $payment->invoice?->number ?? $payment->invoice_id;

            $invoice = $payment->invoice ?? $payment->payable;

            $pon = filled($invoice?->purchase_order_to_purchase_invoice_no)
                ? $invoice->purchase_order_to_purchase_invoice_no
                : '-';
            $pch = filled($invoice?->number)
                ? $invoice->number
                : ($payment->invoice_id ?? '-');
            $vendorNo = filled($invoice?->place_of_supply)
                ? $invoice->place_of_supply
                : '-';

            $docLabel = "[{$pon}, {$pch}, {$vendorNo}]";
            $extraNote = filled($payment->notes) ? " — {$payment->notes}" : '';

            Ledger::create([
                'account_id' => $account->id,
                'store_id' => $account->store_id,
                'date' => $payment->payment_date,
                'transaction_type' => $payment->type === 'outgoing'
                    ? 'credit'
                    : 'debit',
                'payment_mode' => $payment->method,
                'amount' => $payment->amount,
                'reference' => $payment->reference_no,
                'narration' => "Purchase Payment for {$docLabel}{$extraNote}",
                // Link this ledger entry to its original payment
                'ledgerable_type' => Payment::class,
                'ledgerable_id' => $payment->id,
            ]);
        });
    }


}
