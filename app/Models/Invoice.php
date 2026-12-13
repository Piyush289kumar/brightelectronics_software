<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Traits\HasRoles;
class Invoice extends Model
{
    use HasFactory, SoftDeletes, HasRoles;
    protected $fillable = [
        'number',
        'document_type',
        'billable_id',
        'billable_type',
        'destination_store_id',
        'store_id',
        'document_date',
        'due_date',
        'place_of_supply',
        'gst_type',
        'taxable_value',
        'cgst_amount',
        'sgst_amount',
        'igst_amount',
        'gst_amount',
        'total_tax',
        'discount_amount',
        'total_amount',
        'status',
        'notes',
        'document_id',
        'created_by',
        'document_path',
        // Reference No.
        'purchase_req_to_purchase_order_no',
        'purchase_order_to_purchase_invoice_no'
    ];
    /**
     * Polymorphic relation for billable (customer, vendor, etc.)
     */
    public function billable(): MorphTo
    {
        return $this->morphTo();
    }
    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
    public function destinationStore()
    {
        return $this->belongsTo(Store::class, 'destination_store_id');
    }
    public function store()
    {
        return $this->belongsTo(Store::class);
    }
    public function document()
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
    public function getAmountReceivedAttribute()
    {
        return $this->payments()
            ->where('status', 'completed')
            ->sum('amount');
    }
    public function getBalanceAttribute()
    {
        return $this->total_amount - $this->amount_received;
    }

    public function syncLinkedPurchaseCounterpart(): void
    {
        static $syncing = [];
        if (isset($syncing[$this->id])) {
            return;
        }
        $syncing[$this->id] = true;

        try {
            $this->load('items');

            $counterpart = null;

            // Purchase Invoice ('purchase') -> find source Purchase Order ('purchase_order')
            if ($this->document_type === 'purchase' && filled($this->purchase_order_to_purchase_invoice_no)) {
                $counterpart = static::query()
                    ->where('document_type', 'purchase_order')
                    ->where('number', $this->purchase_order_to_purchase_invoice_no)
                    ->first();
            }
            // Purchase Order ('purchase_order') -> find linked Purchase Invoice ('purchase')
            elseif ($this->document_type === 'purchase_order' && filled($this->number)) {
                $counterpart = static::query()
                    ->where('document_type', 'purchase')
                    ->where('purchase_order_to_purchase_invoice_no', $this->number)
                    ->first();
            }

            // 1. Sync Counterpart Document (PON <-> PCH)
            if ($counterpart) {
                DB::transaction(function () use ($counterpart) {
                    $counterpart->updateQuietly([
                        'store_id' => $this->store_id,
                        'billable_type' => $this->billable_type,
                        'billable_id' => $this->billable_id,
                        'gst_type' => $this->gst_type,
                        'taxable_value' => $this->taxable_value,
                        'discount_amount' => $this->discount_amount,
                        'cgst_amount' => $this->cgst_amount,
                        'sgst_amount' => $this->sgst_amount,
                        'igst_amount' => $this->igst_amount,
                        'gst_amount' => $this->gst_amount,
                        'total_tax' => $this->total_tax,
                        'total_amount' => $this->total_amount,
                    ]);

                    // Sync line items 1:1
                    $counterpart->items()->delete();

                    foreach ($this->items as $item) {
                        $counterpart->items()->create([
                            'product_id' => $item->product_id,
                            'description' => $item->description ?? null,
                            'quantity' => $item->quantity,
                            'unit_price' => $item->unit_price,
                            'discount' => $item->discount ?? 0,
                            'discount_amount_per_item' => $item->discount_amount_per_item ?? 0,
                            'cgst_rate' => $item->cgst_rate ?? 0,
                            'sgst_rate' => $item->sgst_rate ?? 0,
                            'igst_rate' => $item->igst_rate ?? 0,
                            'gst_rate' => $item->gst_rate ?? 0,
                            'cgst_amount' => $item->cgst_amount ?? 0,
                            'sgst_amount' => $item->sgst_amount ?? 0,
                            'igst_amount' => $item->igst_amount ?? 0,
                            'gst_amount' => $item->gst_amount ?? 0,
                            'total_amount' => $item->total_amount ?? 0,
                        ]);
                    }
                });
            }

            // 2. Sync Stock In (StoreInventoryIn) grand_total if already imported
            $linkedIds = array_filter([$this->id, $counterpart?->id]);
            StoreInventoryIn::query()
                ->whereIn('purchase_order_id', $linkedIds)
                ->update([
                    'grand_total' => $this->total_amount ?? 0,
                    'discount_amount' => $this->discount_amount ?? 0,
                    'tax_amount' => $this->gst_amount ?? 0,
                ]);
        } finally {
            unset($syncing[$this->id]);
        }
    }
    
    /**
     * Boot method to auto set created_by and document number
     */
    protected static function booted()
    {
        static::creating(function ($invoice) {
            // Set created_by automatically
            if (empty($invoice->created_by)) {
                $invoice->created_by = auth()->id();
            }
            // Generate unique number if not already set
            if (empty($invoice->number)) {
                $prefixMap = [
                    'purchase_order' => 'PON',
                    'purchase' => 'PCH',
                    'invoice' => 'INV',
                    'estimate' => 'EST',
                    'quotation' => 'QTN',
                    'credit_note' => 'CNN',
                    'debit_note' => 'DNN',
                    'delivery_note' => 'DLV',
                    'proforma' => 'PRF',
                    'receipt' => 'RCPT',
                    'payment_voucher' => 'PVN',
                    'transfer_order' => 'TRF', // ✅ Stock transfer prefix
                ];
                $prefix = $prefixMap[$invoice->document_type] ?? 'DOC';
                // 🔒 Use transaction + lock to prevent duplicates
                DB::transaction(function () use ($invoice, $prefix) {
                    $lastNumber = static::withTrashed() // Include soft-deleted invoices
                        ->where('document_type', $invoice->document_type)
                        ->lockForUpdate() // prevent race conditions
                        ->orderBy('id', 'desc')
                        ->value('number');
                    $next = 1;
                    if ($lastNumber) {
                        // Extract numeric part (INV-0005 → 5)
                        $lastNumeric = (int) str_replace($prefix . '-', '', $lastNumber);
                        $next = $lastNumeric + 1;
                    }
                    // $invoice->number = $prefix . '-' . str_pad($next, 4, '0', STR_PAD_LEFT);
                    // ✅ For "invoice" document type — use numeric only
                    if ($invoice->document_type === 'invoice') {
                        $invoice->number = $next;
                    } else {
                        // ✅ For others — keep prefix and padding
                        $invoice->number = $prefix . '-' . str_pad($next, 4, '0', STR_PAD_LEFT);
                    }
                });
            }
        });
        static::deleting(function ($invoice) {
            if ($invoice->document) {
                $invoice->document->delete();
            }
            $invoice->items()->delete();
        });
    }
}
