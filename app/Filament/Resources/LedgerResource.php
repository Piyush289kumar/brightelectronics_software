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
use App\Models\Account;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAdvice;
use App\Models\PaymentAdviceItem;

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
                    ->default('debit')
                    ->disabled()
                    ->dehydrated(),
                    
                Forms\Components\DatePicker::make('date')
                    ->required()
                    ->default(now())
                    ->label('Transaction Date'),


                // Forms\Components\Select::make('store_id')
                //     ->label('Branch')
                //     ->relationship(
                //         name: 'store',
                //         titleAttribute: 'name',
                //         modifyQueryUsing: fn($query) => $query->orderBy('name')
                //     )
                //     ->getOptionLabelFromRecordUsing(
                //         fn($record) => "{$record->name} ({$record->code})"
                //     )
                //     ->searchable(['name', 'code'])
                //     ->preload()
                //     ->live()
                //     ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, $state) {
                //         if (!$state) {
                //             $set('account_id', null);
                //             return;
                //         }

                //         $accountType = $get('payment_mode') === 'Cash'
                //             ? 'cash'
                //             : 'current_bank';

                //         $account = \App\Models\Account::query()
                //             ->where('store_id', $state)
                //             ->where('account_type', $accountType)
                //             ->where('is_active', true)
                //             ->first();

                //         $set('account_id', $account?->id);
                //     }),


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
                    ->default(fn() => collect(Auth::user()?->multi_store_id ?? [])->map(fn($id) => (int) $id)->first())
                    ->live()
                    ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, $state) {
                        if (!$state) {
                            $set('account_id', null);
                            return;
                        }

                        $accountType = $get('payment_mode') === 'Cash'
                            ? 'cash'
                            : 'current_bank';

                        $account = Account::query()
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

            ->headerActions([
                Tables\Actions\Action::make('transfer_funds')
                    ->label('Account Transfer')
                    ->icon('heroicon-o-arrows-right-left')
                    ->color('primary')
                    ->modalHeading('Transfer Between Accounts')
                    ->modalDescription('Creates pending Credit (Out) and Debit (In) ledger entries. Account balances update only after Admin verification.')
                    ->modalWidth('2xl')
                    ->form([
                        Grid::make(2)->schema([
                            // Forms\Components\Select::make('store_id')
                            //     ->label('Branch')
                            //     ->relationship(
                            //         name: 'store',
                            //         titleAttribute: 'name',
                            //         modifyQueryUsing: fn($query) => $query->orderBy('name')
                            //     )
                            //     ->getOptionLabelFromRecordUsing(fn($record) => "{$record->name} ({$record->code})")
                            //     ->searchable(['name', 'code'])
                            //     ->preload()
                            //     ->live()
                            //     ->afterStateUpdated(function (Forms\Set $set) {
                            //         $set('from_account_id', null);
                            //         $set('to_account_id', null);
                            //     })
                            //     ->required(),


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
                                ->getOptionLabelFromRecordUsing(fn($record) => "{$record->name} ({$record->code})")
                                ->searchable(['name', 'code'])
                                ->preload()
                                ->default(fn() => collect(Auth::user()?->multi_store_id ?? [])->map(fn($id) => (int) $id)->first())
                                ->live()
                                ->afterStateUpdated(function (Forms\Set $set) {
                                    $set('from_account_id', null);
                                    $set('to_account_id', null);
                                })
                                ->required(),

                            Forms\Components\DatePicker::make('date')
                                ->label('Transfer Date')
                                ->default(now())
                                ->required(),
                        ]),

                        Grid::make(2)->schema([
                            Forms\Components\Select::make('from_account_id')
                                ->label('From Account (Money OUT - Credit)')
                                ->options(function (Forms\Get $get) {
                                    $storeId = $get('store_id');
                                    if (!$storeId) {
                                        return [];
                                    }

                                    return Account::query()
                                        ->where('store_id', $storeId)
                                        ->where('is_active', true)
                                        ->get()
                                        ->mapWithKeys(fn($acc) => [
                                            $acc->id => "{$acc->account_name} (₹" . number_format((float) $acc->current_balance, 2) . ")"
                                        ])
                                        ->toArray();
                                })
                                ->searchable()
                                ->live()
                                ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, $state) {
                                    if ($state && $get('to_account_id') == $state) {
                                        $set('to_account_id', null);
                                    }
                                })
                                ->required(),

                            Forms\Components\Select::make('to_account_id')
                                ->label('To Account (Money IN - Debit)')
                                ->options(function (Forms\Get $get) {
                                    $storeId = $get('store_id');
                                    $fromId = $get('from_account_id');
                                    if (!$storeId) {
                                        return [];
                                    }

                                    return Account::query()
                                        ->where('store_id', $storeId)
                                        ->where('is_active', true)
                                        ->when($fromId, fn($q) => $q->where('id', '!=', $fromId))
                                        ->get()
                                        ->mapWithKeys(fn($acc) => [
                                            $acc->id => "{$acc->account_name} (₹" . number_format((float) $acc->current_balance, 2) . ")"
                                        ])
                                        ->toArray();
                                })
                                ->different('from_account_id')
                                ->searchable()
                                ->required(),
                        ]),

                        Grid::make(3)->schema([
                            Forms\Components\TextInput::make('amount')
                                ->label('Transfer Amount')
                                ->numeric()
                                ->minValue(1)
                                ->prefix('₹')
                                ->required(),

                            Forms\Components\Select::make('payment_mode')
                                ->label('Transfer Mode')
                                ->options([
                                    'Cash' => 'Cash (Deposit / Withdrawal)',
                                    'Bank Transfer' => 'Bank Transfer',
                                    'NEFT' => 'NEFT',
                                    'RTGS' => 'RTGS',
                                    'IMPS' => 'IMPS',
                                    'UPI' => 'UPI',
                                    'Cheque' => 'Cheque',
                                ])
                                ->default('Cash')
                                ->live()
                                ->required(),

                            Forms\Components\TextInput::make('reference')
                                ->label('Reference / Slip No.')
                                ->placeholder('Deposit slip / UTR / Cheque No.')
                                ->nullable(),
                        ]),

                        Forms\Components\TextInput::make('narration')
                            ->label('Remarks / Narration')
                            ->placeholder('e.g., Cash deposited into Current Account')
                            ->columnSpanFull(),

                        Forms\Components\FileUpload::make('payment_reference_image_path')
                            ->label('Deposit Slip / Transfer Receipt')
                            ->image()
                            ->directory('payment-references')
                            ->disk('public')
                            ->visibility('public')
                            ->maxSize(10240)
                            ->nullable()
                            ->columnSpanFull(),
                    ])
                    ->action(function (array $data): void {
                        DB::transaction(function () use ($data) {
                            $fromAccount = Account::lockForUpdate()->findOrFail($data['from_account_id']);
                            $toAccount = Account::lockForUpdate()->findOrFail($data['to_account_id']);

                            if ((float) $fromAccount->current_balance < (float) $data['amount']) {
                                Notification::make()
                                    ->title('Insufficient Balance')
                                    ->body("{$fromAccount->account_name} only has ₹" . number_format((float) $fromAccount->current_balance, 2))
                                    ->danger()
                                    ->send();

                                throw new \RuntimeException('Insufficient source account balance.');
                            }

                            $groupId = (string) Str::uuid();
                            $note = filled($data['narration'] ?? null) ? " — {$data['narration']}" : '';

                            // 1. Source Account: Money OUT ('credit' in your Ledger model)
                            Ledger::create([
                                'store_id' => $data['store_id'],
                                'account_id' => $fromAccount->id,
                                'date' => $data['date'],
                                'transaction_type' => 'credit',
                                'payment_mode' => $data['payment_mode'],
                                'amount' => $data['amount'],
                                'reference' => $data['reference'] ?? null,
                                'narration' => "Transfer Out to {$toAccount->account_name}{$note}",
                                'payment_reference_image_path' => $data['payment_reference_image_path'] ?? null,
                                'transfer_group_id' => $groupId,
                                'is_reconciled' => false, // Pending Admin Verification
                            ]);

                            // 2. Destination Account: Money IN ('debit' in your Ledger model)
                            Ledger::create([
                                'store_id' => $data['store_id'],
                                'account_id' => $toAccount->id,
                                'date' => $data['date'],
                                'transaction_type' => 'debit',
                                'payment_mode' => $data['payment_mode'],
                                'amount' => $data['amount'],
                                'reference' => $data['reference'] ?? null,
                                'narration' => "Transfer In from {$fromAccount->account_name}{$note}",
                                'payment_reference_image_path' => $data['payment_reference_image_path'] ?? null,
                                'transfer_group_id' => $groupId,
                                'is_reconciled' => false, // Pending Admin Verification
                            ]);
                        });

                        Notification::make()
                            ->title('Transfer Entry Recorded')
                            ->body('Pending Admin verification before account balances are updated.')
                            ->warning()
                            ->send();
                    }),
            ])
            ->columns([

                Tables\Columns\IconColumn::make('is_reconciled')
                    ->label('Reconciled')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('danger')
                    ->sortable(),

                Tables\Columns\TextColumn::make('paymentAdvice.payment_advice_number')
                    ->label('Payment Advice No.')
                    ->placeholder('-')
                    ->copyable()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('paymentAdvice', function (Builder $q) use ($search) {
                            $q->where('payment_advice_number', 'like', "%{$search}%");
                        });
                    })
                    ->sortable()
                    ->toggleable(),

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
                    ->label('Branch')->formatStateUsing(fn($state, $record) => $record->store ? "{$record->store->name} ({$record->store->code})" : '-')->sortable()->toggleable(),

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
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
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

                Tables\Filters\SelectFilter::make('payment_advice_id')
                    ->label('Payment Advice')
                    ->relationship(
                        name: 'paymentAdvice',
                        titleAttribute: 'payment_advice_number'
                    )
                    ->searchable()
                    ->preload(),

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
                    ->placeholder('All Entries')
                    ->trueLabel('Verified Only')
                    ->falseLabel('Pending Verification')
                    ->default('Verified Only'),

                Tables\Filters\SelectFilter::make('account_id')
                    ->label('Account')
                    ->relationship(
                        name: 'account',
                        titleAttribute: 'account_name',
                        modifyQueryUsing: function (Builder $query) {
                            $user = Auth::user();

                            if (!$user) {
                                return $query->whereRaw('1 = 0');
                            }

                            if ($user->hasAnyRole(['Administrator', 'Developer', 'admin'])) {
                                return $query->orderBy('account_name');
                            }

                            $storeIds = is_array($user->multi_store_id)
                                ? array_map('intval', $user->multi_store_id)
                                : [];

                            if (empty($storeIds)) {
                                return $query->whereRaw('1 = 0');
                            }

                            return $query->whereIn('store_id', $storeIds)->orderBy('account_name');
                        }
                    ),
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


                    // Tables\Actions\Action::make('convert_payment_advice')
                    //     ->label('Convert to Payment Advice')
                    //     ->icon('heroicon-o-document-plus')
                    //     ->color('success')
                    //     ->requiresConfirmation()
                    //     ->modalHeading('Convert Individual Payment to Payment Advice')
                    //     ->modalDescription('Create a Payment Advice for this verified purchase payment.')
                    //     ->modalSubmitActionLabel('Create Payment Advice')

                    //     // Show only for individual purchase payment Ledger entries.
                    //     ->visible(
                    //         fn(Ledger $record): bool =>
                    //             $record->transaction_type === 'credit'
                    //             && $record->is_reconciled
                    //             && is_null($record->payment_advice_id)
                    //             && $record->ledgerable_type === Payment::class
                    //             && filled($record->ledgerable_id)
                    //     )

                    //     ->action(function (Ledger $record) {

                    //         try {

                    //             $advice = DB::transaction(function () use ($record) {

                    //                 // Lock selected Ledger entry.
                    //                 $ledger = Ledger::query()
                    //                     ->lockForUpdate()
                    //                     ->findOrFail($record->id);

                    //                 if ($ledger->payment_advice_id) {
                    //                     throw new \RuntimeException(
                    //                         'This Ledger entry already has a Payment Advice.'
                    //                     );
                    //                 }

                    //                 if (
                    //                     !$ledger->is_reconciled
                    //                     || $ledger->transaction_type !== 'credit'
                    //                     || $ledger->ledgerable_type !== Payment::class
                    //                 ) {
                    //                     throw new \RuntimeException(
                    //                         'This is not a verified individual purchase payment.'
                    //                     );
                    //                 }

                    //                 // Get the exact Payment linked to this Ledger.
                    //                 $payment = Payment::query()
                    //                     ->whereKey($ledger->ledgerable_id)
                    //                     ->where('payable_type', Invoice::class)
                    //                     ->where('type', 'outgoing')
                    //                     ->where('status', 'completed')
                    //                     ->firstOrFail();

                    //                 // Verify payment and Ledger details.
                    //                 if (
                    //                     (int) $payment->account_id !== (int) $ledger->account_id
                    //                     || $payment->payment_date != $ledger->date
                    //                     || abs((float) $payment->amount - (float) $ledger->amount) > 0.01
                    //                 ) {
                    //                     throw new \RuntimeException(
                    //                         'Payment details do not match this Ledger entry.'
                    //                     );
                    //                 }

                    //                 // Get the purchase order.
                    //                 $po = Invoice::query()
                    //                     ->whereKey($payment->payable_id)
                    //                     ->where('document_type', 'purchase')
                    //                     ->firstOrFail();

                    //                 // Check whether this PO already has Payment Advice.
                    //                 $alreadyUsed = PaymentAdviceItem::query()
                    //                     ->where('purchase_order_id', $po->id)
                    //                     ->exists();

                    //                 if ($alreadyUsed) {
                    //                     throw new \RuntimeException(
                    //                         'This purchase order already has a Payment Advice.'
                    //                     );
                    //                 }

                    //                 if (!$po->billable_id) {
                    //                     throw new \RuntimeException(
                    //                         'Vendor not found for this purchase order.'
                    //                     );
                    //                 }

                    //                 // Create Payment Advice.
                    //                 $advice = PaymentAdvice::create([
                    //                     'store_id' => $ledger->store_id,
                    //                     'vendor_id' => $po->billable_id,
                    //                     'date' => $ledger->date,
                    //                     'payment_advice_start_date' => $ledger->date,
                    //                     'payment_advice_end_date' => $ledger->date,
                    //                     'invoice_amount' => $payment->amount,
                    //                 ]);

                    //                 // Create one item for this purchase order.
                    //                 PaymentAdviceItem::create([
                    //                     'payment_advice_id' => $advice->id,
                    //                     'purchase_order_id' => $po->id,
                    //                     'invoice_id' => $po->id,
                    //                     'invoice_no' => $po->place_of_supply
                    //                         ?? $po->vendor?->state
                    //                         ?? '',
                    //                     'po_date' => $po->document_date,
                    //                     'amount' => $payment->amount,
                    //                     'payment_doc_no' => $payment->reference_no ?? '',
                    //                 ]);

                    //                 // Link this exact Ledger entry.
                    //                 $ledger->update([
                    //                     'payment_advice_id' => $advice->id,
                    //                 ]);

                    //                 return $advice;
                    //             });

                    //             Notification::make()
                    //                 ->title('Payment Advice created successfully.')
                    //                 ->body('Advice Number: ' . $advice->payment_advice_number)
                    //                 ->success()
                    //                 ->send();

                    //         } catch (\Throwable $e) {

                    //             report($e);

                    //             Notification::make()
                    //                 ->title('Payment Advice creation failed.')
                    //                 ->body($e->getMessage())
                    //                 ->danger()
                    //                 ->send();
                    //         }
                    //     }),



                    Tables\Actions\Action::make('convert_payment_advice')
                        ->label('Convert to Payment Advice')
                        ->icon('heroicon-o-document-plus')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Convert Payment to Payment Advice')
                        ->modalDescription('Create a Payment Advice for this verified purchase payment.')
                        ->modalSubmitActionLabel('Create Payment Advice')
                        ->visible(
                            fn(Ledger $record): bool =>
                                $record->transaction_type === 'credit'
                                && $record->is_reconciled
                                && is_null($record->payment_advice_id)
                                && (
                                    ($record->ledgerable_type === Payment::class && filled($record->ledgerable_id))
                                    || str_starts_with((string) $record->narration, 'Bulk Purchase Payment for')
                                )
                        )
                        ->action(function (Ledger $record) {
                            try {
                                $advice = DB::transaction(function () use ($record) {
                                    $ledger = Ledger::query()
                                        ->lockForUpdate()
                                        ->findOrFail($record->id);

                                    if ($ledger->payment_advice_id) {
                                        throw new \RuntimeException('This Ledger entry already has a Payment Advice.');
                                    }

                                    if (!$ledger->is_reconciled || $ledger->transaction_type !== 'credit') {
                                        throw new \RuntimeException('This is not a verified credit ledger entry.');
                                    }

                                    $ledgerDate = \Illuminate\Support\Carbon::parse($ledger->date)->toDateString();

                                    // 1. Collect matching Payments (Single OR Bulk)
                                    if ($ledger->ledgerable_type === Payment::class && filled($ledger->ledgerable_id)) {
                                        $payments = Payment::query()
                                            ->whereKey($ledger->ledgerable_id)
                                            ->where('payable_type', Invoice::class)
                                            ->where('type', 'outgoing')
                                            ->where('status', 'completed')
                                            ->get();
                                    } else {
                                        // Parse PCH numbers from narration: "[PON, PCH, VendorNo]"
                                        preg_match_all('/\[[^,]+,\s*([^,\]]+),/', (string) $ledger->narration, $matches);
                                        $pchNumbers = array_values(array_filter(array_map('trim', $matches[1] ?? []), fn($n) => $n !== '-'));

                                        if (empty($pchNumbers)) {
                                            throw new \RuntimeException('No purchase invoice numbers found in this ledger narration.');
                                        }

                                        $invoiceIds = Invoice::query()
                                            ->where('document_type', 'purchase')
                                            ->whereIn('number', $pchNumbers)
                                            ->pluck('id');

                                        $payments = Payment::query()
                                            ->where('payable_type', Invoice::class)
                                            ->whereIn('payable_id', $invoiceIds)
                                            ->where('account_id', $ledger->account_id)
                                            ->whereDate('payment_date', $ledgerDate)
                                            ->where('type', 'outgoing')
                                            ->where('status', 'completed')
                                            ->get();
                                    }

                                    if ($payments->isEmpty()) {
                                        throw new \RuntimeException('No matching completed purchase payments found for this Ledger entry.');
                                    }

                                    $firstPo = Invoice::query()
                                        ->whereKey($payments->first()->payable_id)
                                        ->where('document_type', 'purchase')
                                        ->firstOrFail();

                                    if (!$firstPo->billable_id) {
                                        throw new \RuntimeException('Vendor not found for this purchase invoice.');
                                    }

                                    // Verify total matches Ledger amount
                                    $totalPaymentAmount = round((float) $payments->sum('amount'), 2);
                                    if (abs($totalPaymentAmount - (float) $ledger->amount) > 0.01) {
                                        throw new \RuntimeException('Payment details do not match this Ledger entry amount.');
                                    }

                                    // Create Payment Advice
                                    $advice = PaymentAdvice::create([
                                        'store_id' => $ledger->store_id,
                                        'vendor_id' => $firstPo->billable_id,
                                        'date' => $ledgerDate,
                                        'payment_advice_start_date' => $ledgerDate,
                                        'payment_advice_end_date' => $ledgerDate,
                                        'invoice_amount' => $totalPaymentAmount,
                                    ]);

                                    // Create items for each purchase invoice
                                    foreach ($payments as $payment) {
                                        $po = Invoice::query()
                                            ->whereKey($payment->payable_id)
                                            ->where('document_type', 'purchase')
                                            ->firstOrFail();

                                        $alreadyUsed = PaymentAdviceItem::query()
                                            ->where('purchase_order_id', $po->id)
                                            ->exists();

                                        if ($alreadyUsed) {
                                            throw new \RuntimeException("Purchase invoice {$po->number} already has a Payment Advice.");
                                        }

                                        PaymentAdviceItem::create([
                                            'payment_advice_id' => $advice->id,
                                            'purchase_order_id' => $po->id,
                                            'invoice_id' => $po->id,
                                            'invoice_no' => $po->place_of_supply ?? $po->vendor?->state ?? '',
                                            'po_date' => $po->document_date,
                                            'amount' => $payment->amount,
                                            'payment_doc_no' => $payment->reference_no ?? $ledger->reference ?? '',
                                        ]);
                                    }

                                    $ledger->update([
                                        'payment_advice_id' => $advice->id,
                                    ]);

                                    return $advice;
                                });

                                Notification::make()
                                    ->title('Payment Advice created successfully.')
                                    ->body('Advice Number: ' . $advice->payment_advice_number)
                                    ->success()
                                    ->send();

                            } catch (\Throwable $e) {
                                report($e);

                                Notification::make()
                                    ->title('Payment Advice creation failed.')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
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
