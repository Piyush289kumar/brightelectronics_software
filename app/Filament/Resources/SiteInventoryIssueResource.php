<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SiteInventoryIssueResource\Pages;
use App\Filament\Resources\SiteInventoryIssueResource\RelationManagers;
use App\Models\Product;
use App\Models\SiteInventoryIssue;
use App\Models\Store;
use Auth;
use Filament\Forms;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;

class SiteInventoryIssueResource extends BaseResource
{
    protected static ?string $model = SiteInventoryIssue::class;
    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';
    protected static ?string $navigationGroup = 'Branches';
    protected static ?string $label = 'Stock Out';
    protected static ?string $navigationLabel = 'Stock Out';

    protected static function permission(string $action): string
    {
        return "{$action}_site::inventory::issue";
    }

    protected static ?int $navigationSort = 10;
    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                // Store + Site + Issued By + Notes
                Grid::make(3)->schema([

                    // Select::make('store_id')
                    //     ->label('Branch')
                    //     ->relationship(
                    //         name: 'store',
                    //         titleAttribute: 'name',
                    //         modifyQueryUsing: function ($query) {

                    //             $user = Auth::user();

                    //             if (
                    //                 !$user->hasAnyRole([
                    //                     'Administrator',
                    //                     'Developer',
                    //                     'admin',
                    //                 ])
                    //             ) {
                    //                 $query->where('id', $user->store_id);
                    //             }

                    //             return $query;
                    //         }
                    //     )
                    //     ->required()
                    //     ->searchable()
                    //     ->preload()
                    //     ->default(fn() => Auth::user()?->store_id)
                    //     ->disabled(fn() => !Auth::user()?->hasAnyRole([
                    //         'Administrator',
                    //         'Developer',
                    //         'admin',
                    //     ]))
                    //     ->dehydrated(true),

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
                        ->live()
                        ->afterStateUpdated(fn(callable $set) => $set('assigned_engineers', []))
                        ->dehydrated(true),



                    ToggleButtons::make('issue_source')
                        ->label('Issue For')
                        ->options([
                            'job_card' => 'Job Card',
                            'transfer_order' => 'Branch Transfer',
                        ])
                        ->icons([
                            'job_card' => 'heroicon-o-wrench-screwdriver',
                            'transfer_order' => 'heroicon-o-arrow-right-circle',
                        ])
                        ->colors([
                            'job_card' => 'primary',
                            'transfer_order' => 'success',
                        ])
                        ->default('job_card')
                        ->inline()
                        ->live()
                        ->required(),

                    Select::make('job_card_id')
                        ->label('Job Card')
                        ->relationship(
                            name: 'jobCard',
                            titleAttribute: 'job_id',
                            modifyQueryUsing: function ($query, callable $get) {

                                $storeId = $get('store_id');

                                $query->orderByDesc('id');

                                if ($storeId) {
                                    $query->whereHas('complain', function ($q) use ($storeId) {
                                        $q->where('store_id', $storeId);
                                    });
                                }

                                return $query;
                            }
                        )
                        ->required(fn($get) => $get('issue_source') === 'job_card')
                        ->visible(fn($get) => $get('issue_source') === 'job_card')
                        ->searchable()
                        ->preload()
                        ->live(),

                    Select::make('transfer_order_id')
                        ->label('Transfer Order')
                        ->options(function (callable $get) {

                            $storeId = $get('store_id');

                            return \App\Models\Invoice::query()
                                ->where('document_type', 'transfer_order')
                                ->where('status', 'pending')
                                ->when(
                                    $storeId,
                                    fn($q) => $q->where('billable_id', $storeId)
                                )
                                ->pluck('number', 'id');
                        })
                        ->searchable()
                        ->preload()
                        ->visible(fn($get) => $get('issue_source') === 'transfer_order')
                        ->live()
                        ->afterStateUpdated(function ($state, callable $set) {

                            if (!$state) {
                                return;
                            }

                            $transfer = \App\Models\Invoice::with('items')
                                ->find($state);

                            if (!$transfer) {
                                return;
                            }
                            $set(
                                'items',
                                $transfer->items->map(function ($item) use ($transfer) {
                                    return [
                                        'product_id' => $item->product_id,
                                        'quantity' => $item->quantity,
                                        'return_qty' => 0,
                                        'notes' => sprintf(
                                            'Transfer Order %s | Source: %s',
                                            $transfer->number,
                                            $transfer->billable?->code ?? ''
                                        ),
                                    ];
                                })->toArray()
                            );
                            $set(
                                'notes',
                                sprintf(
                                    'Generated from Transfer Order %s | Source Branch: %s',
                                    $transfer->number,
                                    $transfer->billable?->code ?? ''
                                )
                            );
                        }),

                    // Select::make('job_card_id')
                    //     ->label('Job Card')
                    //     ->relationship(
                    //         name: 'jobCard',
                    //         titleAttribute: 'job_id',
                    //         modifyQueryUsing: fn($query) => $query->orderBy('id', 'desc')
                    //     )
                    //     ->required()
                    //     ->searchable()
                    //     ->preload()
                    //     ->reactive(),

                    Select::make('issued_by')
                        ->label('Issued By')
                        ->relationship('issuer', 'name') // assumes model has issuer() -> belongsTo(User::class, 'issued_by')
                        ->required()
                        ->default(fn() => Auth::id()) // always default to current logged in user
                        ->disabled(fn() => !Auth::user()?->isAdmin()) // disable if not admin
                        ->dehydrated(),

                    Textarea::make('notes')
                        ->label('Notes')
                        ->rows(2)
                        ->columnSpanFull(),

                ]),

                Grid::make(1)->schema([
                    // Repeater for multiple products
                    Repeater::make('items')
                        ->relationship()
                        ->schema([

                            Select::make('product_id')
                                ->label('Spare Parts')
                                ->options(
                                    Product::all()
                                        ->mapWithKeys(fn($p) => [
                                            $p->id => "{$p->name} ({$p->barcode})"
                                        ])
                                        ->toArray()
                                )
                                ->required()
                                ->searchable()
                                ->preload()
                                ->reactive(),

                            // ----------------------------------------------------
                            //  ISSUED QUANTITY (Only editable while issuing)
                            // ----------------------------------------------------
                            TextInput::make('quantity')
                                ->label('Issued Qty')
                                ->numeric()
                                ->minValue(1)
                                ->reactive()
                                ->live()
                                ->required()
                                ->maxValue(function (callable $get, $state) {

                                    $storeId = $get('../../store_id');
                                    $productId = $get('product_id');

                                    if (!$storeId || !$productId)
                                        return null;

                                    $inventory = \App\Models\StoreInventory::where('store_id', $storeId)
                                        ->where('product_id', $productId)
                                        ->first();

                                    $availableStock = $inventory?->quantity ?? 0;

                                    $items = collect($get('../../items') ?? []);

                                    $usedQty = $items
                                        ->where('product_id', $productId)
                                        ->sum('quantity');

                                    return max($availableStock - ($usedQty - ($state ?? 0)), 0);
                                })
                                ->helperText(function (callable $get) {

                                    $storeId = $get('../../store_id');
                                    $productId = $get('product_id');

                                    if (!$storeId || !$productId)
                                        return null;

                                    $inventory = \App\Models\StoreInventory::where('store_id', $storeId)
                                        ->where('product_id', $productId)
                                        ->first();

                                    $availableStock = $inventory?->quantity ?? 0;

                                    $items = collect($get('../../items') ?? []);

                                    $usedQty = $items
                                        ->where('product_id', $productId)
                                        ->sum('quantity');

                                    return "Stock Available: {$availableStock}";
                                })
                                ->disabled(fn(callable $get) => $get('../../status') === 'returned'), // ❌ cannot edit when returning
                            // ----------------------------------------------------
                            //  RETURN QUANTITY (Visible only when Returning)
                            // ----------------------------------------------------
                            TextInput::make('return_qty')
                                ->label('Return Qty')
                                ->numeric()
                                ->default(0)
                                ->minValue(0)
                                ->maxValue(
                                    fn(callable $get) =>
                                        $get('quantity') ?? 0 // cannot return more than issued
                                )
                                ->reactive()
                                ->afterStateUpdated(function ($state, callable $set, callable $get) {

                                    $issued = $get('quantity') ?? 0;

                                    if ($state > $issued) {
                                        $set('return_qty', $issued);
                                    }
                                })
                                ->helperText(
                                    fn(callable $get) =>
                                        "Issued: " . ($get('quantity') ?? 0)
                                ),

                            Textarea::make('notes')->rows(1)->columnSpanFull(),
                        ])
                        ->columns(3)
                        ->required()
                        ->visible(
                            fn() =>
                                auth()->user()->hasAnyRole(['Administrator', 'Store Manager', 'Team Leader', 'Team Lead'])
                        )

                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('store.name')->label('Branch')->formatStateUsing(fn($state, $record) => $record->store ? "{$record->store->name} ({$record->store->code})" : '-')->searchable(['store.name', 'store.code'])->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('jobCard.job_id')
                    ->label('Job Card')
                    ->description(fn($record) => $record->jobCard?->complain?->complain_id)
                    ->sortable()
                    ->searchable()
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('site.name')->label('Site')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('issuer.name')->label('Issued By')->sortable(),

                // Show number of products issued
                Tables\Columns\TextColumn::make('items_count')
                    ->counts('items')
                    ->label('Products Count'),

                // Or list product names
                Tables\Columns\TextColumn::make('items.product.name')
                    ->label('Spare Parts')
                    ->listWithLineBreaks()
                    ->limit(50),

                Tables\Columns\TextColumn::make('status')->sortable(),
                Tables\Columns\TextColumn::make('notes')->label('Note')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('created_at')->label('Issued On')->dateTime(),

            ])->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options([
                    'issued' => 'Issued',
                    'returned' => 'Returned',
                    'damaged' => 'Damaged',
                ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    ExportBulkAction::make()
                ]),
            ]);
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
            'index' => Pages\ListSiteInventoryIssues::route('/'),
            // 'create' => Pages\CreateSiteInventoryIssue::route('/create'),
            // 'edit' => Pages\EditSiteInventoryIssue::route('/{record}/edit'),
        ];
    }

    /**
     * Restrict floors listing to manager's store.
     */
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
