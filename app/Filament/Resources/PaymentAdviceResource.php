<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PaymentAdviceItemResource\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\PaymentAdviceResource\Pages;
use App\Filament\Resources\PaymentAdviceResource\RelationManagers;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAdvice;
use App\Models\Store;
use App\Models\Vendor;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;
use pxlrbt\FilamentExcel\Exports\ExcelExport;
use pxlrbt\FilamentExcel\Columns\Column;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Carbon;
use TomatoPHP\FilamentDocs\Filament\Resources\DocumentResource\Pages\PrintDocument;
use TomatoPHP\FilamentDocs\Models\Document;
use TomatoPHP\FilamentDocs\Models\DocumentTemplate;

class PaymentAdviceResource extends BaseResource
{
    protected static ?string $model = PaymentAdvice::class;
    protected static ?string $navigationGroup = 'Advices';
    protected static ?string $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $navigationLabel = 'Payment Advice';
    protected static ?string $pluralModelLabel = 'Payment Advices';
    protected static ?string $label = 'Payment Advices';
    protected static ?string $pluralLabel = 'Payment Advices';

    protected static function permission(string $action): string
    {
        return "{$action}_payment::advice";
    }

    public static function form(Form $form): Form
    {
        return $form->schema([

            Forms\Components\Section::make('Payment Advice')
                ->schema([

                    Forms\Components\Select::make('store_id')
                        ->relationship(
                            name: 'store',
                            titleAttribute: 'code',
                            modifyQueryUsing: function (Builder $query) {
                                $user = Auth::user();
                                if (!$user) {
                                    return $query->whereRaw('1 = 0');
                                }
                                if ($user->hasAnyRole(['Administrator', 'Developer', 'admin'])) {
                                    return $query;
                                }
                                $storeIds = $user->multi_store_id ?? [];

                                return $query->whereIn('id', is_array($storeIds) ? $storeIds : []);
                            }
                        )
                        ->preload()
                        ->required()
                        ->label('Branch')
                        ->default(fn() => collect(Auth::user()?->multi_store_id ?? [])->first())
                        ->live()
                        ->afterStateUpdated(fn(callable $set) => $set('assigned_engineers', []))
                        ->dehydrated(true)
                        ->options(
                            fn() => Store::query()
                                ->get()
                                ->mapWithKeys(fn($store) => [
                                    $store->id => "{$store->name} ({$store->code})",
                                ])
                                ->toArray()
                        ),

                    Forms\Components\DatePicker::make('date')
                        ->label('Payment Date')
                        ->required()
                        ->default(now()),

                    Forms\Components\Select::make('vendor_id')
                        ->label('Vendor')
                        ->options(Vendor::pluck('name', 'id'))
                        ->searchable()
                        ->required(),
                    Forms\Components\DatePicker::make('payment_advice_start_date')
                        ->label('Start Date')
                        ->default(now()->subDays(7))   // ⬅️ 7 days previous
                        ->required(),

                    Forms\Components\DatePicker::make('payment_advice_end_date')
                        ->label('End Date')
                        ->default(now())               // ⬅️ today
                        ->required(),
                    Forms\Components\Actions::make([
                        Forms\Components\Actions\Action::make('load_po')
                            ->label('Load Purchase Orders')
                            ->color('success')
                            ->extraAttributes(['class' => 'w-full mt-6'])
                            ->action(function ($get, $set) {

                                $vendorId = $get('vendor_id');
                                $start = $get('payment_advice_start_date');
                                $end = $get('payment_advice_end_date');

                                if (!$vendorId || !$start || !$end) {
                                    return;
                                }

                                // 🔒 Already used PO IDs
                                $usedPoIds = \App\Models\PaymentAdviceItem::pluck('purchase_order_id')->toArray();

                                // ✅ Fetch ONLY unused Purchase Orders
                                $pos = Invoice::query()
                                    ->where('document_type', 'purchase')
                                    ->where('billable_id', $vendorId)
                                    ->whereBetween('document_date', [$start, $end])
                                    ->whereNotIn('id', $usedPoIds) // ⭐ KEY LINE
                                    ->get();

                                $rows = [];

                                foreach ($pos as $po) {
                                    // ✅ Correct polymorphic fetch
                                    $payment = Payment::where('payable_id', $po->id)
                                        ->where('payable_type', Invoice::class) // VERY IMPORTANT
                                        ->where('type', 'outgoing')
                                        ->where('status', 'completed')
                                        ->latest()
                                        ->first();


                                    $rows[] = [
                                        'purchase_order_id' => $po->id,
                                        'po_date' => $po->document_date,
                                        'po_number' => $po->number,
                                        'amount' => $po->total_amount,
                                        // 🔥 AUTO FILL
                                        'payment_doc_no' => $payment?->reference_no ?? '',

                                        // ✅ ADD THIS
                                        'place_of_supply' => $po->place_of_supply
                                            ?? $po->vendor?->state
                                            ?? '',
                                    ];
                                }

                                $set('items_data', $rows);
                            }),
                    ]),

                ])
                ->columns(5),

            Forms\Components\Section::make('Payment Advice Items')
                ->visible(fn(string $operation) => $operation === 'create')
                ->schema([
                    Forms\Components\Repeater::make('items_data')
                        ->visible(fn(string $operation) => $operation === 'create')
                        ->schema([
                            Forms\Components\DatePicker::make('po_date')->label('PCH Date')->disabled(),
                            Forms\Components\TextInput::make('po_number')->label('PCH')->disabled(),
                            Forms\Components\TextInput::make('place_of_supply')->label('Vendor Invoice No.'),
                            Forms\Components\TextInput::make('amount')->label('Invoice Amount'),
                            Forms\Components\TextInput::make('payment_doc_no')->default(0)->label('Payment doc no.'),
                        ])
                        ->columns(5),
                ])
        ]);
    }



    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('store.name')->label('Branch')->formatStateUsing(
                    fn($state, $record) => $record->store ? "{$record->store->name} ({$record->store->code})" : '-'
                )->sortable()->toggleable(),
                Tables\Columns\TextColumn::make("payment_advice_number")->label('Payment Advice Number')->searchable()->sortable()->toggleable(),
                Tables\Columns\TextColumn::make("vendor.name")->label('Vendor')->formatStateUsing(fn($state, $record) => $record->vendor ? "{$record->vendor->name} [{$record->vendor->code}]" : '-')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make("date")->label('Payment Date')->date('d-m-Y')->searchable()->sortable(),
                Tables\Columns\TextColumn::make("payment_advice_start_date")->label('Start Date')->date('d-m-Y')->searchable()->sortable()->toggleable(),
                Tables\Columns\TextColumn::make("payment_advice_end_date")->label('End Date')->date('d-m-Y')->searchable()->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('items_count')->label('Total Advice Items')->counts('items')->sortable(),

                // 1. PCH Column
                Tables\Columns\TextColumn::make('items_pch_numbers')
                    ->label('PCH')
                    ->state(function (PaymentAdvice $record): string {
                        return $record->items()
                            ->with('purchaseOrder:id,number')
                            ->get()
                            ->map(fn($item) => $item->purchaseOrder?->number ?? "#{$item->purchase_order_id}")
                            ->filter()
                            ->unique()
                            ->implode(', ');
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $search = trim($search);

                        return $query->whereHas('items', function (Builder $items) use ($search) {
                            $items->where('purchase_order_id', 'like', "%{$search}%")
                                ->orWhereHas('purchaseOrder', function (Builder $po) use ($search) {
                                    $po->where('number', 'like', "%{$search}%");
                                });
                        });
                    })
                    ->placeholder('-')
                    ->wrap()
                    ->toggleable(),

                // 2. PON Column
                Tables\Columns\TextColumn::make('items_pon_numbers')
                    ->label('PON')
                    ->state(function (PaymentAdvice $record): string {
                        return $record->items()
                            ->with('purchaseOrder:id,purchase_order_to_purchase_invoice_no')
                            ->get()
                            ->pluck('purchaseOrder.purchase_order_to_purchase_invoice_no')
                            ->filter()
                            ->unique()
                            ->implode(', ');
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $search = trim($search);

                        return $query->whereHas('items.purchaseOrder', function (Builder $po) use ($search) {
                            $po->where('purchase_order_to_purchase_invoice_no', 'like', "%{$search}%");
                        });
                    })
                    ->placeholder('-')
                    ->wrap()
                    ->toggleable(),

                // 3. Vendor Invoice Column
                Tables\Columns\TextColumn::make('items_vendor_invoices')
                    ->label('Vendor Invoice')
                    ->state(function (PaymentAdvice $record): string {
                        return $record->items()
                            ->with('purchaseOrder:id,place_of_supply')
                            ->get()
                            ->map(fn($item) => $item->invoice_no ?: $item->purchaseOrder?->place_of_supply)
                            ->filter()
                            ->unique()
                            ->implode(', ');
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $search = trim($search);

                        return $query->whereHas('items', function (Builder $items) use ($search) {
                            $items->where('invoice_no', 'like', "%{$search}%")
                                ->orWhereHas('purchaseOrder', function (Builder $po) use ($search) {
                                    $po->where('place_of_supply', 'like', "%{$search}%");
                                });
                        });
                    })
                    ->placeholder('-')
                    ->wrap()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('payment_doc_no')
                    ->label('Payment Doc No.')
                    ->state(function (PaymentAdvice $record): string {
                        $itemDocs = $record->items()
                            ->whereNotNull('payment_doc_no')
                            ->where('payment_doc_no', '!=', '')
                            ->distinct()
                            ->orderBy('payment_doc_no')
                            ->pluck('payment_doc_no')
                            ->toArray();

                        if (!empty($itemDocs)) {
                            return implode(', ', $itemDocs);
                        }

                        return $record->payment_doc_no ?: '-';
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $search = trim($search);

                        return $query->where(function (Builder $q) use ($search) {
                            $q->where('payment_doc_no', 'like', "%{$search}%")
                                ->orWhereHas('items', function (Builder $items) use ($search) {
                                    $items->where('payment_doc_no', 'like', "%{$search}%");
                                });
                        });
                    })
                    ->placeholder('-')
                    ->wrap()
                    ->toggleable(),
                    
                Tables\Columns\TextColumn::make('items_sum_amount')->label('Total Payment Amount')->sum('items', 'amount')->money('INR')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                // 1. Branch Filter (scoped to user's allowed stores)
                Tables\Filters\SelectFilter::make('store_id')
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

                            $storeIds = $user->multi_store_id ?? [];

                            return $query
                                ->whereIn('id', is_array($storeIds) ? $storeIds : [])
                                ->orderBy('name');
                        }
                    )
                    ->getOptionLabelFromRecordUsing(fn($record) => "{$record->name} ({$record->code})")
                    ->searchable(['name', 'code'])
                    ->preload(),

                // 2. Vendor Filter (Name + Code)
                Tables\Filters\SelectFilter::make('vendor_id')
                    ->label('Vendor')
                    ->relationship(
                        name: 'vendor',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn(Builder $query) => $query->orderBy('name')
                    )
                    ->getOptionLabelFromRecordUsing(fn($record) => "{$record->name} ({$record->code})")
                    ->searchable(['name', 'code'])
                    ->preload(),

                // 3. Payment Date Range Filter (From – To)
                Tables\Filters\Filter::make('date_range')
                    ->label('Payment Date')
                    ->form([
                        Forms\Components\Grid::make(2)->schema([
                            Forms\Components\DatePicker::make('from')
                                ->label('From Date'),
                            Forms\Components\DatePicker::make('until')
                                ->label('To Date'),
                        ]),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn(Builder $query, $date) => $query->whereDate('date', '>=', $date)
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn(Builder $query, $date) => $query->whereDate('date', '<=', $date)
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($data['from'] ?? null) {
                            $indicators['from'] = 'From: ' . Carbon::parse($data['from'])->format('d-m-Y');
                        }

                        if ($data['until'] ?? null) {
                            $indicators['until'] = 'To: ' . Carbon::parse($data['until'])->format('d-m-Y');
                        }

                        return $indicators;
                    }),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([

                    /* =========================
                    PREVIEW PAYMENT ADVICE
                    ========================= */
                    Tables\Actions\Action::make('preview_payment_advice')
                        ->label('Preview')
                        ->icon('heroicon-s-eye')
                        ->color('info')
                        ->modalHeading('Payment Advice Preview')
                        ->modalButton('Print')
                        ->modalContent(function (PaymentAdvice $record) {

                            // 1️⃣ Fetch template (ID = 16)
                            $template = DocumentTemplate::find(16);
                            $templateBody = (string) ($template->body ?? '');

                            // 2️⃣ Build items HTML
                            $itemsHtml = $record->items->map(function ($item, $index) {
                                return "
                <tr style='border-bottom:1px solid #000;'>
                    <td style='padding:6px; text-align:center;'>" . ($index + 1) . "</td>
                    <td style='padding:6px; text-align:center;'>" . \Carbon\Carbon::parse($item->po_date)->format('d-m-Y') . "</td>
                    <td style='padding:6px; text-align:center;'>" . ($item->purchaseOrder?->number ?? '') . "</td>
                    <td style='padding:6px; text-align:center;'>" . ($item->invoice_no ?? '') . "</td>
                    <td style='padding:6px; text-align:right;'>₹ " . number_format($item->amount, 2) . "</td>
                    <td style='padding:6px; text-align:center;'>" . $item->payment_doc_no . "</td>
                </tr>";
                            })->implode('');

                            $totalAmount = (float) $record->items->sum('amount');

                            // 3️⃣ Replace placeholders
                            $map = [
                                '$ACCOUNT_NAME' => $record->vendor->name ?? '',
                                '$ACCOUNT_ADDRESS' => $record->vendor->address ?? '',
                                '$ACCOUNT_PHONE' => $record->vendor->phone ?? '',
                                '$ACCOUNT_GSTIN' => $record->vendor->gst_number ?? '',
                                '$ACCOUNT_STATE' => $record->vendor->state ?? '',
                                '$PAYMENT_DOC_NO' => $record->payment_doc_no,
                                '$DATE' => \Carbon\Carbon::parse($record->date)->format('d-m-Y'),
                                '$AMOUNT' => number_format($totalAmount, 2),
                                '$AMOUNT_IN_WORDS' => ucfirst(
                                    \NumberFormatter::create('en_IN', \NumberFormatter::SPELLOUT)->format($totalAmount)
                                ),
                                '$ITEMS' => $itemsHtml,
                            ];

                            $body = $templateBody;
                            foreach ($map as $key => $value) {
                                $body = str_replace($key, (string) $value, $body);
                            }

                            // 4️⃣ Delete old document
                            if ($record->document_id) {
                                Document::where('id', $record->document_id)->delete();
                            }

                            // 5️⃣ Create document
                            $document = Document::create([
                                'document_template_id' => 16,
                                'model_type' => PaymentAdvice::class,
                                'model_id' => $record->id,
                                'body' => $body,
                            ]);

                            // 6️⃣ Save document_id
                            // $record->document_id = $document->id;
                            $record->save();

                            // 7️⃣ Return preview
                            return view('filament-docs::print', ['record' => $document]);
                        }),

                    /* =========================
                       PRINT PAYMENT ADVICE
                       ========================= */
                    //         Tables\Actions\Action::make('print_payment_advice')
                    //             ->label('Print')
                    //             ->icon('heroicon-s-printer')
                    //             ->color('warning')
                    //             ->action(function (PaymentAdvice $record, $livewire) {

                    //                 // 🔁 SAME LOGIC AS PREVIEW (generate first)

                    //                 $template = DocumentTemplate::find(16);
                    //                 $templateBody = (string) ($template->body ?? '');

                    //                 $itemsHtml = $record->items->map(function ($item, $index) {
                    //                     return "
                    //     <tr style='border-bottom:1px solid #000;'>
                    //         <td style='padding:6px; text-align:center;'>" . ($index + 1) . "</td>
                    //         <td style='padding:6px; text-align:center;'>" . \Carbon\Carbon::parse($item->po_date)->format('d-m-Y') . "</td>
                    //         <td style='padding:6px; text-align:center;'>" . ($item->purchaseOrder?->number ?? '') . "</td>
                    //         <td style='padding:6px; text-align:center;'>" . ($item->invoice_no ?? '') . "</td>
                    //         <td style='padding:6px; text-align:right;'>₹ " . number_format($item->amount, 2) . "</td>
                    //         <td style='padding:6px; text-align:center;'>" . $item->payment_doc_no . "</td>
                    //     </tr>";
                    //                 })->implode('');

                    //                 $totalAmount = (float) $record->items->sum('amount');

                    //                 $map = [
                    //                     '$ACCOUNT_NAME' => $record->vendor->name ?? '',
                    //                     '$ACCOUNT_ADDRESS' => $record->vendor->address ?? '',
                    //                     '$ACCOUNT_PHONE' => $record->vendor->phone ?? '',
                    //                     '$ACCOUNT_GSTIN' => $record->vendor->gst_number ?? '',
                    //                     '$ACCOUNT_STATE' => $record->vendor->state ?? '',
                    //                     '$PAYMENT_DOC_NO' => $record->payment_doc_no,
                    //                     '$DATE' => \Carbon\Carbon::parse($record->date)->format('d-m-Y'),
                    //                     '$AMOUNT' => number_format($totalAmount, 2),
                    //                     '$AMOUNT_IN_WORDS' => ucfirst(
                    //                         \NumberFormatter::create('en_IN', \NumberFormatter::SPELLOUT)->format($totalAmount)
                    //                     ),
                    //                     '$ITEMS' => $itemsHtml,
                    //                 ];

                    //                 $body = $templateBody;
                    //                 foreach ($map as $key => $value) {
                    //                     $body = str_replace($key, (string) $value, $body);
                    //                 }

                    //                 if ($record->document_id) {
                    //                     Document::where('id', $record->document_id)->delete();
                    //                 }

                    //                 $document = Document::create([
                    //                     'document_template_id' => 16,
                    //                     'model_type' => PaymentAdvice::class,
                    //                     'model_id' => $record->id,
                    //                     'body' => $body,
                    //                 ]);

                    //                 // $record->document_id = $document->id;
                    //                 $record->save();

                    //                 // 🖨 PRINT
                    //                 $url = PrintDocument::getUrl(['record' => $document->id]);

                    //                 $livewire->js(<<<JS
                    //     const iframe = document.createElement('iframe');
                    //     iframe.style.position = 'absolute';
                    //     iframe.style.width = '0';
                    //     iframe.style.height = '0';
                    //     iframe.style.border = '0';
                    //     iframe.src = "{$url}";
                    //     document.body.appendChild(iframe);
                    //     iframe.onload = function () {
                    //         iframe.contentWindow.focus();
                    //         iframe.contentWindow.print();
                    //     };
                    // JS);
                    //             }),


                    Tables\Actions\Action::make('print_payment_advice')
                        ->label('Print')
                        ->icon('heroicon-o-printer')
                        ->color('warning')
                        ->action(function (PaymentAdvice $record, $livewire) {

                            // Generate latest document
                            self::generatePaymentAdviceDocument($record);

                            // Vendor code
                            $vendorCode = $record->vendor?->code ?? 'VENDOR';

                            // Payment date → DDMMYY
                            $dateCode = Carbon::parse($record->date)->format('dmy');

                            // Custom filename
                            $fileName = $vendorCode . $dateCode;

                            // Print URL
                            $url = PrintDocument::getUrl([
                                'record' => $record->document_id,
                            ]);

                            $livewire->js(<<<JS
            const iframe = document.createElement('iframe');

            iframe.style.position = 'absolute';
            iframe.style.width = '0';
            iframe.style.height = '0';
            iframe.style.border = '0';

            iframe.src = "{$url}";

            document.body.appendChild(iframe);

            iframe.onload = function () {

                const doc = iframe.contentDocument || iframe.contentWindow.document;

                // Set custom print/PDF title
                const title = doc.querySelector('title');

                if (title) {
                    title.textContent = "{$fileName}";
                } else {
                    const newTitle = doc.createElement('title');
                    newTitle.textContent = "{$fileName}";
                    doc.head.appendChild(newTitle);
                }

                iframe.contentWindow.focus();

                iframe.contentWindow.print();
            };
        JS);
                        }),
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make(),

                ])->dropdown()->tooltip('More actions'),
            ])

            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    ExportBulkAction::make()
                        ->label('Export')
                        ->exports([
                            ExcelExport::make('payment-advices')
                                ->fromTable()
                                ->withColumns([
                                    Column::make('vendor.name')
                                        ->heading('Vendor')
                                        ->formatStateUsing(
                                            fn($record) => $record->vendor
                                                ? "{$record->vendor->name} ({$record->vendor->code})"
                                                : '-'
                                        ),
                                ])
                                ->withFilename(fn() => 'payment-advices-' . now()->format('Y-m-d-His'))
                                ->withWriterType(\Maatwebsite\Excel\Excel::XLSX),
                        ]),
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            ItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPaymentAdvice::route('/'),
            'create' => Pages\CreatePaymentAdvice::route('/create'),
            'edit' => Pages\EditPaymentAdvice::route('/{record}/edit'),
        ];
    }
    protected static function generatePaymentAdviceDocument(PaymentAdvice $record)
    {
        // 1️⃣ Fetch template
        $template = DocumentTemplate::find(16);
        $body = (string) ($template->body ?? '');

        // 2️⃣ Build ITEMS rows
        $itemsHtml = $record->items->map(function ($item, $index) {

            $poNumber = $item->purchaseOrder?->number ?? '';
            $invoiceNo = $item->invoice_no ?? '';
            $date = Carbon::parse($item->po_date)->format('d-m-Y');

            return "
        <tr style='border-bottom:1px solid #000;'>
            <td style='padding:6px; text-align:center;'>" . ($index + 1) . "</td>
            <td style='padding:6px; text-align:center;'>{$date}</td>
            <td style='padding:6px; text-align:center;'>{$poNumber}</td>
            <td style='padding:6px; text-align:center;'>{$invoiceNo}</td>
            <td style='padding:6px; text-align:right;'>₹ " . number_format($item->amount, 2) . "</td>
            <td style='padding:6px; text-align:center;'>{$item->payment_doc_no}</td>
        </tr>";
        })->implode('');
        // 3️⃣ Calculate total amount
        $totalAmount = $record->items->sum('amount');

        // 4️⃣ Replace template variables
        $map = [
            '$ACCOUNT_NAME' => $record->vendor->name ?? '',
            '$ACCOUNT_ADDRESS' => $record->vendor->address ?? '',
            '$ACCOUNT_PHONE' => $record->vendor->phone ?? '',
            '$ACCOUNT_GSTIN' => $record->vendor->gst_number ?? '',
            '$ACCOUNT_STATE' => $record->vendor->state ?? '',
            '$PAYMENT_DOC_NO' => $record->payment_doc_no,
            '$DATE' => Carbon::parse($record->date)->format('d-m-Y'),
            '$AMOUNT' => number_format($totalAmount, 2),
            '$AMOUNT_IN_WORDS' => \NumberFormatter::create('en_IN', \NumberFormatter::SPELLOUT)->format($record->total_amount),
            '$ITEMS' => $itemsHtml,
        ];

        foreach ($map as $key => $value) {
            $body = str_replace($key, (string) $value, $body);
        }

        // 5️⃣ Delete old document if exists
        if ($record->document_id) {
            Document::where('id', $record->document_id)->delete();
        }

        // 6️⃣ Create document
        $document = Document::create([
            'document_template_id' => 16,
            'model_type' => PaymentAdvice::class,
            'model_id' => $record->id,
            'body' => $body,
        ]);

        $record->save();

        return view('filament-docs::print', ['record' => $document]);
    }

    protected static function printPaymentAdvice(PaymentAdvice $record, $livewire): void
    {
        // 1️⃣ Generate (or regenerate) the document
        self::generatePaymentAdviceDocument($record);

        // 2️⃣ Open print preview via iframe
        $url = PrintDocument::getUrl(['record' => $record->document_id]);

        $livewire->js(<<<JS
        const iframe = document.createElement('iframe');
        iframe.style.position = 'absolute';
        iframe.style.width = '0';
        iframe.style.height = '0';
        iframe.style.border = '0';
        iframe.src = "{$url}";
        document.body.appendChild(iframe);
        iframe.onload = function () {
            iframe.contentWindow.focus();
            iframe.contentWindow.print();
        };
    JS);
    }
}
