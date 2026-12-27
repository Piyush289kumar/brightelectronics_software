<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StoreInventoryInResource\Pages;
use App\Filament\Resources\StoreInventoryInResource\RelationManagers;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreInventoryIn;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\DatePicker;
use Illuminate\Support\Facades\Auth;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;
use App\Models\Invoice;

class StoreInventoryInResource extends BaseResource
{
    protected static ?string $model = StoreInventoryIn::class;
    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';
    protected static ?string $navigationGroup = 'Branches';
    protected static ?string $navigationLabel = 'Stock In';
    protected static ?string $pluralLabel = 'Stock In';
    protected static ?string $label = 'Stock In';
    protected static ?int $navigationSort = 12;
    protected static function permission(string $action): string
    {
        return "{$action}_store::inventory::in";
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([

                // ----------------------------
                // Important Info (Top Section)
                // ----------------------------
                // Section::make('Important Information')
                //     ->disabled(fn() => !Auth::user()?->hasAnyRole([
                //         'Administrator',
                //         'Developer',
                //         'admin',
                //     ]))
                //     ->schema([
                //         Grid::make(3)->schema([
                //             Forms\Components\Select::make('store_id')
                //                 ->relationship(
                //                     name: 'store',
                //                     titleAttribute: 'code',
                //                     modifyQueryUsing: function (Builder $query) {
                //                         $user = Auth::user();
                //                         if (!$user) {
                //                             return $query->whereRaw('1 = 0');
                //                         }
                //                         if ($user->hasAnyRole(['Administrator', 'Developer', 'admin'])) {
                //                             return $query;
                //                         }
                //                         $storeIds = $user->multi_store_id ?? [];

                //                         return $query->whereIn('id', is_array($storeIds) ? $storeIds : []);
                //                     }
                //                 )
                //                 ->preload()
                //                 ->required()
                //                 ->label('Branch')
                //                 ->default(fn() => collect(Auth::user()?->multi_store_id ?? [])->first())
                //                 ->live()
                //                 ->afterStateUpdated(fn(callable $set) => $set('assigned_engineers', []))
                //                 ->dehydrated(true)
                //                 ->options(
                //                     fn() => Store::query()
                //                         ->get()
                //                         ->mapWithKeys(fn($store) => [
                //                             $store->id => "{$store->name} ({$store->code})",
                //                         ])
                //                         ->toArray()
                //                 ),

                //             Select::make('received_by')
                //                 ->label('Received By')
                //                 ->relationship('receiver', 'name')
                //                 ->searchable()
                //                 ->preload()
                //                 ->default(fn() => Auth::id())
                //                 ->reactive()
                //                 ->afterStateUpdated(function ($state, callable $set) {
                //                     if ($state === 'other') {
                //                         $set('received_by', null); // important: set null instead of 'other'
                //                         $set('received_by_text', '');
                //                     }
                //                 })
                //                 ->options(fn() => User::pluck('name', 'id')->toArray() + ['other' => 'Other'])
                //                 ->required(fn($get) => $get('received_by_text') === null),

                //             TextInput::make('received_by_text')
                //                 ->label('Received By (Type)')
                //                 ->visible(fn($get) => $get('received_by') === null)
                //                 ->required(fn($get) => $get('received_by') === null),

                //             Select::make('transaction_type')
                //                 ->label('Transaction Type')
                //                 ->options([
                //                     'stock_in' => 'Stock In',
                //                     'transfer' => 'Transfer from Another Store',
                //                     'return' => 'Return',
                //                     'adjustment' => 'Stock Adjustment',
                //                     'damaged' => 'Damaged',
                //                 ])
                //                 ->default('stock_in')
                //                 ->required(),

                //             Select::make('vendor_id')
                //                 ->label('Vendor')
                //                 ->relationship('vendor', 'name')
                //                 ->searchable()
                //                 ->preload()
                //                 ->disabled(fn($get) => filled($get('purchase_order_id')))
                //                 ->dehydrated(true),

                //             TextInput::make('invoice_no')->label('Invoice No')
                //                 ->disabled(fn($get) => filled($get('purchase_order_id')))
                //                 ->dehydrated(true),

                //             DatePicker::make('invoice_date')->label('Invoice Date')->default(now())
                //                 ->disabled(fn($get) => filled($get('purchase_order_id')))
                //                 ->dehydrated(true),
                //         ])
                //     ]),


                Section::make('Important Information')
                    ->schema([
                        Grid::make(3)->schema([
                            Forms\Components\Select::make('store_id')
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
                                    fn($record) => "{$record->name} ({$record->code})"
                                )
                                ->searchable(['name', 'code'])
                                ->preload()
                                ->required()
                                ->default(fn() => collect(Auth::user()?->multi_store_id ?? [])->map(fn($id) => (int) $id)->first())
                                ->disabled(fn() => !Auth::user()?->hasAnyRole(['Administrator', 'Developer', 'admin']))
                                ->dehydrated(true)
                                ->live(),

                            Select::make('received_by')
                                ->label('Received By')
                                ->relationship('receiver', 'name')
                                ->searchable()
                                ->preload()
                                ->default(fn() => Auth::id())
                                ->disabled(fn() => !Auth::user()?->hasAnyRole(['Administrator', 'Developer', 'admin']))
                                ->dehydrated(true)
                                ->reactive()
                                ->afterStateUpdated(function ($state, callable $set) {
                                    if ($state === 'other') {
                                        $set('received_by', null);
                                        $set('received_by_text', '');
                                    }
                                })
                                ->options(fn() => User::pluck('name', 'id')->toArray() + ['other' => 'Other'])
                                ->required(fn($get) => $get('received_by_text') === null),

                            TextInput::make('received_by_text')
                                ->label('Received By (Type)')
                                ->visible(fn($get) => $get('received_by') === null)
                                ->required(fn($get) => $get('received_by') === null)
                                ->dehydrated(true),

                            Select::make('transaction_type')
                                ->label('Transaction Type')
                                ->options([
                                    'stock_in' => 'Stock In',
                                    'transfer' => 'Transfer from Another Store',
                                    'return' => 'Return',
                                    'adjustment' => 'Stock Adjustment',
                                    'damaged' => 'Damaged',
                                ])
                                ->default('stock_in')
                                ->disabled(fn() => !Auth::user()?->hasAnyRole(['Administrator', 'Developer', 'admin']))
                                ->dehydrated(true)
                                ->required(),

                            Select::make('vendor_id')
                                ->label('Vendor')
                                ->relationship('vendor', 'name')
                                ->searchable()
                                ->preload()
                                ->disabled(fn($get) => filled($get('purchase_order_id')) || !Auth::user()?->hasAnyRole(['Administrator', 'Developer', 'admin']))
                                ->dehydrated(true),

                            TextInput::make('invoice_no')
                                ->label('Invoice No')
                                ->disabled(fn($get) => filled($get('purchase_order_id')) || !Auth::user()?->hasAnyRole(['Administrator', 'Developer', 'admin']))
                                ->dehydrated(true),

                            DatePicker::make('invoice_date')
                                ->label('Invoice Date')
                                ->default(now())
                                ->disabled(fn($get) => filled($get('purchase_order_id')) || !Auth::user()?->hasAnyRole(['Administrator', 'Developer', 'admin']))
                                ->dehydrated(true),
                        ])
                    ]),

                // ----------------------------
                // Delivery & Vehicle Info
                // ----------------------------
                Section::make('Delivery & Transport Info')
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('vehicle_no')->label('Vehicle No'),
                            TextInput::make('driver_name')->label('Driver Name'),
                            TextInput::make('driver_contact')->label('Driver Contact'),
                            TextInput::make('delivery_person')->label('Delivery Person'),
                            TextInput::make('delivery_info')->label('Delivery Info')->columnSpanFull(),
                        ])
                    ]),


                Forms\Components\Hidden::make('grand_total')
                    ->default(0)
                    ->dehydrated(true),

                Forms\Components\Hidden::make('discount_amount')
                    ->default(0)
                    ->dehydrated(true),

                Forms\Components\Hidden::make('tax_amount')
                    ->default(0)
                    ->dehydrated(true),

                // ----------------------------
                // Payment Info
                // ----------------------------
                // Section::make('Payment & Amounts')
                //     ->schema([
                //         Grid::make(3)->schema([
                //             TextInput::make('grand_total')->label('Grand Total')->numeric()->default(0),
                //             TextInput::make('payment_method')->label('Payment Method'),
                //             DatePicker::make('payment_date')->label('Payment Date'),
                //             Select::make('payment_status')
                //                 ->label('Payment Status')
                //                 ->options([
                //                     'pending' => 'Pending',
                //                     'paid' => 'Paid',
                //                     'partial' => 'Partial',
                //                 ])
                //                 ->default('pending'),
                //             TextInput::make('discount_amount')->label('Discount')->numeric()->default(0),
                //             TextInput::make('tax_amount')->label('Tax')->numeric()->default(0),
                //         ])
                //     ]),

                // ----------------------------
                // Documents / Attachments
                // ----------------------------
                Section::make('Attachments')
                    ->schema([
                        FileUpload::make('documents')
                            ->label('Upload Documents (PDF / Images)')
                            ->multiple()
                            ->image()
                            ->imageEditor()
                            ->openable()
                            ->downloadable()
                            ->previewable(true)
                            ->directory('store-inventory-in')
                            ->acceptedFileTypes(['application/pdf', 'image/*'])
                            ->enableOpen()
                            ->enableDownload()
                            ->maxFiles(10)
                            ->helperText('Upload invoices, delivery challans, or other documents.'),
                    ]),

                // ----------------------------
                // Notes
                // ----------------------------
                Section::make('Notes')
                    ->schema([
                        Forms\Components\Textarea::make('notes')->label('Additional Notes'),
                    ]),

                // ----------------------------
                // Inventory Items
                // ----------------------------                
                Forms\Components\Tabs::make('Load Source')
                    ->tabs([

                        Forms\Components\Tabs\Tab::make('Purchase Order')
                            ->schema([
                                Select::make('purchase_order_source_id')
                                    ->label('Load from Purchase Order (PON)')
                                    // ->options(function () {
                                    //     $usedIds = StoreInventoryIn::query()
                                    //         ->whereNotNull('purchase_order_id')
                                    //         ->pluck('purchase_order_id')
                                    //         ->toArray();

                                    //     $usedPoNumbersFromPch = Invoice::query()
                                    //         ->where('document_type', 'purchase')
                                    //         ->whereIn('id', $usedIds)
                                    //         ->whereNotNull('purchase_order_to_purchase_invoice_no')
                                    //         ->pluck('purchase_order_to_purchase_invoice_no')
                                    //         ->toArray();

                                    //     // Only PON numbers that already have a Purchase Invoice (PCH) with total_amount > 0
                                    //     $eligiblePoNumbers = Invoice::query()
                                    //         ->where('document_type', 'purchase')
                                    //         ->where('total_amount', '>', 0)
                                    //         ->whereNotNull('purchase_order_to_purchase_invoice_no')
                                    //         ->pluck('purchase_order_to_purchase_invoice_no')
                                    //         ->unique()
                                    //         ->toArray();

                                    //     return Invoice::query()
                                    //         ->where('document_type', 'purchase_order')
                                    //         ->where('total_amount', '>', 0)
                                    //         ->whereIn('number', $eligiblePoNumbers)
                                    //         ->whereNotIn('id', $usedIds)
                                    //         ->whereNotIn('number', $usedPoNumbersFromPch)
                                    //         ->latest('id')
                                    //         ->pluck('number', 'id')
                                    //         ->toArray();
                                    // })
                                    ->searchable()

                                    ->options(function () {
                                        $usedIds = StoreInventoryIn::query()
                                            ->whereNotNull('purchase_order_id')
                                            ->pluck('purchase_order_id')
                                            ->toArray();

                                        $usedPoNumbersFromPch = Invoice::query()
                                            ->where('document_type', 'purchase')
                                            ->whereIn('id', $usedIds)
                                            ->whereNotNull('purchase_order_to_purchase_invoice_no')
                                            ->pluck('purchase_order_to_purchase_invoice_no')
                                            ->toArray();

                                        // Only PON numbers that already have a Purchase Invoice (PCH) with total_amount > 0
                                        $eligiblePoNumbers = Invoice::query()
                                            ->where('document_type', 'purchase')
                                            ->where('total_amount', '>', 0)
                                            ->whereNotNull('purchase_order_to_purchase_invoice_no')
                                            ->pluck('purchase_order_to_purchase_invoice_no')
                                            ->unique()
                                            ->toArray();

                                        $query = Invoice::query()
                                            ->where('document_type', 'purchase_order')
                                            ->where('total_amount', '>', 0)
                                            ->whereIn('number', $eligiblePoNumbers)
                                            ->whereNotIn('id', $usedIds)
                                            ->whereNotIn('number', $usedPoNumbersFromPch);

                                        $user = Auth::user();
                                        if ($user && !$user->hasAnyRole(['Administrator', 'Developer', 'admin'])) {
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
                                            ->pluck('number', 'id')
                                            ->toArray();
                                    })
                                    ->preload()
                                    ->live()
                                    ->afterStateUpdated(function ($state, callable $set) {
                                        if (!$state) {
                                            $set('items', []);
                                            $set('notes', null);
                                            $set('invoice_no', null);
                                            $set('vendor_id', null);
                                            $set('invoice_date', null);
                                            $set('grand_total', 0);
                                            $set('discount_amount', 0);
                                            $set('tax_amount', 0);
                                            return;
                                        }

                                        $purchase = Invoice::with(['items', 'billable'])
                                            ->where('document_type', 'purchase_order')
                                            ->where('total_amount', '>', 0)
                                            ->find($state);

                                        if (!$purchase) {
                                            $set('items', []);
                                            return;
                                        }

                                        if ($purchase->store_id) {
                                            $set('store_id', (int) $purchase->store_id);
                                        }

                                        // Fetch linked Purchase Invoice (PCH) to get vendor-given invoice number if not on PO
                                        $linkedPurchaseInvoice = Invoice::query()
                                            ->where('document_type', 'purchase')
                                            ->where('purchase_order_to_purchase_invoice_no', $purchase->number)
                                            ->where('total_amount', '>', 0)
                                            ->latest('id')
                                            ->first();

                                        $vendorInvoiceNo = $linkedPurchaseInvoice?->place_of_supply
                                            ?: $purchase->place_of_supply
                                            ?: $purchase->number;

                                        $set('invoice_no', $vendorInvoiceNo);
                                        $set('vendor_id', $linkedPurchaseInvoice?->billable_id ?? $purchase->billable_id);
                                        $set('invoice_date', $linkedPurchaseInvoice?->document_date ?? $purchase->document_date);
                                        $set('grand_total', (float) ($purchase->total_amount ?? 0));
                                        $set('discount_amount', (float) ($purchase->discount_amount ?? 0));
                                        $set('tax_amount', (float) ($purchase->gst_amount ?? 0));

                                        $set(
                                            'notes',
                                            'Stock received from Purchase Order: ' . $purchase->number
                                        );

                                        $set(
                                            'items',
                                            $purchase->items->map(fn($item) => [
                                                'product_id' => $item->product_id,
                                                'quantity' => $item->quantity,
                                                'note' => 'Imported from Purchase Order ' . $purchase->number,
                                            ])->values()->toArray()
                                        );
                                    }),
                            ]),

                        Forms\Components\Tabs\Tab::make('Purchase Invoice')
                            ->schema([

                                Select::make('purchase_invoice_source_id')
                                    ->label('Load from Purchase Invoice')
                                    // ->options(function (callable $get) {
                                    //     $usedIds = StoreInventoryIn::query()
                                    //         ->whereNotNull('purchase_order_id')
                                    //         ->pluck('purchase_order_id')
                                    //         ->toArray();

                                    //     $usedPoNumbers = Invoice::query()
                                    //         ->where('document_type', 'purchase_order')
                                    //         ->whereIn('id', $usedIds)
                                    //         ->pluck('number')
                                    //         ->toArray();

                                    //     return Invoice::query()
                                    //         ->where('document_type', 'purchase')
                                    //         ->where('total_amount', '>', 0)
                                    //         ->whereNotIn('id', $usedIds)
                                    //         ->where(function (Builder $q) use ($usedPoNumbers) {
                                    //             $q->whereNull('purchase_order_to_purchase_invoice_no')
                                    //                 ->orWhereNotIn('purchase_order_to_purchase_invoice_no', $usedPoNumbers);
                                    //         })
                                    //         ->latest('id')
                                    //         ->pluck('number', 'id')
                                    //         ->toArray();
                                    // })
                                    ->searchable()

                                    ->options(function (callable $get) {
                                        $usedIds = StoreInventoryIn::query()
                                            ->whereNotNull('purchase_order_id')
                                            ->pluck('purchase_order_id')
                                            ->toArray();

                                        $usedPoNumbers = Invoice::query()
                                            ->where('document_type', 'purchase_order')
                                            ->whereIn('id', $usedIds)
                                            ->pluck('number')
                                            ->toArray();

                                        $query = Invoice::query()
                                            ->where('document_type', 'purchase')
                                            ->where('total_amount', '>', 0)
                                            ->whereNotIn('id', $usedIds)
                                            ->where(function (Builder $q) use ($usedPoNumbers) {
                                                $q->whereNull('purchase_order_to_purchase_invoice_no')
                                                    ->orWhereNotIn('purchase_order_to_purchase_invoice_no', $usedPoNumbers);
                                            });

                                        $user = Auth::user();
                                        if ($user && !$user->hasAnyRole(['Administrator', 'Developer', 'admin'])) {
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
                                            ->pluck('number', 'id')
                                            ->toArray();
                                    })
                                    ->preload()
                                    ->live()
                                    ->afterStateUpdated(function ($state, callable $set) {
                                        if (!$state) {
                                            $set('items', []);
                                            $set('notes', null);
                                            $set('invoice_no', null);
                                            $set('vendor_id', null);
                                            $set('invoice_date', null);
                                            $set('grand_total', 0);
                                            $set('discount_amount', 0);
                                            $set('tax_amount', 0);
                                            return;
                                        }

                                        $purchase = Invoice::query()
                                            ->with(['items', 'billable'])
                                            ->where('document_type', 'purchase')
                                            ->where('total_amount', '>', 0)
                                            ->whereKey($state)
                                            ->first();

                                        if (!$purchase) {
                                            $set('items', []);
                                            return;
                                        }

                                        if ($purchase->store_id) {
                                            $set('store_id', (int) $purchase->store_id);
                                        }

                                        $vendorInvoiceNo = $purchase->place_of_supply ?: $purchase->number;

                                        $set('invoice_no', $vendorInvoiceNo);
                                        $set('vendor_id', $purchase->billable_id);
                                        $set('invoice_date', $purchase->document_date);
                                        $set('grand_total', (float) ($purchase->total_amount ?? 0));
                                        $set('discount_amount', (float) ($purchase->discount_amount ?? 0));
                                        $set('tax_amount', (float) ($purchase->gst_amount ?? 0));

                                        $set(
                                            'notes',
                                            'Stock received from Purchase Invoice: ' . $purchase->number
                                        );

                                        $set(
                                            'items',
                                            $purchase->items
                                                ->map(function ($item) use ($purchase) {
                                                    return [
                                                        'product_id' => $item->product_id,
                                                        'quantity' => $item->quantity,
                                                        'note' => 'Imported from Purchase Invoice ' . $purchase->number,
                                                    ];
                                                })
                                                ->values()
                                                ->toArray()
                                        );
                                    }),

                            ]),

                        Forms\Components\Tabs\Tab::make('Transfer Order')
                            ->schema([

                                Select::make('transfer_order_id')
                                    ->label('Load from Transfer Order')
                                    ->options(function (callable $get) {

                                        $storeId = $get('store_id');

                                        return Invoice::query()
                                            ->where('document_type', 'transfer_order')
                                            ->where('status', 'pending')
                                            //->where('billable_id', $storeId)
                                            ->where('destination_store_id', $storeId)
                                            ->latest('id')
                                            ->pluck('number', 'id');
                                    })
                                    ->searchable()
                                    ->live()
                                    ->afterStateUpdated(function ($state, callable $set) {

                                        if (!$state) {
                                            return;
                                        }

                                        $transfer = Invoice::with('items')
                                            ->find($state);

                                        if (!$transfer) {
                                            return;
                                        }

                                        $set(
                                            'notes',
                                            'Stock received from Transfer Order: ' . $transfer->number
                                        );

                                        $set(
                                            'items',
                                            $transfer->items->map(fn($item) => [
                                                'product_id' => $item->product_id,
                                                'quantity' => $item->quantity,
                                                'note' => 'Imported from Transfer Order ' . $transfer->number,
                                            ])->toArray()
                                        );
                                    }),
                            ]),
                    ])
                    ->columnSpanFull(),



                Section::make('Stock Items')
                    ->schema([
                        Repeater::make('items')
                            ->relationship()
                            ->addable(false)
                            ->label('Items')
                            ->required()
                            ->reactive()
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
                                    ->required(),

                                TextInput::make('quantity')
                                    ->numeric()
                                    ->minValue(1)
                                    ->required(),

                                Textarea::make('note')
                                    ->rows(1),
                            ])
                            ->columns(3)
                            ->minItems(1)
                            ->columnSpanFull(),
                    ]),

            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->label('ID')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('store.name')
                    ->label('Branch')->formatStateUsing(fn($state, $record) => $record->store ? "{$record->store->name} ({$record->store->code})" : '-')->searchable(['store.name', 'store.code'])->sortable()->toggleable(),

                Tables\Columns\TextColumn::make('receiver_display')
                    ->label('Received By')
                    ->sortable()
                    ->searchable()
                    ->getStateUsing(function ($record) {
                        // If a receiver exists, show their name; otherwise show typed text
                        return $record->receiver?->name ?? $record->received_by_text;
                    }),

                Tables\Columns\TextColumn::make('vendor.name')
                    ->label('Vendor')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('invoice_no')
                    ->label('Invoice No')
                    ->sortable()
                    ->searchable()
                    ->copyable(),

                Tables\Columns\TextColumn::make('grand_total')
                    ->label('Grand Total')
                    ->money('inr')
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\BadgeColumn::make('payment_status')
                    ->label('Payment Status')
                    ->sortable()
                    ->getStateUsing(fn($record) => match ($record->payment_status) {
                        'pending' => 'Pending',
                        'paid' => 'Paid',
                        'partial' => 'Partial',
                        default => $record->payment_status,
                    })
                    ->colors([
                        'danger' => fn($state) => $state === 'Pending',
                        'success' => fn($state) => $state === 'Paid',
                        'warning' => fn($state) => $state === 'Partial',
                    ])
                    ->toggleable(),

                Tables\Columns\TextColumn::make('transaction_type')
                    ->label('Transaction Type')
                    ->sortable()
                    ->searchable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Updated')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('store_id')
                    ->label('Branch')
                    ->relationship('store', 'name')
                    ->visible(fn() => Auth::user()?->hasAnyRole([
                        'Administrator',
                        'Developer',
                        'admin',
                    ])),

                Tables\Filters\SelectFilter::make('payment_status')
                    ->label('Payment Status')
                    ->options([
                        'pending' => 'Pending',
                        'paid' => 'Paid',
                        'partial' => 'Partial',
                    ]),

                Tables\Filters\Filter::make('date_range')
                    ->form([
                        DatePicker::make('from')->label('From Date'),
                        DatePicker::make('to')->label('To Date'),
                    ])
                    ->query(function (Builder $query, array $data) {
                        return $query
                            ->when($data['from'], fn($q, $from) => $q->whereDate('created_at', '>=', $from))
                            ->when($data['to'], fn($q, $to) => $q->whereDate('created_at', '<=', $to));
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make(),
                ExportBulkAction::make()
            ])
            ->defaultSort('created_at', 'desc');
    }


    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStoreInventoryIns::route('/'),
            'create' => Pages\CreateStoreInventoryIn::route('/create'),
            'edit' => Pages\EditStoreInventoryIn::route('/{record}/edit'),
        ];
    }

    /**
     * Restrict floors listing to manager's store.
     */
    // public static function getEloquentQuery(): Builder
    // {
    //     $query = parent::getEloquentQuery();

    //     $user = Auth::user();

    //     // Admins can see everything
    //     if (
    //         $user &&
    //         $user->hasAnyRole([
    //             'Administrator',
    //             'Developer',
    //             'admin',
    //         ])
    //     ) {
    //         return $query;
    //     }

    //     // Everyone else sees only their own branch
    //     if ($user && $user->store_id) {
    //         $query->where('store_id', $user->store_id);
    //     }

    //     return $query;
    // }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Auth::user();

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
}
