<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LedgerResource\Pages;
use App\Models\Ledger;
use Filament\Forms;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Filament\Tables\Columns\Summarizers\Sum;

class LedgerResource extends BaseResource
{
    protected static ?string $model = Ledger::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'Ledger Entries';
    protected static ?int $navigationSort = 6;
    protected static function permission(string $action): string
    {
        return "{$action}_ledger";
    }

    public static function form(Form $form): Form
    {
        return $form->schema([

            Grid::make(4)->schema([
                ToggleButtons::make('transaction_type')
                    ->label('Type')
                    ->options([
                        'debit' => 'Debit',
                        'credit' => 'Credit',
                    ])
                    ->required()
                    ->grouped()   // Groups buttons together like a toggle
                    ->inline()    // Shows them side-by-side
                    ->default('debit'),
                Forms\Components\DatePicker::make('date')
                    ->required()
                    ->default(now())
                    ->label('Transaction Date'),


                Forms\Components\Select::make('store_id')
                    ->label('Branch')
                    ->relationship(
                        name: 'store',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn($query) => $query->orderBy('name')
                    )
                    ->getOptionLabelFromRecordUsing(
                        fn($record) => "{$record->name} ({$record->code})"
                    )
                    ->searchable(['name', 'code'])
                    ->preload()
                    ->live()
                    ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, $state) {
                        if (!$state) {
                            $set('account_id', null);
                            return;
                        }

                        $accountType = $get('payment_mode') === 'Cash'
                            ? 'cash'
                            : 'current_bank';

                        $account = \App\Models\Account::query()
                            ->where('store_id', $state)
                            ->where('account_type', $accountType)
                            ->where('is_active', true)
                            ->first();

                        $set('account_id', $account?->id);
                    }),

                Forms\Components\Select::make('account_id')
                    ->label('Account')
                    ->options(function (Forms\Get $get) {
                        $storeId = $get('store_id');

                        if (!$storeId) {
                            return [];
                        }

                        return \App\Models\Account::query()
                            ->where('store_id', $storeId)
                            ->where('is_active', true)
                            ->orderBy('account_name')
                            ->pluck('account_name', 'id')
                            ->toArray();
                    })
                    ->searchable()
                    ->required()
                    ->live()
                    ->placeholder('Select account'),
            ]),


            Grid::make(4)->schema([

                Forms\Components\TextInput::make('amount')
                    ->numeric()
                    ->required()
                    ->prefix('₹')
                    ->label('Amount'),

                Forms\Components\Select::make('payment_mode')
                    ->label('Payment Mode')
                    ->options([
                        'Cash' => 'Cash',
                        'UPI' => 'UPI',
                        'Cheque' => 'Cheque',
                        'Card' => 'Card',
                        'NEFT' => 'NEFT',
                        'RTGS' => 'RTGS',
                        'IMPS' => 'IMPS',
                        'Bank Transfer' => 'Bank Transfer',
                        'Wallet' => 'Wallet',
                    ])
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, ?string $state) {
                        if ($state === 'Cash') {
                            $set('reference', null);
                        }

                        $storeId = $get('store_id');

                        if (!$storeId || !$state) {
                            $set('account_id', null);
                            return;
                        }

                        $accountType = $state === 'Cash' ? 'cash' : 'current_bank';

                        $account = \App\Models\Account::query()
                            ->where('store_id', $storeId)
                            ->where('account_type', $accountType)
                            ->where('is_active', true)
                            ->first();

                        $set('account_id', $account?->id);
                    }),

                Forms\Components\TextInput::make('reference')
                    ->label('Reference Number')
                    ->placeholder('UTR / UPI / Cheque No.')
                    ->visible(fn(Forms\Get $get) => $get('payment_mode') !== 'Cash')
                    ->dehydrateStateUsing(function ($state) {
                        // Empty string -> NULL
                        return filled($state) ? trim($state) : null;
                    })
                    ->nullable(),

                Forms\Components\Toggle::make('is_reconciled')
                    ->label('Payment Received')
                    ->helperText('Turn ON after payment has been verified.')
                    ->inline(false)
                    ->default(false)
                    ->onColor('success')
                    ->offColor('danger')
                    ->onIcon('heroicon-o-check-circle')
                    ->offIcon('heroicon-o-x-circle')
                    ->visible(fn() => auth()->user()->hasAnyRole([
                        'Administrator',
                        'Developer',
                        'admin',
                        'Manager',
                        'Store Manager',
                        'Team Leader',
                        'Team Lead',
                    ]))
            ]),

            Forms\Components\TextInput::make('narration')
                ->label('Narration')
                ->columnSpanFull(),

            Forms\Components\FileUpload::make('payment_reference_image_path')
                ->label('Payment Reference Image')
                ->image()
                ->previewable(true)
                ->nullable()
                ->directory('payment-references')
                ->disk('public')
                ->visibility('public')
                ->imagePreviewHeight('150')
                ->downloadable()
                ->openable()
                ->acceptedFileTypes([
                    'image/jpeg',
                    'image/png',
                    'image/webp',
                ])
                ->maxSize(10240) // 10 MB
                ->required(fn(Forms\Get $get) => filled($get('payment_reference_number')))
                ->validationMessages([
                    'max' => 'Image size must not exceed 10 MB.',
                    'required' => 'Payment reference image is required when a reference number is entered.',
                ])
                ->columnSpanFull(),

        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([

                Tables\Columns\IconColumn::make('is_reconciled')
                    ->label('Reconciled')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('danger')
                    ->sortable(),

                Tables\Columns\TextColumn::make('date')
                    ->date('d M Y')
                    ->sortable(),

                Tables\Columns\ImageColumn::make('payment_reference_image_path')
                    ->label('Receipt')
                    ->disk('public')
                    ->square()
                    ->size(50)
                    ->action(
                        Tables\Actions\Action::make('viewImage')
                            ->modalHeading('Receipt')
                            ->modalContent(fn($record) => view(
                                'filament.components.modals.product-image',
                                ['image' => $record->payment_reference_image_path]
                            ))
                            ->modalWidth('xl')
                    )
                    ->toggleable(),

                Tables\Columns\TextColumn::make('store.name')
                    ->label('Branch')->formatStateUsing(fn($state, $record) => $record->store ? "{$record->store->name} ({$record->store->code})" : '-')->searchable(['store.name', 'store.code'])->sortable()->toggleable(),

                Tables\Columns\TextColumn::make('account.account_name')
                    ->label('Account')
                    ->searchable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('narration')
                    ->limit(40)
                    ->searchable()
                    ->wrap(),

                Tables\Columns\BadgeColumn::make('transaction_type')
                    ->label('Type')
                    ->colors([
                        'danger' => 'credit',
                        'success' => 'debit',
                    ]),

                Tables\Columns\TextColumn::make('payment_mode')
                    ->label('Mode')
                    ->badge()
                    ->colors([
                        'success' => 'Cash',
                        'info' => 'UPI',
                        'warning' => 'Cheque',
                        'primary' => 'Card',
                        'gray' => 'NEFT',
                    ])
                    ->toggleable(),

                Tables\Columns\TextColumn::make('reference')
                    ->label('Reference')
                    ->copyable()
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('amount')
                    ->label('Amount')
                    ->money('INR')
                    ->sortable()
                    ->alignEnd()
                    ->summarize(
                        Sum::make()
                            ->label('Total')
                            ->money('INR')
                    ),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime('d M Y h:i A')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->searchable(false)
            ->defaultSort('created_at', 'desc')
            ->filters([

                Tables\Filters\Filter::make('job_or_complain')
                    ->label('Complaint / Job Card')
                    ->form([
                        Forms\Components\TextInput::make('search')
                            ->label('Complaint ID or Job Card ID')
                            ->placeholder('Enter Complaint ID or Job Card ID'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {

                        if (blank($data['search'])) {
                            return $query;
                        }

                        $search = trim($data['search']);

                        /*
                        |--------------------------------------------------------------------------
                        | First: Find matching Job Card IDs and Complaint IDs
                        |--------------------------------------------------------------------------
                        */

                        $jobCardIds = \App\Models\JobCard::query()
                            ->where('job_id', 'like', "%{$search}%")
                            ->pluck('id');

                        $complainIdsFromJobCards = \App\Models\JobCard::query()
                            ->where('job_id', 'like', "%{$search}%")
                            ->pluck('complain_id');

                        $complainIds = \App\Models\Complain::query()
                            ->where('complain_id', 'like', "%{$search}%")
                            ->pluck('id');

                        /*
                        |--------------------------------------------------------------------------
                        | Return ALL linked ledgers
                        |--------------------------------------------------------------------------
                        |
                        | If search is Complaint ID:
                        |   Complaint ledger + Job Card ledger
                        |
                        | If search is Job Card ID:
                        |   Job Card ledger + linked Complaint ledger
                        |
                        */

                        return $query->where(function (Builder $query) use ($search, $jobCardIds, $complainIdsFromJobCards, $complainIds) {

                            // Direct Job Card ledger
                            if ($jobCardIds->isNotEmpty()) {
                                $query->whereIn('job_card_id', $jobCardIds);
                            }

                            // Complaint ledger linked to searched Job Card
                            if ($complainIdsFromJobCards->isNotEmpty()) {
                                $query->orWhereIn('complain_id', $complainIdsFromJobCards);
                            }

                            // Direct Complaint search
                            if ($complainIds->isNotEmpty()) {
                                $query->orWhereIn('complain_id', $complainIds);

                                // Job Cards belonging to searched Complaint
                                $linkedJobCardIds = \App\Models\JobCard::query()
                                    ->whereIn('complain_id', $complainIds)
                                    ->pluck('id');

                                if ($linkedJobCardIds->isNotEmpty()) {
                                    $query->orWhereIn('job_card_id', $linkedJobCardIds);
                                }
                            }

                            /*
                            |--------------------------------------------------------------------------
                            | Fallback for Visit Charge narration
                            |--------------------------------------------------------------------------
                            */

                            $query->orWhere('narration', 'like', "%{$search}%");
                        });
                    }),

                // Debit / Credit
                Tables\Filters\SelectFilter::make('transaction_type')
                    ->label('Type')
                    ->options([
                        'debit' => 'Debit',
                        'credit' => 'Credit',
                    ]),

                // Payment Mode
                Tables\Filters\SelectFilter::make('payment_mode')
                    ->label('Payment Mode')
                    ->options([
                        'Cash' => 'Cash',
                        'UPI' => 'UPI',
                        'Cheque' => 'Cheque',
                        'Card' => 'Card',
                        'NEFT' => 'NEFT',
                        'RTGS' => 'RTGS',
                        'IMPS' => 'IMPS',
                        'Bank Transfer' => 'Bank Transfer',
                        'Wallet' => 'Wallet',
                    ])
                    ->searchable(),

                // Date Range
                Tables\Filters\Filter::make('date_range')
                    ->label('Date')
                    ->form([
                        Grid::make(2)->schema([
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
                                fn(Builder $query, $date) =>
                                    $query->whereDate('date', '>=', $date)
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn(Builder $query, $date) =>
                                    $query->whereDate('date', '<=', $date)
                            );
                    }),

                Tables\Filters\TernaryFilter::make('is_reconciled')
                    ->label('Reconciled')
                    ->boolean()
                    ->default(true),

                Tables\Filters\SelectFilter::make('account_id')
                    ->relationship('account', 'account_name')->label('Account')
            ])
            ->actions([

                Tables\Actions\ActionGroup::make([
                    Tables\Actions\EditAction::make()
                        ->disabled(function ($record) {
                            $user = auth()->user();
                            // Admins can always edit
                            if (
                                $user->hasAnyRole([
                                    'Administrator',
                                    'Developer',
                                    'admin',
                                ])
                            ) {
                                return false;
                            }
                            // Others cannot edit after reconciliation
                            return $record->is_reconciled;
                        }),

                    Tables\Actions\DeleteAction::make()
                        ->disabled(function ($record) {
                            $user = auth()->user();
                            // Admins can always edit
                            if (
                                $user->hasAnyRole([
                                    'Administrator',
                                    'Developer',
                                    'admin',
                                ])
                            ) {
                                return false;
                            }
                            // Others cannot edit after reconciliation
                            return $record->is_reconciled;
                        }),

                ])->dropdown()->tooltip('Actions')
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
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

        // Admins can access all ledger entries.
        if (
            $user->hasAnyRole([
                'Administrator',
                'Developer',
                'admin',
            ])
        ) {
            return $query;
        }

        // Use ONLY multi_store_id.
        $storeIds = $user->multi_store_id ?? [];

        if (!is_array($storeIds) || empty($storeIds)) {
            return $query->whereRaw('1 = 0');
        }

        $storeIds = array_map('intval', $storeIds);
        $userId = (int) $user->id;

        // Managers and team leaders: all ledger entries from assigned stores.
        if (
            $user->hasAnyRole([
                'Manager',
                'Store Manager',
                'Team Leader',
                'Team Lead',
            ])
        ) {
            return $query->whereIn('store_id', $storeIds);
        }

        // Engineers and Machine Men:
        // Assigned stores + complaints assigned to the logged-in user.
        if (
            $user->hasAnyRole([
                'Engineer',
                'Machine Men',
            ])
        ) {
            return $query
                ->whereIn('store_id', $storeIds)
                ->where(function (Builder $q) use ($userId) {

                    // Ledger linked directly to a complaint.
                    $q->whereHas('complain', function (Builder $complain) use ($userId) {
                        $complain->where(function (Builder $assignment) use ($userId) {
                            $assignment
                                ->whereJsonContains('assigned_engineers', $userId)
                                ->orWhereJsonContains('assigned_engineers', (string) $userId);
                        });
                    })

                        // Ledger linked through a Job Card -> Complaint.
                        ->orWhereHas('jobCard.complain', function (Builder $complain) use ($userId) {
                        $complain->where(function (Builder $assignment) use ($userId) {
                            $assignment
                                ->whereJsonContains('assigned_engineers', $userId)
                                ->orWhereJsonContains('assigned_engineers', (string) $userId);
                        });
                    });
                });
        }

        // All other roles: no access.
        return $query->whereRaw('1 = 0');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLedgers::route('/'),
            // 'create' => Pages\CreateLedger::route('/create'),
            // 'edit' => Pages\EditLedger::route('/{record}/edit'),
        ];
    }
}
