<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ComplainResource\Pages;
use App\Models\Complain;
use App\Models\Device;
use App\Models\LeadSource;
use App\Models\Service;
use App\Models\Store;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;
use App\Models\Unit;
use App\Models\Brand;

class ComplainResource extends BaseResource
{
    protected static ?string $model = Complain::class;
    protected static ?string $navigationIcon = 'heroicon-o-exclamation-circle';
    protected static ?string $navigationGroup = 'Complains & Jobs';
    protected static ?string $pluralLabel = 'Complains';
    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('General Information')
                ->schema([
                    Grid::make(4)->schema([

                        // Forms\Components\Select::make('store_id')
                        //     ->relationship(
                        //         name: 'store',
                        //         titleAttribute: 'code',
                        //         modifyQueryUsing: function (Builder $query) {
                        //             $user = Auth::user();
                        //             if (! $user) {
                        //                 return $query->whereRaw('1 = 0');
                        //             }
                        //             if ($user->hasAnyRole(['Administrator', 'Developer', 'admin'])) {
                        //                 return $query;
                        //             }
                        //             $storeIds = $user->multi_store_id ?? [];

                        //             return $query->whereIn('id', is_array($storeIds) ? $storeIds : []);
                        //         }
                        //     )
                        //     ->preload()
                        //     ->required()
                        //     ->label('Branch')
                        //     ->default(fn() => collect(Auth::user()?->multi_store_id ?? [])->first())
                        //     ->live()
                        //     ->afterStateUpdated(fn(callable $set) => $set('assigned_engineers', []))
                        //     ->dehydrated(true)
                        //     ->options(
                        //         fn() => Store::query()
                        //             ->get()
                        //             ->mapWithKeys(fn($store) => [
                        //                 $store->id => "{$store->name} ({$store->code})",
                        //             ])
                        //             ->toArray()
                        //     ),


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

                        Forms\Components\TextInput::make('complain_id')
                            ->label('Complain ID')
                            ->disabled() // Prevent editing
                            ->helperText('This ID will be generated automatically.') // ✅ Add info text
                            ->hint('Auto-generated.') // Optional visual hint under label
                            ->hintColor('info')
                            ->dehydrated(true),

                        Forms\Components\TextInput::make('name')
                            ->label('Customer Name')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('mobile')
                            ->label('Customer Phone Number')
                            ->rules(['required', 'min:10'])   // <--- add this
                            ->maxLength(20)
                            ->required(),
                    ]),
                    Grid::make(2)->schema([
                        Forms\Components\TextInput::make('customer_email')
                            ->label('Customer Email')
                            ->email()
                            ->maxLength(255),
                        // ✅ Google Map field + Open Map button
                        // Forms\Components\TextInput::make('google_map_location')
                        //     ->label('Google Map Location')
                        //     ->placeholder('Paste Google Maps URL here…')
                        //     ->maxLength(500)
                        //     // ✅ Live reactive
                        //     ->live()                    
                        //     // ✅ Required only for PKD & Visit
                        //     ->required(
                        //         fn(callable $get) =>
                        //         in_array($get('first_action_code'), ['PKD', 'Visit'])
                        //     )

                        //     ->columnSpan(1),


                        Forms\Components\TextInput::make('latitude')
                            ->extraAttributes([
                                'data-location-input' => 'latitude',
                                'readonly' => true,
                            ]),
                        Forms\Components\TextInput::make('longitude')
                            ->extraAttributes([
                                'data-location-input' => 'longitude',
                                'readonly' => true,
                            ]),

                        Forms\Components\TextInput::make('google_map_location')
                            ->label('Google Map Location')
                            ->live()
                            ->extraAttributes([
                                'data-location-input' => 'google_map_location',
                                'readonly' => true,
                            ])
                            ->afterStateUpdated(function ($state, callable $set, $livewire) {

                                if (blank($state)) {
                                    return;
                                }

                                $url = urldecode($state);

                                if (
                                    preg_match('/q=(-?\d+\.\d+),(-?\d+\.\d+)/', $url, $match)
                                    || preg_match('/ll=(-?\d+\.\d+),(-?\d+\.\d+)/', $url, $match)
                                    || preg_match('/@(-?\d+\.\d+),(-?\d+\.\d+)/', $url, $match)
                                ) {

                                    $lat = $match[1];
                                    $lng = $match[2];

                                    $set('latitude', $lat);
                                    $set('longitude', $lng);

                                    $livewire->dispatch('complain-map-updated', lat: $lat, lng: $lng);
                                }
                            })
                            ->required(
                                fn(callable $get) =>
                                    in_array($get('first_action_code'), ['PKD', 'Visit'])
                            )
                            ->suffixAction(
                                Forms\Components\Actions\Action::make('fetchLocation')
                                    ->label('Get Current Location')
                                    ->icon('heroicon-o-map-pin')
                                    ->tooltip('Get current location')
                                    ->requiresConfirmation()
                                    ->modalHeading('Update Customer Location?')
                                    ->modalDescription(
                                        'This will replace the saved location with your current GPS location.'
                                    )
                                    ->modalSubmitActionLabel('Update Location')
                                    ->action(function (Forms\Set $set) {
                                        // This action is handled through Filament.
                                        // GPS retrieval itself is performed by the browser.
                                    })
                                    ->alpineClickHandler(<<<'JS'
                                    if (!window.complainLocationEditingEnabled) {
                                        $tooltip('First unlock Location Editing using the map button.');
                                        return;
                                    }

                                    if (!navigator.geolocation) {
                                        new FilamentNotification()
                                            .title('Location Not Supported')
                                            .body('Your browser does not support GPS location.')
                                            .danger()
                                            .send();
                                        return;
                                    }

                                    navigator.geolocation.getCurrentPosition(
                                        (position) => {
                                            const lat = Number(position.coords.latitude.toFixed(7));
                                            const lng = Number(position.coords.longitude.toFixed(7));
                                            const url = `https://www.google.com/maps?q=${lat},${lng}`;

                                            $wire.set('data.latitude', lat);
                                            $wire.set('data.longitude', lng);
                                            $wire.set('data.google_map_location', url);

                                            window.dispatchEvent(
                                                new CustomEvent('complain-map-updated', {
                                                    detail: { lat, lng }
                                                })
                                            );

                                            new FilamentNotification()
                                                .title('Location Updated')
                                                .body('The GPS location has been updated.')
                                                .success()
                                                .send();
                                        },
                                        (error) => {
                                            new FilamentNotification()
                                                .title('Unable to Get Location')
                                                .body(error.message || 'Please check your location permissions.')
                                                .danger()
                                                .send();
                                        },
                                        {
                                            enableHighAccuracy: true,
                                            timeout: 15000,
                                            maximumAge: 0
                                        }
                                    );
                                JS)
                            ),

                        Forms\Components\ViewField::make('map_picker')
                            ->view('filament.components.map-picker')
                            ->columnSpanFull(),

                        Forms\Components\Textarea::make('address')
                            ->label('Customer Address')
                            ->rows(1)
                            ->columnSpanFull(),
                    ]),
                ])
                ->columns(1),
            Forms\Components\Section::make('Complaint Details')
                ->schema([

                    Forms\Components\Select::make('lead_source_id')
                        ->label('Lead Source')
                        ->relationship('leadSource', 'lead_name')
                        ->required()
                        ->reactive()
                        ->afterStateUpdated(function (callable $set) {
                            // reset dependent fields
                            $set('vendor_id', null);
                            $set('staff_id', null);
                        }),


                    Forms\Components\Select::make('vendor_id')
                        ->label('Vendor')
                        ->options(
                            \App\Models\Vendor::where('is_active', true)
                                ->pluck('name', 'id')
                                ->toArray()
                        )
                        ->searchable()
                        ->preload()
                        ->visible(function (callable $get) {
                            $leadSourceId = $get('lead_source_id');

                            if (!$leadSourceId)
                                return false;

                            return LeadSource::find($leadSourceId)?->lead_name === 'PARTNER CALL';
                        })
                        ->required(
                            fn(callable $get) =>
                                LeadSource::find($get('lead_source_id'))?->lead_name === 'PARTNER CALL'
                        ),

                    Forms\Components\Select::make('staff_id')
                        ->label('Staff')
                        ->options(
                            User::pluck('name', 'id')->toArray()
                        )
                        ->searchable()
                        ->preload()
                        ->visible(function (callable $get) {
                            $leadSourceId = $get('lead_source_id');

                            if (!$leadSourceId)
                                return false;

                            return LeadSource::find($leadSourceId)?->lead_name === 'STAFF CALL';
                        })
                        ->required(
                            fn(callable $get) =>
                                LeadSource::find($get('lead_source_id'))?->lead_name === 'STAFF CALL'
                        ),



                    Forms\Components\Select::make('product_id')
                        ->label('Devices')
                        ->multiple()
                        ->options(
                            Device::all()->mapWithKeys(
                                fn($p) => [$p->id => $p->name]
                            )
                        )->searchable()
                        ->preload()
                        ->required(),


                    Forms\Components\MultiSelect::make('service_type')
                        ->label('Service Type')
                        ->options(
                            fn() =>
                                cache()->remember(
                                    'active_services',
                                    60,
                                    fn() =>
                                        Service::where('is_active', true)
                                            ->orderBy('service_type')
                                            ->pluck('service_type', 'service_type')
                                            ->toArray()
                                )
                        )
                        ->required(),

                    Forms\Components\Select::make('unit_id')
                        ->label('Unit')
                        ->relationship(
                            name: 'unit',
                            titleAttribute: 'name',
                            modifyQueryUsing: fn($query) => $query->orderBy('name')
                        )
                        ->getOptionLabelFromRecordUsing(
                            fn($record) => "{$record->name} ({$record->symbol})"
                        )
                        ->searchable(['name', 'symbol'])
                        ->preload()
                        ->required(),

                    Forms\Components\Select::make('brand_id')
                        ->label('Brand')
                        ->relationship(
                            name: 'brand',
                            titleAttribute: 'name',
                            modifyQueryUsing: fn($query) => $query
                                ->where('is_active', true)
                                ->orderBy('name')
                        )
                        ->searchable()
                        ->preload()
                        ->required(),

                    Forms\Components\Select::make('first_action_code')
                        ->label('First Action Code')
                        ->options([
                            'NEW' => 'NEW',
                            'PKD' => 'Picked (PKD)',
                            'Visit' => 'Visit',
                            'RSD' => 'Reschedule Visit (RSD)',
                            'CNC' => 'Call Not Connected (CNC)',
                            'Job Cancel' => 'Job Cancel',
                        ])
                        ->default('NEW')
                        ->required()
                        ->reactive(),
                    Forms\Components\DateTimePicker::make('rsd_time')
                        ->label('Reschedule Date & Time')
                        ->visible(fn($get) => $get('first_action_code') === 'RSD'),
                    Forms\Components\Textarea::make('cancel_reason')
                        ->label('Cancel Reason')
                        ->visible(fn($get) => $get('first_action_code') === 'Job Cancel'),
                    Forms\Components\TextInput::make('estimate_repair_amount')
                        ->label('Estimate Repair Amount (₹)')
                        ->numeric()
                        ->minValue(0)
                        ->step(0.01),
                    Forms\Components\TextInput::make('estimate_new_amount')
                        ->label('Estimate New Amount (₹)')
                        ->numeric()
                        ->minValue(0)
                        ->step(0.01),
                    Forms\Components\Select::make('assigned_by')
                        ->label('Assigned By')
                        ->relationship('assigner', 'name')
                        ->default(fn() => Auth::id())
                        ->dehydrated()
                        ->disabled(fn() => !auth()->user()->hasAnyRole(['Administrator', 'Store Manager', 'Team Lead'])),

                    // Forms\Components\Select::make('assigned_engineers')
                    //     ->label('Assigned Engineers')
                    //     ->options(
                    //         User::role(['Engineer', 'Machine Men'])
                    //             ->pluck('name', 'id')
                    //             ->toArray()
                    //     )
                    //     ->multiple()

                    //     // Auto-select ONLY Engineer / Machine Men
                    //     ->default(function () {
                    //         $user = Auth::user();

                    //         return $user?->hasAnyRole(['Engineer', 'Machine Men'])
                    //             ? [$user->id]
                    //             : [];
                    //     })

                    //     // Engineer/Machine Men cannot change assignment.
                    //     // Admin/Manager/Team Leader can select manually.
                    //     ->disabled(function () {
                    //         return Auth::user()?->hasAnyRole(['Engineer', 'Machine Men']);
                    //     })

                    //     // Important: disabled fields must still be saved
                    //     ->dehydrated(true)

                    //     ->dehydrateStateUsing(function ($state) {
                    //         return collect($state ?? [])
                    //             ->map(fn($id) => (int) $id)
                    //             ->values()
                    //             ->toArray();
                    //     })


                    Forms\Components\Select::make('assigned_engineers')
                        ->label('Assigned Engineers')
                        ->options(function (callable $get) {
                            $storeId = $get('store_id');

                            if (!$storeId) {
                                return [];
                            }

                            return User::role(['Engineer', 'Machine Men'])
                                ->where(function ($query) use ($storeId) {
                                    $query->whereJsonContains('multi_store_id', (int) $storeId)
                                        ->orWhereJsonContains('multi_store_id', (string) $storeId);
                                })
                                ->pluck('name', 'id')
                                ->toArray();
                        })
                        ->multiple()
                        ->searchable()
                        ->default(function () {
                            $user = Auth::user();

                            return $user?->hasAnyRole(['Engineer', 'Machine Men'])
                                ? [$user->id]
                                : [];
                        })
                        ->disabled(fn() => Auth::user()?->hasAnyRole(['Engineer', 'Machine Men']))
                        ->dehydrated(true)
                        ->dehydrateStateUsing(
                            fn($state) => collect($state ?? [])
                                ->map(fn($id) => (int) $id)
                                ->values()
                                ->toArray()
                        ),
                ])
                ->columns(5),
        ]);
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
                            ? "{$record->store->name} ({$record->store->code})"
                            : '-'
                    )
                    ->searchable(['store.name', 'store.code'])
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('complain_id')->label('Complain ID')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('name')->label('Customer Name')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('mobile')->label('Phone')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('unit.name')
                    ->label('Unit')
                    ->formatStateUsing(
                        fn($state, $record) =>
                            $record->unit
                            ? "{$record->unit->name} ({$record->unit->symbol})"
                            : '-'
                    )
                    ->searchable()
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('brand.name')
                    ->label('Brand')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('first_action_code')->label('Action Code')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('assigned_engineers')
                    ->label('Assigned Engineers')
                    ->state(function ($record) {
                        if (empty($record->assigned_engineers)) {
                            return '—';
                        }

                        return User::whereIn('id', $record->assigned_engineers)
                            ->pluck('name')
                            ->implode(', ');
                    })
                    ->wrap()
                    ->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('created_at')->label('Created At')->dateTime()->sortable()->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('first_action_code')
                    ->options([
                        'NEW' => 'NEW',
                        'PKD' => 'Picked (PKD)',
                        'Visit' => 'Visit',
                        'RSD' => 'Reschedule Visit (RSD)',
                        'CNC' => 'Call Not Connected (CNC)',
                        'Job Cancel' => 'Job Cancel',
                    ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('directions')
                        ->label('Directions')
                        ->icon('heroicon-o-map')
                        ->color('info')
                        ->visible(fn($record) => $record->latitude && $record->longitude)
                        ->url(
                            fn($record) =>
                                "https://www.google.com/maps/dir/?api=1&destination={$record->latitude},{$record->longitude}&travelmode=driving"
                        )
                        ->openUrlInNewTab(),

                    Tables\Actions\ViewAction::make(),
                    // ✅ Open Google Map Button
                    Tables\Actions\Action::make('open_map')
                        ->label('Open Map')
                        ->icon('heroicon-o-map')
                        ->color('success')
                        ->visible(fn($record) => filled($record->google_map_location))
                        ->url(
                            fn($record) =>
                                str_starts_with($record->google_map_location, 'http')
                                ? $record->google_map_location
                                : 'https://' . $record->google_map_location
                        )
                        ->openUrlInNewTab(),

                    Tables\Actions\Action::make('call')
                        ->label('Call')
                        ->icon('heroicon-o-phone')
                        ->color('success')
                        ->visible(fn($record) => filled($record->mobile))
                        ->url(fn($record) => 'tel:' . preg_replace('/\D/', '', $record->mobile))
                        ->openUrlInNewTab(false),

                    Tables\Actions\Action::make('whatsapp')
                        ->label('WhatsApp')
                        ->icon('heroicon-o-chat-bubble-left-right')
                        ->color('success')
                        ->visible(fn($record) => filled($record->mobile))
                        ->url(function ($record) {
                            $mobile = preg_replace('/\D/', '', $record->mobile);

                            // India
                            if (strlen($mobile) === 10) {
                                $mobile = '91' . $mobile;
                            }

                            return "https://wa.me/{$mobile}";
                        })
                        ->openUrlInNewTab(),
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make(),
                ])->dropdown()->tooltip('Actions')
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make(),
                ExportBulkAction::make(),
            ]);
    }
    public static function getRelations(): array
    {
        return [];
    }
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListComplains::route('/'),
            'create' => Pages\CreateComplain::route('/create'),
            'edit' => Pages\EditComplain::route('/{record}/edit'),
        ];
    }
    // public static function getEloquentQuery(): Builder
    // {
    //     $query = parent::getEloquentQuery()
    //         ->where('first_action_code', '!=', 'PKD');

    //     $user = Auth::user();

    //     // Administrator / Developer -> All branches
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

    //     // Manager / Store Manager / Team Leader -> Only own store
    //     if (
    //         $user &&
    //         $user->hasAnyRole([
    //             'Manager',
    //             'Store Manager',
    //             'Team Leader',
    //             'Team Lead',
    //         ])
    //     ) {
    //         return $query->where('store_id', $user->store_id);
    //     }

    //     // Engineer / Machine Men -> Only assigned complaints
    //     return $query->whereJsonContains('assigned_engineers', $user->id);
    // }
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->where('first_action_code', '!=', 'PKD');

        $user = Auth::user();

        if (!$user) {
            return $query->whereRaw('1 = 0');
        }

        // Admin roles: all complaints
        if (
            $user->hasAnyRole([
                'Administrator',
                'Developer',
                'admin',
            ])
        ) {
            return $query;
        }

        // IMPORTANT: Use ONLY multi_store_id
        $storeIds = $user->multi_store_id ?? [];

        if (!is_array($storeIds) || empty($storeIds)) {
            return $query->whereRaw('1 = 0');
        }

        $storeIds = array_map('intval', $storeIds);

        // Manager / Store Manager / Team Leader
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

        // Engineer / Machine Men
        if ($user->hasAnyRole(['Engineer', 'Machine Men'])) {

            return $query
                ->whereIn('store_id', $storeIds)
                ->whereJsonContains(
                    'assigned_engineers',
                    (int) $user->id
                );
        }

        // Other roles: no access
        return $query->whereRaw('1 = 0');
    }
}
