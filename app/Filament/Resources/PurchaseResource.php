<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PurchaseResource\Pages;
use App\Filament\Resources\EstimateResource\RelationManagers;
use App\Models\Account;
use App\Models\Estimate;
use App\Models\Payment;
use App\Models\Vendor;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use App\Models\Invoice;
use App\Models\Product;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Textarea;
use Illuminate\Support\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Actions\Action;
use Illuminate\Support\Facades\Auth;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;
use TomatoPHP\FilamentDocs\Filament\Resources\DocumentResource\Pages\PrintDocument;
use TomatoPHP\FilamentDocs\Models\Document;
use TomatoPHP\FilamentDocs\Models\DocumentTemplate;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Actions\BulkAction;
use Illuminate\Support\Collection;
use Filament\Forms\Components\Hidden;
use App\Models\StoreInventoryIn;
use Illuminate\Support\Facades\DB;
use Filament\Notifications\Notification;

class PurchaseResource extends BaseResource
{
    protected static ?string $model = Invoice::class;
    protected static ?string $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $navigationGroup = 'Purchase';
    protected static ?string $pluralLabel = 'Purchase Invoice';
    protected static ?string $label = 'Purchase Invoice';
    protected static ?int $navigationSort = 4;

    protected static function permission(string $action): string
    {
        return "{$action}_purchase";
    }

    // // 🔹 Show badge count (only invoices where document_type = 'invoice')
    // public static function getNavigationBadge(): ?string
    // {
    //     return static::getModel()::where('document_type', 'purchase')->count();
    // }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getEloquentQuery()->count();
    }
    // 🔹 Badge color (always primary in your case)
    public static function getNavigationBadgeColor(): ?string
    {
        return 'primary';
    }
    // (Optional) Add tooltip to the badge
    protected static ?string $navigationBadgeTooltip = 'Total number of invoices';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Grid::make(12)
                    ->schema([

                        // Select::make('store_id')
                        //     ->label('Branch')
                        //     ->relationship(
                        //         name: 'store',
                        //         titleAttribute: 'name',
                        //         modifyQueryUsing: function (Builder $query, callable $get) {
                        //             $user = Auth::user();

                        //             if (!$user) {
                        //                 return $query->whereRaw('1 = 0');
                        //             }

                        //             if ($user->hasAnyRole(['Administrator', 'Developer', 'admin'])) {
                        //                 return $query->orderBy('name');
                        //             }

                        //             $storeIds = is_array($user->multi_store_id) ? $user->multi_store_id : [];
                        //             $selectedStoreId = $get('store_id');

                        //             return $query
                        //                 ->where(function (Builder $q) use ($storeIds, $selectedStoreId) {
                        //                     $q->whereIn('id', $storeIds);

                        //                     if ($selectedStoreId) {
                        //                         $q->orWhere('id', $selectedStoreId);
                        //                     }
                        //                 })
                        //                 ->orderBy('name');
                        //         }
                        //     )
                        //     ->getOptionLabelFromRecordUsing(
                        //         fn($record) => "{$record->name} [{$record->code}]"
                        //     )
                        //     ->searchable(['name', 'code'])
                        //     ->preload()
                        //     ->live()
                        //     ->required()
                        //     ->columnSpan(4),


                        Select::make('store_id')
                            ->label('Branch')
                            ->relationship(
                                name: 'store',
                                titleAttribute: 'name',
                                modifyQueryUsing: function (Builder $query) {
                                    $user = Auth::user();

                                    if (!$user) {
                                        return $query->whereRaw('1 = 0');
                                    }

                                    if ($user->hasAnyRole(['Administrator', 'Developer', 'admin'])) {
                                        return $query->orderBy('name');
                                    }

                                    $storeIds = is_array($user->multi_store_id)
                                        ? array_map('intval', $user->multi_store_id)
                                        : [];

                                    if (empty($storeIds)) {
                                        return $query->whereRaw('1 = 0');
                                    }

                                    return $query->whereIn('id', $storeIds)->orderBy('name');
                                }
                            )
                            ->getOptionLabelFromRecordUsing(
                                fn($record) => "{$record->name} [{$record->code}]"
                            )
                            ->searchable(['name', 'code'])
                            ->preload()
                            ->default(fn() => collect(Auth::user()?->multi_store_id ?? [])->map(fn($id) => (int) $id)->first())
                            ->live()
                            ->required()
                            ->columnSpan(4),


                        TextInput::make('number')
                            ->label(fn(callable $get) => match ($get('document_type')) {
                                'purchase_order' => 'PO Number',
                                'purchase' => 'Purchase Number',
                                'invoice' => 'Invoice Number',
                                'estimate' => 'Estimate Number',
                                'quotation' => 'Quotation Number',
                                'credit_note' => 'Credit Note Number',
                                'debit_note' => 'Debit Note Number',
                                'delivery_note' => 'Delivery Note Number',
                                'proforma' => 'Proforma Number',
                                'receipt' => 'Receipt Number',
                                'payment_voucher' => 'Payment Voucher Number',
                                default => 'Document Number',
                            })
                            ->columnSpan(2)
                            ->readonly()
                            ->placeholder('Will be auto-generated')
                            ->unique(ignoreRecord: true),
                        Select::make('billable_type')
                            ->label('Bill To')
                            ->options([
                                'App\Models\Customer' => 'Customer',
                                'App\Models\Vendor' => 'Client',
                            ])->disabled(true)
                            ->columnSpan(2)
                            ->default('App\Models\Vendor') // Always default to Vendor                            
                            ->required()
                            ->dehydrated(true) // 👈 Force saving to DB
                            ->reactive(),
                        Select::make('billable_id')
                            ->label('Select Client')
                            ->options(function (callable $get) {
                                $type = $get('billable_type');
                                if (!$type) {
                                    return [];
                                }
                                return $type::query()->pluck('name', 'id')->toArray();
                            })
                            ->columnSpan(4)
                            ->searchable()
                            ->required()
                            ->reactive()
                            ->createOptionForm([   // 👈 Allow creating a new Vendor directly
                                Grid::make('3')
                                    ->schema([
                                        Forms\Components\TextInput::make('name')
                                            ->label('Client Name')
                                            ->required(),
                                        Forms\Components\TextInput::make('email')
                                            ->label('Email')
                                            ->email(),
                                        Forms\Components\TextInput::make('phone')
                                            ->label('Phone'),
                                    ]),
                            ])
                            ->createOptionUsing(function ($data) {
                                return \App\Models\Vendor::create($data)->name;
                            }),

                    ]),
                Grid::make(4)
                    ->schema([
                        TextInput::make('place_of_supply')
                            ->label('Vendor Purchase Invoice No.')
                            ->placeholder('Enter Vendor invoice number')
                            ->required()
                            ->maxLength(20),
                        Select::make('document_type')
                            ->label('Invoice Type')
                            ->options([
                                'purchase_order' => 'Purchase Order',
                                'purchase' => 'Purchase',
                                'invoice' => 'Invoice',
                                'estimate' => 'Estimate',
                                'quotation' => 'Quotation',
                                'credit_note' => 'Credit Note',
                                'debit_note' => 'Debit Note',
                                'delivery_note' => 'Delivery Note',
                                'proforma' => 'Proforma',
                                'receipt' => 'Receipt',
                                'payment_voucher' => 'Payment Voucher',
                            ])->disabled()
                            ->dehydrated(true) // 👈 Force saving to DB
                            ->required()
                            ->default('purchase') // default selected option
                            ->reactive(), // if you want to use it in dependent logic
                        DatePicker::make('document_date')
                            ->label('Invoice Date')
                            ->required()
                            ->default(now()),
                        DatePicker::make('due_date')
                            ->label('Due Date'),
                    ]),
                Grid::make('1')
                    ->schema([


                        // Select::make('purchase_order_id')
                        //     ->label('Load from Purchase Order')
                        //     ->options(function () {

                        //         // 🔹 Get PO numbers that are already used in purchase invoices
                        //         $usedPoNumbers = Invoice::query()
                        //             ->where('document_type', 'purchase')
                        //             ->whereNotNull('purchase_order_to_purchase_invoice_no')
                        //             ->pluck('purchase_order_to_purchase_invoice_no')
                        //             ->toArray();

                        //         // 🔹 Load only UNUSED purchase orders
                        //         return Invoice::query()
                        //         ->with('store')
                        //             ->where('document_type', 'purchase_order')
                        //             ->whereNotIn('number', $usedPoNumbers)
                        //             ->latest('id')
                        //             ->pluck('number', 'id');
                        //     })
                        //     ->searchable()
                        //     ->reactive()
                        //     ->afterStateUpdated(function ($state, callable $set, callable $get) {

                        //         if (!$state) {
                        //             $set('purchase_order_to_purchase_invoice_no', null);
                        //             $set('billable_id', null);
                        //             $set('gst_type', 'inclusive');
                        //             $set('items', []);
                        //             $set('taxable_value', 0);
                        //             $set('discount_amount', 0);
                        //             $set('gst_amount', 0);
                        //             $set('total_amount', 0);

                        //             return;
                        //         }

                        //         $po = Invoice::with('items')
                        //             ->where('document_type', 'purchase_order')
                        //             ->find($state);

                        //         if (!$po) {
                        //             return;
                        //         }

                        //         // 1. Purchase Order reference
                        //         $set('purchase_order_to_purchase_invoice_no', $po->number);

                        //         if ($po->store_id) {
                        //             $set('store_id', $po->store_id);
                        //         }

                        //         // 2. Vendor
                        //         $set('billable_type', $po->billable_type);
                        //         $set('billable_id', $po->billable_id);

                        //         // 3. Copy dates
                        //         $set('document_date', $po->document_date);
                        //         $set('due_date', $po->due_date);

                        //         // 4. IMPORTANT: Copy original GST type
                        //         $set('gst_type', $po->gst_type ?? 'inclusive');

                        //         // 5. Copy PO items
                        //         $items = $po->items->map(fn($item) => [
                        //             'product_id' => $item->product_id,
                        //             'quantity' => $item->quantity,
                        //             'unit_price' => $item->unit_price,
                        //             'discount' => $item->discount ?? 0,
                        //             'discount_amount_per_item' => $item->discount_amount_per_item ?? 0,
                        //             'gst_rate' => $item->gst_rate ?? 0,
                        //             'gst_amount' => $item->gst_amount ?? 0,
                        //             'total_amount' => $item->total_amount ?? 0,
                        //         ])->values()->toArray();

                        //         $set('items', $items);

                        //         // 6. Recalculate using Purchase Order GST logic
                        //         PurchaseResource::recalculateInvoiceTotals($set, $get);

                        //         // 7. Notes
                        //         $set('notes', 'Converted from Purchase Order: ' . $po->number);
                        //     }),


                        // Select::make('purchase_order_id')
                        //     ->label('Load from Purchase Order')
                        //     ->options(function () {
                        //         $usedPoNumbers = Invoice::query()
                        //             ->where('document_type', 'purchase')
                        //             ->whereNotNull('purchase_order_to_purchase_invoice_no')
                        //             ->pluck('purchase_order_to_purchase_invoice_no')
                        //             ->toArray();

                        //         return Invoice::query()
                        //             ->with('store')
                        //             ->where('document_type', 'purchase_order')
                        //             ->whereNotIn('number', $usedPoNumbers)
                        //             ->latest('id')
                        //             ->get()
                        //             ->mapWithKeys(fn($po) => [
                        //                 $po->id => $po->store
                        //                     ? "{$po->number} — {$po->store->name} [{$po->store->code}]"
                        //                     : $po->number,
                        //             ]);
                        //     })
                        //     ->searchable()
                        //     ->live()
                        //     ->afterStateUpdated(function ($state, callable $set, callable $get) {
                        //         if (!$state) {
                        //             $set('purchase_order_to_purchase_invoice_no', null);
                        //             $set('billable_id', null);
                        //             $set('gst_type', 'inclusive');
                        //             $set('items', []);
                        //             $set('taxable_value', 0);
                        //             $set('discount_amount', 0);
                        //             $set('gst_amount', 0);
                        //             $set('total_amount', 0);

                        //             return;
                        //         }

                        //         $po = Invoice::with('items')
                        //             ->where('document_type', 'purchase_order')
                        //             ->find($state);

                        //         if (!$po) {
                        //             return;
                        //         }

                        //         // 1. Purchase Order reference & Branch from PO
                        //         $set('purchase_order_to_purchase_invoice_no', $po->number);
                        //         $set('store_id', $po->store_id ? (int) $po->store_id : null);

                        //         // 2. Vendor
                        //         $set('billable_type', $po->billable_type);
                        //         $set('billable_id', $po->billable_id);

                        //         // 3. Copy dates
                        //         $set('document_date', $po->document_date);
                        //         $set('due_date', $po->due_date);

                        //         // 4. Copy original GST type
                        //         $set('gst_type', $po->gst_type ?? 'inclusive');

                        //         // 5. Copy PO items
                        //         $items = $po->items->map(fn($item) => [
                        //             'product_id' => $item->product_id,
                        //             'quantity' => $item->quantity,
                        //             'unit_price' => $item->unit_price,
                        //             'discount' => $item->discount ?? 0,
                        //             'discount_amount_per_item' => $item->discount_amount_per_item ?? 0,
                        //             'gst_rate' => $item->gst_rate ?? 0,
                        //             'gst_amount' => $item->gst_amount ?? 0,
                        //             'total_amount' => $item->total_amount ?? 0,
                        //         ])->values()->toArray();

                        //         $set('items', $items);

                        //         // 6. Recalculate totals
                        //         PurchaseResource::recalculateInvoiceTotals($set, $get);

                        //         // 7. Notes
                        //         $set('notes', 'Converted from Purchase Order: ' . $po->number);
                        //     }),


                        // Select::make('purchase_order_id')
                        //     ->label('Load from Purchase Order')
                        //     ->options(function () {
                        //         $user = Auth::user();
                        //         if (!$user) {
                        //             return [];
                        //         }

                        //         $usedPoNumbers = Invoice::query()
                        //             ->where('document_type', 'purchase')
                        //             ->whereNotNull('purchase_order_to_purchase_invoice_no')
                        //             ->pluck('purchase_order_to_purchase_invoice_no')
                        //             ->toArray();

                        //         $query = Invoice::query()
                        //             ->with('store')
                        //             ->where('document_type', 'purchase_order')
                        //             ->whereNotIn('number', $usedPoNumbers);

                        //         if (!$user->hasAnyRole(['Administrator', 'Developer', 'admin'])) {
                        //             $storeIds = is_array($user->multi_store_id)
                        //                 ? array_map('intval', $user->multi_store_id)
                        //                 : [];

                        //             if (empty($storeIds)) {
                        //                 return [];
                        //             }

                        //             $query->whereIn('store_id', $storeIds);
                        //         }

                        //         return $query
                        //             ->latest('id')
                        //             ->get()
                        //             ->mapWithKeys(fn($po) => [
                        //                 $po->id => $po->store
                        //                     ? "{$po->number} — {$po->store->name} [{$po->store->code}]"
                        //                     : $po->number,
                        //             ]);
                        //     }),


                        Select::make('purchase_order_id')
                            ->label('Load from Purchase Order')
                            ->options(function () {
                                $user = Auth::user();
                                if (!$user) {
                                    return [];
                                }

                                $usedPoNumbers = Invoice::query()
                                    ->where('document_type', 'purchase')
                                    ->whereNotNull('purchase_order_to_purchase_invoice_no')
                                    ->pluck('purchase_order_to_purchase_invoice_no')
                                    ->toArray();

                                $query = Invoice::query()
                                    ->with('store')
                                    ->where('document_type', 'purchase_order')
                                    ->whereNotIn('number', $usedPoNumbers);

                                if (!$user->hasAnyRole(['Administrator', 'Developer', 'admin'])) {
                                    $storeIds = is_array($user->multi_store_id)
                                        ? array_map('intval', $user->multi_store_id)
                                        : [];

                                    if (empty($storeIds)) {
                                        return [];
                                    }

                                    $query->whereIn('store_id', $storeIds);
                                }

                                return $query
                                    ->latest('id')
                                    ->get()
                                    ->mapWithKeys(fn($po) => [
                                        $po->id => $po->store
                                            ? "{$po->number} — {$po->store->name} [{$po->store->code}]"
                                            : $po->number,
                                    ]);
                            })
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                if (!$state) {
                                    $set('purchase_order_to_purchase_invoice_no', null);
                                    $set('billable_id', null);
                                    $set('gst_type', 'inclusive');
                                    $set('items', []);
                                    $set('taxable_value', 0);
                                    $set('discount_amount', 0);
                                    $set('gst_amount', 0);
                                    $set('total_amount', 0);

                                    return;
                                }

                                $user = Auth::user();
                                if (!$user) {
                                    $set('purchase_order_id', null);
                                    return;
                                }

                                $po = Invoice::with('items')
                                    ->where('document_type', 'purchase_order')
                                    ->find($state);

                                if (!$po) {
                                    return;
                                }

                                // Prevent non-admins from loading a PO from an unassigned store
                                if (!$user->hasAnyRole(['Administrator', 'Developer', 'admin'])) {
                                    $storeIds = is_array($user->multi_store_id)
                                        ? array_map('intval', $user->multi_store_id)
                                        : [];

                                    if (empty($storeIds) || !in_array((int) $po->store_id, $storeIds, true)) {
                                        $set('purchase_order_id', null);
                                        $set('purchase_order_to_purchase_invoice_no', null);
                                        $set('items', []);
                                        $set('taxable_value', 0);
                                        $set('discount_amount', 0);
                                        $set('gst_amount', 0);
                                        $set('total_amount', 0);

                                        return;
                                    }
                                }

                                // 1. Purchase Order reference & Branch from PO
                                $set('purchase_order_to_purchase_invoice_no', $po->number);
                                $set('store_id', $po->store_id ? (int) $po->store_id : null);

                                // 2. Vendor
                                $set('billable_type', $po->billable_type);
                                $set('billable_id', $po->billable_id);

                                // 3. Copy dates
                                $set('document_date', $po->document_date);
                                $set('due_date', $po->due_date);

                                // 4. Copy original GST type
                                $set('gst_type', $po->gst_type ?? 'inclusive');

                                // 5. Copy PO items
                                $items = $po->items->map(fn($item) => [
                                    'product_id' => $item->product_id,
                                    'quantity' => $item->quantity,
                                    'unit_price' => $item->unit_price,
                                    'discount' => $item->discount ?? 0,
                                    'discount_amount_per_item' => $item->discount_amount_per_item ?? 0,
                                    'gst_rate' => $item->gst_rate ?? 0,
                                    'gst_amount' => $item->gst_amount ?? 0,
                                    'total_amount' => $item->total_amount ?? 0,
                                ])->values()->toArray();

                                $set('items', $items);

                                // 6. Recalculate totals
                                PurchaseResource::recalculateInvoiceTotals($set, $get);

                                // 7. Notes
                                $set('notes', 'Converted from Purchase Order: ' . $po->number);
                            }),

                        Forms\Components\ToggleButtons::make('gst_type')
                            ->label('GST Type')
                            ->options([
                                'exclusive' => 'Exclude GST',
                                'inclusive' => 'Include GST',
                            ])
                            ->inline()
                            ->default('inclusive')
                            ->disabled()
                            ->dehydrated(true),

                        Forms\Components\TextInput::make('purchase_order_to_purchase_invoice_no')
                            ->label('Purchase Order No.')
                            ->readonly()
                            ->dehydrated(true)
                            ->visible(fn($get) => filled($get('purchase_order_to_purchase_invoice_no'))),

                        Repeater::make('items')
                            ->relationship('items')
                            ->label('Items')
                            ->addable(false)
                            ->required()
                            ->reactive()
                            // Recalculate invoice totals only once when entire items array updates
                            ->afterStateUpdated(function (callable $set, callable $get, $state) {
                                InvoiceResource::recalculateInvoiceTotals($set, $get);
                            })
                            ->addActionLabel('Add Item')
                            ->addAction(fn($action) => $action->color('primary'))

                            ->schema([
                                Grid::make(12)
                                    ->schema([
                                        Grid::make(12)
                                            ->schema([
                                                Select::make('product_id')
                                                    ->label('Spare Parts')
                                                    ->options(function () {
                                                        return Product::query()
                                                            ->orderBy('name')
                                                            ->limit(200)
                                                            ->get()
                                                            ->mapWithKeys(fn($p) => [
                                                                $p->id => "{$p->name} ({$p->barcode})",
                                                            ]);
                                                    })
                                                    ->getSearchResultsUsing(function (string $query) {
                                                        return Product::query()
                                                            ->where('name', 'like', "%{$query}%")
                                                            ->orWhere('barcode', 'like', "%{$query}%")
                                                            ->orWhere('sku', 'like', "%{$query}%")
                                                            ->orWhere('id', 'like', "%{$query}%")
                                                            ->limit(50)
                                                            ->get()
                                                            ->mapWithKeys(fn($p) => [
                                                                $p->id => "{$p->name} ({$p->barcode})",
                                                            ]);
                                                    })
                                                    ->getOptionLabelUsing(function ($value): ?string {
                                                        $product = Product::find($value);
                                                        return $product
                                                            ? "{$product->name} ({$product->barcode})"
                                                            : null;
                                                    })
                                                    ->searchable()
                                                    ->required()
                                                    ->reactive()
                                                    ->createOptionForm([
                                                        Grid::make(2)->schema([
                                                            Forms\Components\TextInput::make('name')
                                                                ->label('Product Name')
                                                                ->required(),
                                                            Forms\Components\TextInput::make('barcode')
                                                                ->label('Barcode')
                                                                ->required(),
                                                            Forms\Components\TextInput::make('selling_price')
                                                                ->label('Selling Price')
                                                                ->numeric()
                                                                ->default(0)
                                                                ->required(),
                                                        ]),
                                                    ])
                                                    ->createOptionUsing(function (array $data) {
                                                        $product = Product::create([
                                                            'name' => $data['name'],
                                                            'barcode' => $data['barcode'],
                                                            'selling_price' => $data['selling_price'] ?? 0,
                                                            'purchase_price' => 0,
                                                            'track_inventory' => false,
                                                            'is_active' => false,
                                                            'sku' => 'PRD-' . str_pad((Product::max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
                                                        ]);
                                                        return $product->id;
                                                    })
                                                    ->afterStateUpdated(function (callable $set, $get, $state) {
                                                        if (!$state) {
                                                            return;
                                                        }
                                                        $product = Product::find($state);
                                                        if (!$product) {
                                                            return;
                                                        }
                                                        $set('unit_price', $product->selling_price);
                                                        $set('cgst_rate', 0);
                                                        $set('sgst_rate', 0);
                                                        $set('igst_rate', 0);
                                                        InvoiceResource::recalculateItem($set, $get);
                                                    })
                                                    ->columnSpan(5),
                                                TextInput::make('quantity')
                                                    ->label('Quantity')
                                                    ->numeric()
                                                    ->required()
                                                    ->default(0) // ensures it starts at 0
                                                    ->placeholder('0') // optional, shows 0 when empty
                                                    // ->reactive()
                                                    ->lazy() // <-- update only on blur
                                                    ->afterStateUpdated(function (callable $set, callable $get, $state) {
                                                        // Prevent negative quantity
                                                        if ($state < 0) {
                                                            $set('quantity', 0);
                                                        }
                                                        InvoiceResource::recalculateItem($set, $get);
                                                    })
                                                    ->columnSpan(2),
                                                TextInput::make('unit_price')
                                                    ->label('Unit Price')
                                                    ->numeric()
                                                    ->required()
                                                    ->lazy() // <-- update only on blur
                                                    // ->reactive()
                                                    ->afterStateUpdated(function (callable $set, callable $get, $state) {
                                                        InvoiceResource::recalculateItem($set, $get);
                                                    })
                                                    ->columnSpan(3),
                                                // ✅ Discount percentage input (user editable)
                                                TextInput::make('discount')
                                                    ->label('Discount (%)')
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->maxValue(100)
                                                    ->default(0)
                                                    ->placeholder('0')
                                                    ->lazy()
                                                    ->afterStateUpdated(function (callable $set, callable $get, $state) {
                                                        if ($state < 0)
                                                            $set('discount', 0);
                                                        if ($state > 100)
                                                            $set('discount', 100);
                                                        InvoiceResource::recalculateItem($set, $get);
                                                    })
                                                    ->columnSpan(2),
                                                // ✅ Discount amount (auto-calculated)
                                                TextInput::make('discount_amount_per_item')
                                                    ->label('Discount Amount')
                                                    ->numeric()
                                                    ->disabled()
                                                    ->dehydrated(true)
                                                    ->default(0)
                                                    ->columnSpan(3),
                                                // ✅ Single GST rate input
                                                TextInput::make('gst_rate')
                                                    ->label('GST (%)')
                                                    ->numeric()
                                                    ->default(0)
                                                    ->lazy()
                                                    ->afterStateUpdated(fn($set, $get) => InvoiceResource::recalculateItem($set, $get))
                                                    ->columnSpan(2),
                                                // ✅ Auto calculated fields
                                                TextInput::make('gst_amount')
                                                    ->label('GST Amount')
                                                    ->numeric()
                                                    ->disabled()
                                                    ->dehydrated(true)
                                                    ->default(0)
                                                    ->columnSpan(3),
                                                TextInput::make('total_amount')->label('Total Amount')->numeric()->disabled()->dehydrated(true)->columnSpan(4),
                                            ]),
                                    ]),
                            ]),
                    ]),
                Grid::make(4)
                    ->schema([
                        TextInput::make('taxable_value')
                            ->label('Taxable Value')
                            ->numeric()
                            ->disabled()
                            ->dehydrated(true)
                            ->default(0),
                        TextInput::make('discount_amount')->label('Total Discount Amount')->disabled()->dehydrated(true),
                        TextInput::make('gst_amount')->label('Total GST Amount')->disabled()->dehydrated(true),
                        TextInput::make('total_amount')->label('Grand Total')->disabled()->dehydrated(true),
                    ]),
                Textarea::make('notes')->label('Additional Notes')->rows(3)->columnSpanFull(),
            ]);
    }
    public static function recalculateInvoiceTotals(callable $set, callable $get): void
    {
        $items = $get('items') ?? [];

        $taxableValue = 0;
        $totalGstAmount = 0;
        $totalDiscount = 0;
        $totalAmount = 0;

        foreach ($items as $index => $item) {

            $quantity = (float) ($item['quantity'] ?? 0);
            $unitPrice = (float) ($item['unit_price'] ?? 0);
            $discountPercent = (float) ($item['discount'] ?? 0);
            $gstRate = (float) ($item['gst_rate'] ?? 0);

            // Subtotal before discount
            $subtotal = $quantity * $unitPrice;

            // Discount
            $discountAmount = ($subtotal * $discountPercent) / 100;

            // Amount after discount
            $amountAfterDiscount = $subtotal - $discountAmount;

            // Same GST logic as PurchaseOrderResource
            $isInclusive = $get('gst_type') === 'inclusive';

            if ($isInclusive) {

                $taxable = $amountAfterDiscount / (1 + ($gstRate / 100));

                $gstAmount = $amountAfterDiscount - $taxable;

                $itemTotal = $amountAfterDiscount;
            } else {

                $taxable = $amountAfterDiscount;

                $gstAmount = ($taxable * $gstRate) / 100;

                $itemTotal = $taxable + $gstAmount;
            }

            // Save item values
            $items[$index]['discount_amount_per_item'] = round($discountAmount, 2);
            $items[$index]['gst_amount'] = round($gstAmount, 2);
            $items[$index]['total_amount'] = round($itemTotal, 2);

            // Summary
            $taxableValue += $taxable;
            $totalGstAmount += $gstAmount;
            $totalDiscount += $discountAmount;
            $totalAmount += $itemTotal;
        }

        $set('items', $items);

        $set('taxable_value', round($taxableValue, 2));
        $set('gst_amount', round($totalGstAmount, 2));
        $set('discount_amount', round($totalDiscount, 2));
        $set('total_amount', round($totalAmount, 2));
    }
    public static function recalculateItem(callable $set, callable $get)
    {
        $quantity = (float) ($get('quantity') ?? 0);
        $unitPrice = (float) ($get('unit_price') ?? 0);
        $discountPercent = (float) ($get('discount') ?? 0);
        $gstRate = (float) ($get('gst_rate') ?? 0);

        $subtotal = $quantity * $unitPrice;

        $discountAmount = ($subtotal * $discountPercent) / 100;

        $amountAfterDiscount = $subtotal - $discountAmount;

        $isInclusive = $get('../../gst_type') === 'inclusive';

        if ($isInclusive) {

            $taxable = $amountAfterDiscount / (1 + ($gstRate / 100));

            $gstAmount = $amountAfterDiscount - $taxable;

            $total = $amountAfterDiscount;
        } else {

            $taxable = $amountAfterDiscount;

            $gstAmount = ($taxable * $gstRate) / 100;

            $total = $taxable + $gstAmount;
        }

        $set('gst_amount', round($gstAmount, 2));
        $set('total_amount', round($total, 2));
        $set('discount_amount_per_item', round($discountAmount, 2));
    }
    public static function mutateFormDataBeforeSave(array $data): array
    {
        $taxableValue = 0;
        $cgstAmount = 0;
        $sgstAmount = 0;
        $igstAmount = 0;
        $totalAmount = 0;
        if (!empty($data['items'])) {
            foreach ($data['items'] as &$item) {
                $quantity = $item['quantity'] ?? 0;
                $unitPrice = $item['unit_price'] ?? 0;
                $discount = $item['discount'] ?? 0;
                $cgstRate = $item['cgst_rate'] ?? 0;
                $sgstRate = $item['sgst_rate'] ?? 0;
                $igstRate = $item['igst_rate'] ?? 0;
                $taxable = ($unitPrice * $quantity) - $discount;
                $itemCgstAmount = ($taxable * $cgstRate) / 100;
                $itemSgstAmount = ($taxable * $sgstRate) / 100;
                $itemIgstAmount = ($taxable * $igstRate) / 100;
                $itemTotalAmount = $taxable + $itemCgstAmount + $itemSgstAmount + $itemIgstAmount;
                $item['cgst_amount'] = round($itemCgstAmount, 2);
                $item['sgst_amount'] = round($itemSgstAmount, 2);
                $item['igst_amount'] = round($itemIgstAmount, 2);
                $item['total_amount'] = round($itemTotalAmount, 2);
                $taxableValue += $taxable;
                $cgstAmount += $itemCgstAmount;
                $sgstAmount += $itemSgstAmount;
                $igstAmount += $itemIgstAmount;
                $totalAmount += $itemTotalAmount;
            }
            unset($item);
        }
        $totalTax = $cgstAmount + $sgstAmount + $igstAmount;
        $discount = $data['discount'] ?? 0;
        $totalAmountAfterDiscount = $totalAmount - $discount;
        return array_merge($data, [
            'items' => $data['items'],
            'taxable_value' => round($taxableValue, 2),
            'cgst_amount' => round($cgstAmount, 2),
            'sgst_amount' => round($sgstAmount, 2),
            'igst_amount' => round($igstAmount, 2),
            'total_tax' => round($totalTax, 2),
            'total_amount' => round($totalAmountAfterDiscount, 2),
        ]);
    }

    // public static function getEloquentQuery(): Builder
    // {
    //     $user = Auth::user();

    //     $query = parent::getEloquentQuery()
    //         ->where('document_type', 'purchase'); // Show only 'invoice' documents

    //     // ✅ Restrict visibility for non-admin users
    //     if (!$user->hasRole(['Administrator', 'Developer', 'admin']) && $user->email !== 'vipprow@gmail.com') {
    //         $query->where('created_by', $user->id);
    //     }

    //     return $query;
    // }

    public static function getEloquentQuery(): Builder
    {
        $user = Auth::user();

        $query = parent::getEloquentQuery()
            ->where('document_type', 'purchase');

        if (!$user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasAnyRole(['Administrator', 'Developer', 'admin'])) {
            return $query;
        }

        $storeIds = is_array($user->multi_store_id)
            ? array_map('intval', $user->multi_store_id)
            : [];

        if (empty($storeIds)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('store_id', $storeIds);
    }
    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('store.name')
                    ->label('Branch')
                    ->formatStateUsing(
                        fn($state, $record) =>
                            $record->store
                            ? "{$record->store->name} [{$record->store->code}]"
                            : '-'
                    )
                    ->searchable(['store.name', 'store.code'])
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('number')->label('PCH No.')->sortable()->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('place_of_supply')->label('Vendor Invoice No.')->sortable()->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('purchase_order_to_purchase_invoice_no')->label('Purchase Order')->searchable()->sortable()->default('--'),
                Tables\Columns\TextColumn::make('billable.name')->label('Billed To')->sortable()->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('document_date')->date('d-m-Y')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('due_date')->date('d-m-Y')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('total_amount')->money('INR')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('amount_paid')
                    ->label('Paid')
                    ->money('INR')
                    ->getStateUsing(fn($record) => $record->payments()->where('status', 'completed')->sum('amount'))
                    ->sortable()->toggleable(),

                Tables\Columns\TextColumn::make('balance')
                    ->label('Remaining')
                    ->money('INR')
                    ->getStateUsing(fn($record) => $record->total_amount - $record->payments()->where('status', 'completed')->sum('amount'))
                    ->sortable()->toggleable(),

                Tables\Columns\TextColumn::make('status')->sortable()->toggleable(),
            ])->defaultSort('created_at', 'desc')

            ->filters([
                // Filter by Vendors
                SelectFilter::make('vendor')
                    ->label('Vendor')
                    ->options(
                        Vendor::query()->pluck('name', 'id')
                    )
                    ->searchable()
                    ->query(function ($query, array $data) {
                        if (!$data['value']) {
                            return;
                        }

                        $query->where('billable_type', Vendor::class)
                            ->where('billable_id', $data['value']);
                    }),
                // Filter by status
                SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'pending' => 'Pending',
                        'paid' => 'Paid',
                        'partial' => 'Partial',
                        'cancelled' => 'Cancelled',
                        'completed' => 'Completed',
                    ]),
                // Filter by document date range
                Filter::make('document_date')
                    ->form([
                        DatePicker::make('document_date_from')->label('Date From'),
                        DatePicker::make('document_date_to')->label('Date To'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['document_date_from'], fn($q, $val) => $q->where('document_date', '>=', $val))
                            ->when($data['document_date_to'], fn($q, $val) => $q->where('document_date', '<=', $val));
                    }),

            ])
            ->actions([

                Tables\Actions\ActionGroup::make([
                    // 👇 Generate (or regenerate) and then View
                    Action::make('generateAndViewDocument')
                        ->label('Preview')
                        ->color('info')
                        ->icon('heroicon-s-eye')
                        ->modalHeading('View Document')
                        ->modalButton('Print') // <--------- ADD THIS
                        ->action(function ($record, $livewire) {
                            // after generate doc store same as you already doing
                            // then print automatically:
                            $url = PrintDocument::getUrl(['record' => $record->document_id]);
                            $livewire->js(<<<JS
                                    const iframe = document.createElement('iframe');
                                    iframe.style.position = 'absolute';
                                    iframe.style.width = '0';
                                    iframe.style.height = '0';
                                    iframe.style.border = '0';
                                    iframe.src = "{$url}";
                                    document.body.appendChild(iframe);
                                    iframe.onload = function() {
                                        iframe.contentWindow.focus();
                                        iframe.contentWindow.print();
                                    };
                                JS);
                        })
                        ->modalContent(function ($record) {
                            // 1) Fetch template
                            $template = DocumentTemplate::find(7);
                            $templateBody = (string) ($template->body ?? '');
                            // 2) Build replacements
                            $itemsHtml = $record->items->map(function ($item, $index) {
                                $discountPercent = $item->discount ?? 0; // discount %
                                $discountAmount = $item->discount_amount_per_item ?? 0; // discount ₹
                                $gstRate = $item->gst_rate ?? 0; // GST %
                                $gstAmount = $item->gst_amount ?? 0; // GST ₹
                
                                return "<tr style='border-bottom: 1px solid #000;'>
                <td style='padding:6px; text-align:center; font-weight: 900;'>" . ($index + 1) . "</td>
                <td style='padding:6px;'>{$item->product->name}</td>
                <td style='padding:6px; text-align:center;'>{$item->quantity}</td>
                <td style='padding:2px; text-align:center;'>₹ " . number_format($item->unit_price, 2) . "</td>
                <td style='padding:2px; text-align:center;'>₹ " . number_format($discountAmount, 2) . "<br><small>(" . number_format($discountPercent, 0) . "%)</small></td>
                <td style='padding:2px; text-align:center;'>₹ " . number_format($gstAmount, 2) . "<br><small>(" . number_format($gstRate, 0) . "%)</small></td>
                <td style='padding:2px; text-align:center;'>₹ " . number_format($item->total_amount, 2) . "</td>
            </tr>";
                            })->implode('');
                            $map = [
                                '$PURCHAS_INVOICE_NUMBER' => (string) ($record->number ?? "--"),
                                '$PURCHAS_ORDER_NUMBER' => (string) ($record->purchase_order_to_purchase_invoice_no ?? "--"),
                                '$NUMBER' => (string) ($record->place_of_supply ?? 'N/A'),
                                '$DOCUMENT_DATE' => Carbon::parse($record->document_date)->format('d-m-Y'),
                                '$PLACE_OF_SUPPLY' => (string) ($record->place_of_supply ?? ''),
                                '$ACCOUNT_NAME' => (string) ($record->billable->name ?? ''),
                                '$ACCOUNT_ADDRESS' => (string) ($record->billable->address ?? ''),
                                '$ACCOUNT_PHONE' => (string) ($record->billable->phone ?? ''),
                                '$ACCOUNT_GSTIN' => (string) ($record->billable->gst_number ?? ''),
                                '$ACCOUNT_STATE' => (string) ($record->billable->state ?? ''),
                                '$SUB_TOTAL' => number_format($record->items->sum(fn($i) => (float) $i->unit_price * (float) $i->quantity), 2),
                                '$DISCOUNT' => number_format($record->discount_amount, 2),
                                '$GST_AMOUNT' => number_format($record->gst_amount, 2),
                                '$TOTAL_AMOUNT' => number_format($record->total_amount, 2),
                                '$AMOUNT_RECEIVED' => number_format($record->amount_received, 2),
                                '$AMOUNT_BALANCE' => number_format($record->total_amount - $record->amount_received, 2),
                                '$YOU_SAVED' => number_format($record->discount_amount, 2),
                                '$AMOUNT_IN_WORDS' => \NumberFormatter::create('en_IN', \NumberFormatter::SPELLOUT)->format($record->total_amount),
                                '$ITEMS' => $itemsHtml,
                            ];
                            // 3) Replace vars inside template HTML
                            $body = $templateBody;
                            foreach ($map as $key => $value) {
                                $body = str_replace($key, (string) $value, $body);
                            }
                            // 4) Delete old document if exists
                            if (!empty($record->document_id)) {
                                Document::where('id', $record->document_id)->delete();
                            }
                            // 5) Create new document
                            $document = Document::create([
                                'document_template_id' => 7,
                                'model_type' => Invoice::class,
                                'model_id' => $record->id,
                                'body' => $body,
                            ]);
                            // 6) Update invoice with new document_id
                            $record->document_id = $document->id;
                            $record->save();
                            // 7) Show document preview inside modal
                            return view('filament-docs::print', ['record' => $document]);
                        })
                        ->tooltip('Preview'),

                    // ✅ Generate and then Print (with print preview)
                    Tables\Actions\Action::make('generateAndPrintDocument')
                        ->label('Print')
                        ->color('warning')
                        ->icon('heroicon-s-printer')
                        ->tooltip('Print Document')
                        ->action(function ($record, $livewire) {
                            // 1) Fetch template
                            $template = DocumentTemplate::find(7);
                            $templateBody = (string) ($template->body ?? '');
                            // 2) Build replacements
                            $itemsHtml = $record->items->map(function ($item, $index) {
                                $discountPercent = $item->discount ?? 0; // discount %
                                $discountAmount = $item->discount_amount_per_item ?? 0; // discount ₹
                                $gstRate = $item->gst_rate ?? 0; // GST %
                                $gstAmount = $item->gst_amount ?? 0; // GST ₹
                
                                return "<tr style='border-bottom: 1px solid #000;'>
                <td style='padding:6px; text-align:center; font-weight: 900;'>" . ($index + 1) . "</td>
                <td style='padding:6px;'>{$item->product->name}</td>
                <td style='padding:6px; text-align:center;'>{$item->quantity}</td>
                <td style='padding:2px; text-align:center;'>₹ " . number_format($item->unit_price, 2) . "</td>
                <td style='padding:2px; text-align:center;'>₹ " . number_format($discountAmount, 2) . "<br><small>(" . number_format($discountPercent, 0) . "%)</small></td>
                <td style='padding:2px; text-align:center;'>₹ " . number_format($gstAmount, 2) . "<br><small>(" . number_format($gstRate, 0) . "%)</small></td>
                <td style='padding:2px; text-align:center;'>₹ " . number_format($item->total_amount, 2) . "</td>
            </tr>";
                            })->implode('');
                            $map = [
                                '$PURCHAS_INVOICE_NUMBER' => (string) ($record->number ?? "--"),
                                '$PURCHAS_ORDER_NUMBER' => (string) ($record->purchase_order_to_purchase_invoice_no ?? "--"),
                                '$NUMBER' => (string) ($record->place_of_supply ?? 'N/A'),
                                '$DOCUMENT_DATE' => Carbon::parse($record->document_date)->format('d-m-Y'),
                                '$PLACE_OF_SUPPLY' => (string) ($record->place_of_supply ?? ''),
                                '$ACCOUNT_NAME' => (string) ($record->billable->name ?? ''),
                                '$ACCOUNT_ADDRESS' => (string) ($record->billable->address ?? ''),
                                '$ACCOUNT_PHONE' => (string) ($record->billable->phone ?? ''),
                                '$ACCOUNT_GSTIN' => (string) ($record->billable->gst_number ?? ''),
                                '$ACCOUNT_STATE' => (string) ($record->billable->state ?? ''),
                                '$SUB_TOTAL' => number_format($record->items->sum(fn($i) => (float) $i->unit_price * (float) $i->quantity), 2),
                                '$DISCOUNT' => number_format($record->discount_amount, 2),
                                '$GST_AMOUNT' => number_format($record->gst_amount, 2),
                                '$TOTAL_AMOUNT' => number_format($record->total_amount, 2),
                                '$AMOUNT_RECEIVED' => number_format($record->amount_received, 2),
                                '$AMOUNT_BALANCE' => number_format($record->total_amount - $record->amount_received, 2),
                                '$YOU_SAVED' => number_format($record->discount, 2),
                                '$AMOUNT_IN_WORDS' => \NumberFormatter::create('en_IN', \NumberFormatter::SPELLOUT)->format($record->total_amount),
                                '$ITEMS' => $itemsHtml,
                            ];
                            // 3) Replace vars inside template HTML
                            $body = $templateBody;
                            foreach ($map as $key => $value) {
                                $body = str_replace($key, (string) $value, $body);
                            }
                            // 4) Delete old document if exists
                            if (!empty($record->document_id)) {
                                Document::where('id', $record->document_id)->delete();
                            }
                            // 5) Create new document
                            $document = Document::create([
                                'document_template_id' => 7,
                                'model_type' => Invoice::class,
                                'model_id' => $record->id,
                                'body' => $body,
                            ]);
                            // 6) Update invoice with new document_id
                            $record->document_id = $document->id;
                            $record->save();
                            // 7) Trigger print preview with hidden iframe
                            $url = PrintDocument::getUrl(['record' => $document->id]);
                            $livewire->js(<<<JS
            const iframe = document.createElement('iframe');
            iframe.style.position = 'absolute';
            iframe.style.width = '0';
            iframe.style.height = '0';
            iframe.style.border = '0';
            iframe.src = "{$url}";
            document.body.appendChild(iframe);
            iframe.onload = function() {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            };
        JS);
                        })
                        ->tooltip('Print'),


                    Tables\Actions\Action::make('makePayment')
                        ->label('Make Payment') // icon only
                        ->icon('heroicon-m-banknotes')
                        ->tooltip('Make Payment')
                        ->color('warning') // different color for outgoing
                        ->tooltip('Make Payment') // hover label
                        ->form([
                            // Show Total, Paid, Balance as readonly info
                            Grid::make(3)->schema([
                                TextInput::make('total_amount')
                                    ->label('Total Amount')
                                    ->disabled()
                                    ->default(fn($record) => $record->total_amount),
                                TextInput::make('amount_paid')
                                    ->label('Amount Paid')
                                    ->disabled()
                                    ->default(fn($record) => $record->payments()->where('status', 'completed')->sum('amount')),
                                TextInput::make('balance')
                                    ->label('Balance Due')
                                    ->disabled()
                                    ->default(fn($record) => number_format($record->total_amount - $record->payments()->where('status', 'completed')->sum('amount'), 2)),
                            ]),
                            Grid::make(2)->schema([
                                // Amount to pay (default = remaining balance)
                                TextInput::make('amount')
                                    ->label('Amount to Pay')
                                    ->numeric()
                                    ->readOnly()
                                    ->dehydrated(true)
                                    ->required()
                                    ->default(fn($record) => number_format($record->total_amount - $record->payments()->where('status', 'completed')->sum('amount'), 2, '.', ''))
                                    ->maxValue(fn($record) => number_format($record->total_amount - $record->payments()->where('status', 'completed')->sum('amount'), 2, '.', '')),

                                Select::make('account_id')
                                    ->label('Pay From Current Bank')
                                    ->options(
                                        Account::query()
                                            ->where('account_type', 'current_bank')
                                            ->where('is_active', true)
                                            ->pluck('account_name', 'id')
                                    )
                                    ->searchable()
                                    ->preload()
                                    ->required(),
                            ]),
                            Grid::make(4)->schema([
                                DatePicker::make('payment_date')
                                    ->default(now())
                                    ->required(),
                                Select::make('method')
                                    ->options([
                                        'cash' => 'Cash',
                                        'bank' => 'Bank Transfer',
                                        'current_bank' => 'Current Bank',
                                        'imps' => 'IMPS',
                                        'neft' => 'NEFT',
                                        'upi' => 'UPI',
                                        'cheque' => 'Cheque',
                                        'card' => 'Card',
                                    ])
                                    ->default('imps')
                                    ->required(),
                                TextInput::make('reference_no')->label('Reference No.'),
                                TextInput::make('notes')->label('Notes'),
                            ]),
                        ])
                        ->action(function ($record, array $data, Action $action) {

                            $error = DB::transaction(function () use ($record, $data) {

                                $account = Account::query()
                                    ->where('account_type', 'current_bank')
                                    ->where('is_active', true)
                                    ->lockForUpdate()
                                    ->find($data['account_id']);

                                if (!$account) {
                                    return 'Please select a valid current bank account.';
                                }

                                $amount = (float) $data['amount'];
                                $balance = (float) $account->current_balance;

                                if ($amount > $balance) {
                                    return 'Insufficient balance! Available balance: ₹' . number_format($balance, 2);
                                }

                                Payment::create([
                                    'invoice_id' => $record->id,
                                    'payable_id' => $record->id,
                                    'payable_type' => Invoice::class,
                                    'account_id' => $data['account_id'],
                                    'type' => 'outgoing', // for purchases
                                    'amount' => $data['amount'],
                                    'payment_date' => $data['payment_date'],
                                    'method' => $data['method'],
                                    'reference_no' => $data['reference_no'] ?? null,
                                    'notes' => $data['notes'] ?? null,
                                    'status' => 'completed',
                                    'received_by' => auth()->id(),
                                    'created_by' => auth()->id(),
                                ]);
                                return null;
                            });

                            if ($error) {
                                Notification::make()
                                    ->danger()
                                    ->title('Payment Failed')
                                    ->body($error)
                                    ->persistent()
                                    ->send();

                                $action->halt();
                            }
                        })
                        //->visible(fn($record) => $record->status !== 'paid' && $record->document_type === 'purchase')
                        ->visible(function ($record) {
                            if (
                                $record->status === 'paid' ||
                                $record->document_type !== 'purchase'
                            ) {
                                return false;
                            }

                            // 1. Stock In created directly from this Purchase Invoice (PCH)
                            $stockedInByPurchase = StoreInventoryIn::query()
                                ->where('purchase_order_id', $record->id)
                                ->exists();

                            if ($stockedInByPurchase) {
                                return true;
                            }

                            // 2. Stock In created earlier from the linked Purchase Order (PON)
                            if (filled($record->purchase_order_to_purchase_invoice_no)) {
                                $poId = Invoice::query()
                                    ->where('document_type', 'purchase_order')
                                    ->where('number', $record->purchase_order_to_purchase_invoice_no)
                                    ->value('id');

                                if ($poId) {
                                    return StoreInventoryIn::query()
                                        ->where('purchase_order_id', $poId)
                                        ->exists();
                                }
                            }

                            return false;
                        }),


                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make(),
                ])->dropdown()->tooltip('More actions')
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([


                    // BulkAction::make('bulkMakePayment')
                    //     ->label('Make Payment')
                    //     ->icon('heroicon-m-banknotes')
                    //     ->color('warning')
                    //     ->requiresConfirmation()
                    //     ->modalWidth('7xl')

                    //     /* ---------------------------------
                    //         FORM
                    //     --------------------------------- */
                    //     ->form(function (?Collection $records) {

                    //         $records ??= collect();

                    //         $rows = $records
                    //             ->filter(
                    //                 fn($r) =>
                    //                     $r->document_type === 'purchase'
                    //                     && in_array($r->status, ['draft', 'pending'])
                    //             )
                    //             ->map(function ($record) {

                    //                 $balance = $record->balance;

                    //                 return [
                    //                     'invoice_id' => $record->id,
                    //                     'invoice_no' => $record->number,
                    //                     'amount' => number_format($balance, 2, '.', ''),
                    //                     'payment_date' => now(),
                    //                 ];
                    //             })
                    //             ->values()
                    //             ->toArray();

                    //         return [
                    //             Repeater::make('payments')
                    //                 ->label('Payments')
                    //                 ->schema([

                    //                     Grid::make(2)->schema([


                    //                         Hidden::make('invoice_id'),

                    //                         TextInput::make('invoice_no')
                    //                             ->label('Invoice')
                    //                             ->disabled(),

                    //                         TextInput::make('amount')
                    //                             ->label('Amount to Pay')
                    //                             ->numeric()
                    //                             ->readOnly()
                    //                             ->dehydrated(true)
                    //                             ->required(),

                    //                         Select::make('account_id')
                    //                             ->label('Pay From Current Bank')
                    //                             ->options(
                    //                                 Account::query()
                    //                                     ->where('account_type', 'current_bank')
                    //                                     ->where('is_active', true)
                    //                                     ->pluck('account_name', 'id')
                    //                             )
                    //                             ->searchable()
                    //                             ->preload()
                    //                             ->required(),

                    //                         DatePicker::make('payment_date')
                    //                             ->default(now())
                    //                             ->required(),

                    //                         Select::make('method')
                    //                             ->required()
                    //                             ->options([
                    //                                 'cash' => 'Cash',
                    //                                 'bank' => 'Bank Transfer',
                    //                                 'current_bank' => 'Current Bank',
                    //                                 'imps' => 'IMPS',
                    //                                 'neft' => 'NEFT',
                    //                                 'upi' => 'UPI',
                    //                                 'cheque' => 'Cheque',
                    //                                 'card' => 'Card',
                    //                             ])
                    //                             ->default('imps')
                    //                             ->required(),

                    //                         TextInput::make('reference_no')
                    //                             ->label('Reference No.')->columnSpanFull(),
                    //                     ]),

                    //                 ])
                    //                 ->default($rows)
                    //                 ->reorderable(false)
                    //                 ->addable(false)
                    //                 ->deletable(false)
                    //                 ->disabled(fn() => empty($rows)),
                    //         ];
                    //     })

                    //     /* ---------------------------------
                    //         ACTION
                    //     --------------------------------- */
                    //     ->action(function (?Collection $records, array $data, BulkAction $action) {

                    //         if (empty($data['payments'])) {
                    //             return;
                    //         }

                    //         $error = DB::transaction(function () use ($data) {

                    //             // Get all selected account IDs.
                    //             $accountIds = collect($data['payments'])
                    //                 ->pluck('account_id')
                    //                 ->filter()
                    //                 ->unique()
                    //                 ->values();

                    //             // Lock accounts to prevent concurrent balance changes.
                    //             $accounts = Account::query()
                    //                 ->where('account_type', 'current_bank')
                    //                 ->where('is_active', true)
                    //                 ->whereIn('id', $accountIds)
                    //                 ->lockForUpdate()
                    //                 ->get()
                    //                 ->keyBy('id');

                    //             // Validate accounts and total payment amounts first.
                    //             $requiredAmounts = [];

                    //             foreach ($data['payments'] as $row) {

                    //                 $accountId = $row['account_id'] ?? null;

                    //                 if (!$accountId || !$accounts->has($accountId)) {
                    //                     return 'Please select a valid current bank account for every invoice.';
                    //                 }

                    //                 $requiredAmounts[$accountId] =
                    //                     ($requiredAmounts[$accountId] ?? 0) + (float) $row['amount'];
                    //             }

                    //             foreach ($requiredAmounts as $accountId => $requiredAmount) {

                    //                 $account = $accounts->get($accountId);
                    //                 $balance = (float) $account->current_balance;

                    //                 if ($requiredAmount > $balance) {
                    //                     return 'Insufficient balance in ' . $account->account_name .
                    //                         '. Available: ₹' . number_format($balance, 2) .
                    //                         ', Required: ₹' . number_format($requiredAmount, 2);
                    //                 }
                    //             }

                    //             // All accounts have sufficient balance. Now create payments.
                    //             foreach ($data['payments'] as $row) {

                    //                 $invoice = Invoice::find($row['invoice_id']);

                    //                 if (
                    //                     !$invoice ||
                    //                     $invoice->document_type !== 'purchase' ||
                    //                     $invoice->status === 'paid'
                    //                 ) {
                    //                     continue;
                    //                 }

                    //                 Payment::create([
                    //                     'invoice_id' => $invoice->id,
                    //                     'payable_id' => $invoice->id,
                    //                     'payable_type' => Invoice::class,
                    //                     'account_id' => $row['account_id'],
                    //                     'type' => 'outgoing',
                    //                     'amount' => $row['amount'],
                    //                     'payment_date' => $row['payment_date'],
                    //                     'method' => $row['method'],
                    //                     'reference_no' => $row['reference_no'] ?? null,
                    //                     'status' => 'completed',
                    //                     'received_by' => auth()->id(),
                    //                     'created_by' => auth()->id(),
                    //                 ]);
                    //             }

                    //             return null;
                    //         });

                    //         if ($error) {
                    //             Notification::make()
                    //                 ->danger()
                    //                 ->title('Bulk Payment Failed')
                    //                 ->body($error)
                    //                 ->persistent()
                    //                 ->send();

                    //             $action->halt();
                    //         }
                    //     }),


                    BulkAction::make('bulkMakePayment')
                        ->label('Make Bulk Payment')
                        ->icon('heroicon-m-banknotes')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Bulk Purchase Invoice Payment')
                        ->modalDescription('Pay all selected unpaid purchase invoices in one transaction and record a single combined ledger entry.')
                        ->modalWidth('3xl')
                        ->mountUsing(function (Forms\Form $form, BulkAction $action, ?Collection $records) {
                            $records ??= collect();

                            // 1. Check for unpaid purchase invoices
                            $unpaidPurchases = $records->filter(
                                fn($r) => $r->document_type === 'purchase'
                                    && in_array($r->status, ['draft', 'pending', 'partial'])
                            );

                            if ($unpaidPurchases->isEmpty()) {
                                Notification::make()
                                    ->warning()
                                    ->title('No Eligible Invoices')
                                    ->body('Please select at least one unpaid (draft, pending, or partial) purchase invoice.')
                                    ->send();

                                $action->cancel();
                                return;
                            }

                            // 2. Validate single branch
                            $branchIds = $unpaidPurchases
                                ->pluck('store_id')
                                ->filter()
                                ->unique()
                                ->values();

                            if ($branchIds->count() !== 1) {
                                Notification::make()
                                    ->danger()
                                    ->title('Multiple Branches Selected')
                                    ->body('Please select purchase invoices from the same branch only.')
                                    ->persistent()
                                    ->send();

                                $action->cancel();
                                return;
                            }

                            // 3. Validate single vendor
                            $vendorIds = $unpaidPurchases
                                ->pluck('billable_id')
                                ->filter()
                                ->unique()
                                ->values();

                            if ($vendorIds->count() !== 1) {
                                Notification::make()
                                    ->danger()
                                    ->title('Multiple Vendors Selected')
                                    ->body('Please select purchase invoices from the same vendor only.')
                                    ->persistent()
                                    ->send();

                                $action->cancel();
                                return;
                            }

                            // 4. Validate Stock In
                            $stockedInIds = static::getStockedInPurchaseIds($unpaidPurchases);

                            $missingStockIn = $unpaidPurchases->filter(
                                fn($r) => !in_array($r->id, $stockedInIds)
                            );

                            if ($missingStockIn->isNotEmpty()) {
                                $missingNumbers = $missingStockIn->pluck('number')->filter()->implode(', ');

                                Notification::make()
                                    ->danger()
                                    ->title('Stock In Required Before Payment')
                                    ->body("Complete Stock In first for: {$missingNumbers}")
                                    ->persistent()
                                    ->send();

                                $action->cancel();
                                return;
                            }

                            // ✅ Crucial: load default form values when validation passes
                            $form->fill();
                        })
                        ->form(function (?Collection $records) {
                            $records ??= collect();

                            $unpaidPurchases = $records->filter(
                                fn($r) => $r->document_type === 'purchase'
                                    && in_array($r->status, ['draft', 'pending', 'partial'])
                            );

                            $stockedInIds = static::getStockedInPurchaseIds($unpaidPurchases);

                            $eligible = $unpaidPurchases->filter(
                                fn($r) => in_array($r->id, $stockedInIds)
                            );

                            // Load vendor name + code from selected eligible invoices
                            $vendorLabels = $eligible
                                ->loadMissing('billable')
                                ->pluck('billable')
                                ->filter()
                                ->unique('id')
                                ->map(fn($vendor) => filled($vendor->code)
                                    ? "{$vendor->name} [{$vendor->code}]"
                                    : $vendor->name)
                                ->values()
                                ->implode(', ');

                            $totalPayable = $eligible->sum(function ($record) {
                                $paid = (float) $record->payments()->where('status', 'completed')->sum('amount');
                                return max(0, (float) $record->total_amount - $paid);
                            });

                            $purchaseLines = $eligible
                                ->map(function ($record) {
                                    $pch = $record->number ?: '-';
                                    $pon = $record->purchase_order_to_purchase_invoice_no ?: '-';
                                    $vendorInv = $record->place_of_supply ?: '-';

                                    return "{$pch} | {$pon} | {$vendorInv}";
                                })
                                ->values()
                                ->implode("\n");

                            return [
                                TextInput::make('selected_vendor')
                                    ->label('Selected Vendor (Name & Code)')
                                    ->default($vendorLabels ?: '-')
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->columnSpanFull(),

                                Grid::make(2)->schema([
                                    TextInput::make('selected_count')
                                        ->label('Selected Unpaid Invoices (Stocked In)')
                                        ->default($eligible->count())
                                        ->disabled(),

                                    TextInput::make('total_amount')
                                        ->label('Total Amount to Pay')
                                        ->prefix('₹')
                                        ->default(number_format($totalPayable, 2, '.', ''))
                                        ->readOnly()
                                        ->dehydrated(true)
                                        ->required(),
                                ]),

                                Textarea::make('purchase_numbers_preview')
                                    ->label('Invoices Included (PCH | PON | Vendor Invoice No.)')
                                    ->default($purchaseLines ?: 'No eligible stocked-in unpaid purchase invoices selected.')
                                    ->rows(max(3, min(10, $eligible->count() + 1)))
                                    ->disabled()
                                    ->columnSpanFull(),

                                Grid::make(2)->schema([
                                    Select::make('account_id')
                                        ->label('Pay From Current Bank')
                                        ->options(
                                            Account::query()
                                                ->where('account_type', 'current_bank')
                                                ->where('is_active', true)
                                                ->get()
                                                ->mapWithKeys(fn($acc) => [
                                                    $acc->id => "{$acc->account_name} (₹" . number_format((float) $acc->current_balance, 2) . ")"
                                                ])
                                        )
                                        ->searchable()
                                        ->preload()
                                        ->required(),

                                    DatePicker::make('payment_date')
                                        ->label('Payment Date')
                                        ->default(now())
                                        ->required(),
                                ]),

                                Grid::make(2)->schema([
                                    Select::make('method')
                                        ->label('Payment Mode')
                                        ->options([
                                            'cash' => 'Cash',
                                            'bank' => 'Bank Transfer',
                                            'current_bank' => 'Current Bank',
                                            'imps' => 'IMPS',
                                            'neft' => 'NEFT',
                                            'rtgs' => 'RTGS',
                                            'upi' => 'UPI',
                                            'cheque' => 'Cheque',
                                            'card' => 'Card',
                                        ])
                                        ->default('imps')
                                        ->required(),

                                    TextInput::make('reference_no')
                                        ->label('Reference / UTR No.')
                                        ->placeholder('UTR / Cheque / Transaction ID'),
                                ]),

                                TextInput::make('notes')
                                    ->label('Additional Remarks (Optional)')
                                    ->placeholder('Optional note appended to narration')
                                    ->columnSpanFull(),

                                Forms\Components\Checkbox::make('confirm_bulk_payment')
                                    ->label('I have verified the PCH, PON, and Vendor Invoice No. list above and confirm making this bulk payment.')
                                    ->accepted()
                                    ->required()
                                    ->validationMessages([
                                        'accepted' => 'Please confirm the invoice list before making payment.',
                                        'required' => 'Please confirm the invoice list before making payment.',
                                    ])
                                    ->columnSpanFull(),
                            ];
                        })
                        ->action(function (?Collection $records, array $data, BulkAction $action) {
                            $records ??= collect();

                            $unpaidPurchases = $records->filter(
                                fn($r) => $r->document_type === 'purchase'
                                    && in_array($r->status, ['draft', 'pending', 'partial'])
                            );

                            if ($unpaidPurchases->isEmpty()) {
                                Notification::make()
                                    ->warning()
                                    ->title('No Eligible Invoices')
                                    ->body('Please select at least one unpaid (draft, pending, or partial) purchase invoice.')
                                    ->send();

                                $action->halt();
                            }

                            // Validate that all selected invoices belong to one branch
                            $branchIds = $unpaidPurchases
                                ->pluck('store_id')
                                ->unique()
                                ->values();

                            if ($branchIds->count() !== 1 || !$branchIds->first()) {

                                Notification::make()
                                    ->danger()
                                    ->title('Multiple Branches Selected')
                                    ->body('Please select purchase invoices from the same branch only.')
                                    ->persistent()
                                    ->send();

                                $action->halt();
                            }

                            // 👇 Add this: Validate that all selected invoices belong to one vendor
                            $vendorIds = $unpaidPurchases
                                ->pluck('billable_id')
                                ->unique()
                                ->values();

                            if ($vendorIds->count() !== 1 || !$vendorIds->first()) {
                                Notification::make()
                                    ->danger()
                                    ->title('Multiple Vendors Selected')
                                    ->body('Please select purchase invoices from the same vendor only.')
                                    ->persistent()
                                    ->send();

                                $action->halt();
                            }

                            // Validate Stock In for all selected unpaid purchase invoices
                            $stockedInIds = static::getStockedInPurchaseIds($unpaidPurchases);

                            $missingStockIn = $unpaidPurchases->filter(
                                fn($r) => !in_array($r->id, $stockedInIds)
                            );

                            if ($missingStockIn->isNotEmpty()) {
                                $missingNumbers = $missingStockIn->pluck('number')->filter()->implode(', ');

                                Notification::make()
                                    ->danger()
                                    ->title('Stock In Required Before Payment')
                                    ->body("Complete Stock In first for: {$missingNumbers}")
                                    ->persistent()
                                    ->send();

                                $action->halt();
                            }

                            $eligible = $unpaidPurchases;

                            $error = DB::transaction(function () use ($eligible, $data) {
                                $account = Account::query()
                                    ->where('account_type', 'current_bank')
                                    ->where('is_active', true)
                                    ->lockForUpdate()
                                    ->find($data['account_id']);

                                if (!$account) {
                                    return 'Please select a valid active current bank account.';
                                }


                                $selectedBranchId = (int) $eligible->first()->store_id;

                                if ((int) $account->store_id !== $selectedBranchId) {
                                    return 'Selected bank account does not belong to the purchase invoice branch.';
                                }

                                $invoicePayments = [];
                                $grandTotal = 0.0;

                                foreach ($eligible as $invoice) {
                                    $paid = (float) $invoice->payments()->where('status', 'completed')->sum('amount');
                                    $due = round((float) $invoice->total_amount - $paid, 2);

                                    if ($due <= 0) {
                                        continue;
                                    }

                                    $invoicePayments[] = [
                                        'invoice' => $invoice,
                                        'due' => $due,
                                    ];
                                    $grandTotal += $due;
                                }

                                $grandTotal = round($grandTotal, 2);

                                if ($grandTotal <= 0) {
                                    return 'All selected invoices are already paid.';
                                }

                                $availableBalance = (float) $account->current_balance;
                                if ($grandTotal > $availableBalance) {
                                    return 'Insufficient balance in ' . $account->account_name .
                                        '. Available: ₹' . number_format($availableBalance, 2) .
                                        ', Required: ₹' . number_format($grandTotal, 2);
                                }

                                $purchaseNumbers = [];

                                foreach ($invoicePayments as $item) {
                                    /** @var Invoice $invoice */
                                    $invoice = $item['invoice'];
                                    $due = $item['due'];

                                    $pon = filled($invoice->purchase_order_to_purchase_invoice_no)
                                        ? $invoice->purchase_order_to_purchase_invoice_no
                                        : '-';
                                    $pch = filled($invoice->number) ? $invoice->number : '-';
                                    $vendorNo = filled($invoice->place_of_supply) ? $invoice->place_of_supply : '-';

                                    $purchaseNumbers[] = "[{$pon}, {$pch}, {$vendorNo}]";

                                    $payment = new Payment([
                                        'invoice_id' => $invoice->id,
                                        'payable_id' => $invoice->id,
                                        'payable_type' => Invoice::class,
                                        'account_id' => $account->id,
                                        'type' => 'outgoing',
                                        'amount' => $due,
                                        'payment_date' => $data['payment_date'],
                                        'method' => $data['method'],
                                        'reference_no' => $data['reference_no'] ?? null,
                                        'notes' => $data['notes'] ?? null,
                                        'status' => 'completed',
                                        'received_by' => auth()->id(),
                                        'created_by' => auth()->id(),
                                    ]);

                                    // Skip individual ledger rows; one consolidated entry is created below
                                    $payment->skipLedger = true;
                                    $payment->save();
                                }

                                // Build consolidated narration with all Purchase Numbers
                                $numbersList = implode(' ', array_filter($purchaseNumbers));
                                $extraNote = filled($data['notes'] ?? null) ? " — {$data['notes']}" : '';
                                $narration = "Bulk Purchase Payment for {$numbersList}{$extraNote}";

                                // Create ONE consolidated Ledger entry for the entire bulk payment
                                \App\Models\Ledger::create([
                                    'account_id' => $account->id,
                                    'store_id' => $account->store_id,
                                    'date' => $data['payment_date'],
                                    'transaction_type' => 'credit', // Money OUT
                                    'payment_mode' => $data['method'],
                                    'amount' => $grandTotal,
                                    'reference' => $data['reference_no'] ?? null,
                                    'narration' => $narration,
                                    'is_reconciled' => false,
                                ]);

                                return null;
                            });

                            if ($error) {
                                Notification::make()
                                    ->danger()
                                    ->title('Bulk Payment Failed')
                                    ->body($error)
                                    ->persistent()
                                    ->send();

                                $action->halt();
                            }

                            Notification::make()
                                ->success()
                                ->title('Bulk Payment Completed')
                                ->body('All selected purchase invoices have been paid and recorded in a single ledger entry.')
                                ->send();
                        }),

                    Tables\Actions\DeleteBulkAction::make(),
                    ExportBulkAction::make()
                ]),
            ]);
    }

    public static function getStockedInPurchaseIds(Collection $purchases): array
    {
        if ($purchases->isEmpty()) {
            return [];
        }

        // 1. Purchases stocked in directly via PCH ID
        $directIds = StoreInventoryIn::query()
            ->whereIn('purchase_order_id', $purchases->pluck('id'))
            ->pluck('purchase_order_id')
            ->all();

        // 2. Purchases created from a PON that was already stocked in
        $poNumbers = $purchases
            ->pluck('purchase_order_to_purchase_invoice_no')
            ->filter()
            ->unique()
            ->values();

        $poStockedPurchaseIds = [];

        if ($poNumbers->isNotEmpty()) {
            $poMap = Invoice::query()
                ->where('document_type', 'purchase_order')
                ->whereIn('number', $poNumbers)
                ->pluck('id', 'number');

            $stockedPoIds = StoreInventoryIn::query()
                ->whereIn('purchase_order_id', $poMap->values())
                ->pluck('purchase_order_id')
                ->all();

            $poStockedPurchaseIds = $purchases
                ->filter(function ($purchase) use ($poMap, $stockedPoIds) {
                    $poNumber = $purchase->purchase_order_to_purchase_invoice_no;
                    $poId = $poNumber ? ($poMap[$poNumber] ?? null) : null;

                    return $poId && in_array($poId, $stockedPoIds);
                })
                ->pluck('id')
                ->all();
        }

        return array_values(array_unique(array_merge($directIds, $poStockedPurchaseIds)));
    }
    public static function getRelations(): array
    {
        return [
            \App\Filament\Resources\InvoiceResource\RelationManagers\PaymentsRelationManager::class,
        ];
    }
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchases::route('/'),
            'create' => Pages\CreatePurchase::route('/create'),
            'edit' => Pages\EditPurchase::route('/{record}/edit'),
        ];
    }
}
