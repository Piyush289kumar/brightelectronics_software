<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AttendanceReportResource\Pages;
use App\Filament\Resources\AttendanceReportResource\RelationManagers;
use App\Filament\Resources\Concerns\HasRoleBasedDataScope;
use App\Models\AttendanceReport;
use App\Models\Store;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class AttendanceReportResource extends BaseResource
{
    use HasRoleBasedDataScope;
    protected static ?string $model = AttendanceReport::class;

    protected static ?string $navigationLabel = 'Attendance Report';

    protected static ?string $pluralLabel = 'Attendance Reports';

    protected static ?string $modelLabel = 'Attendance Report';

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationGroup = 'HR & Payroll';

    protected static function permission(string $action): string
    {
        return "{$action}_attendance::report";
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([

                Forms\Components\Section::make('Employee Information')
                    ->schema([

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
                                        ? $user->multi_store_id
                                        : json_decode((string) $user->multi_store_id, true);

                                    return $query
                                        ->whereIn('id', is_array($storeIds) ? $storeIds : [])
                                        ->orderBy('name');
                                }
                            )
                            ->getOptionLabelFromRecordUsing(
                                fn(Store $record) => "{$record->name} ({$record->code})"
                            )
                            ->default(function () {
                                $multiStore = Auth::user()?->multi_store_id;
                                $storeIds = is_array($multiStore)
                                    ? $multiStore
                                    : json_decode((string) $multiStore, true);

                                return collect($storeIds)->first();
                            })
                            ->searchable(['name', 'code'])
                            ->preload()
                            ->live()
                            ->afterStateUpdated(fn(callable $set) => $set('user_id', null))
                            ->required(),

                        Forms\Components\Select::make('user_id')
                            ->label('Employee')
                            ->options(function (callable $get) {
                                $storeId = $get('store_id');

                                if (!$storeId) {
                                    return [];
                                }

                                return User::query()
                                    ->where(function (Builder $query) use ($storeId) {
                                        $query->whereJsonContains('multi_store_id', (int) $storeId)
                                            ->orWhereJsonContains('multi_store_id', (string) $storeId);
                                    })
                                    ->orderBy('name')
                                    ->get()
                                    ->mapWithKeys(fn(User $record) => [
                                        $record->id => "{$record->name} ({$record->user_code})",
                                    ])
                                    ->toArray();
                            })
                            ->getOptionLabelUsing(function ($value): ?string {
                                $user = User::find($value);

                                return $user ? "{$user->name} ({$user->user_code})" : null;
                            })
                            ->searchable()
                            ->live()
                            ->required(),

                        Forms\Components\DatePicker::make('from_date')
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, callable $set) {
                                if ($state) {
                                    $set('month', date('m', strtotime($state)));
                                    $set('year', date('Y', strtotime($state)));
                                }
                            }),

                        Forms\Components\DatePicker::make('to_date')
                            ->required(),

                        Forms\Components\Hidden::make('month'),

                        Forms\Components\Hidden::make('year'),

                    ])
                    ->columns(2),

                Forms\Components\Section::make('Attendance Summary')
                    ->schema([

                        Forms\Components\TextInput::make('working_days')
                            ->numeric()
                            ->default(0)
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                $workingDays = (int) $state;
                                $presentDays = (int) $get('present_count');

                                $set(
                                    'absent_count',
                                    max(0, $workingDays - $presentDays)
                                );
                            }),

                        Forms\Components\TextInput::make('present_count')
                            ->numeric()
                            ->default(0)
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                $workingDays = (int) $get('working_days');
                                $presentDays = (int) $state;

                                $set(
                                    'absent_count',
                                    max(0, $workingDays - $presentDays)
                                );
                            }),

                        Forms\Components\TextInput::make('absent_count')
                            ->numeric()
                            ->default(0)
                            ->readOnly()
                            ->dehydrated()
                            ->required(),

                        Forms\Components\TextInput::make('leave_count')
                            ->numeric()
                            ->hidden()
                            ->default(0),

                        Forms\Components\TextInput::make('half_day_count')
                            ->numeric()
                            ->hidden()
                            ->default(0),

                        Forms\Components\TextInput::make('late_punch_count')
                            ->numeric()
                            ->default(0),

                        Forms\Components\TextInput::make('overtime_hours')
                            ->numeric()
                            ->hidden()
                            ->step('0.5')
                            ->default(0),
                    ])
                    ->columns(4),

                Forms\Components\Section::make('Documents')
                    ->schema([

                        Forms\Components\FileUpload::make('pdf_file')
                            ->label('Attendance Report PDF')
                            ->disk('public')
                            ->directory('attendance-reports')
                            ->acceptedFileTypes([
                                'application/pdf',
                            ])
                            ->downloadable()
                            ->openable(),

                        Forms\Components\Select::make('status')
                            ->options([
                                'draft' => 'Draft',
                                'submitted' => 'Submitted',
                                'approved' => 'Approved',
                                'rejected' => 'Rejected',
                            ])
                            ->default('draft')
                            ->required(),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Remarks')
                    ->schema([
                        Forms\Components\Textarea::make('remarks')
                            ->rows(4)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
    public static function table(Table $table): Table
    {
        return $table
            ->columns([

                Tables\Columns\TextColumn::make('store.name')
                    ->label('Branch')->formatStateUsing(fn($state, $record) => $record->store ? "{$record->store->name} ({$record->store->code})" : '-')->searchable(['store.name', 'store.code'])->sortable()->toggleable(),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('Employee')
                    ->formatStateUsing(fn($state, $record) => $record->user ? "{$record->user->name} ({$record->user->user_code})" : '-')->searchable(['user.name', 'user.user_code'])->sortable()->toggleable(),

                Tables\Columns\TextColumn::make('month')
                    ->label('Month')
                    ->formatStateUsing(fn($state) => date('F', mktime(0, 0, 0, $state, 1))),

                Tables\Columns\TextColumn::make('year')
                    ->sortable(),

                Tables\Columns\TextColumn::make('working_days')
                    ->label('Working'),

                Tables\Columns\TextColumn::make('present_count')
                    ->label('Present')
                    ->badge()
                    ->color('success'),

                Tables\Columns\TextColumn::make('absent_count')
                    ->label('Absent')
                    ->badge()
                    ->color('danger'),

                Tables\Columns\TextColumn::make('leave_count')
                    ->label('Leave')
                    ->badge()
                    ->color('warning'),

                Tables\Columns\TextColumn::make('late_punch_count')
                    ->label('Late')
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('overtime_hours')
                    ->label('OT Hrs')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('pdf_file')
                    ->label('PDF')
                    ->icon(fn($state) => $state ? 'heroicon-o-document-arrow-down' : 'heroicon-o-x-mark')
                    ->formatStateUsing(fn($state) => $state ? 'Download PDF' : '-')
                    ->url(
                        fn($record) => $record->pdf_file
                            ? Storage::disk('public')->url($record->pdf_file)
                            : null,
                        shouldOpenInNewTab: true
                    )
                    ->color('primary'),

                Tables\Columns\BadgeColumn::make('status')
                    ->colors([
                        'gray' => 'draft',
                        'warning' => 'submitted',
                        'success' => 'approved',
                        'danger' => 'rejected',
                    ]),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(),
            ])
            ->defaultSort('year', 'desc')
            ->filters([

                Tables\Filters\Filter::make('month_year')
                    ->label('Month / Year')
                    ->form([

                        Forms\Components\Select::make('month')
                            ->label('Month')
                            ->options([
                                1 => 'January',
                                2 => 'February',
                                3 => 'March',
                                4 => 'April',
                                5 => 'May',
                                6 => 'June',
                                7 => 'July',
                                8 => 'August',
                                9 => 'September',
                                10 => 'October',
                                11 => 'November',
                                12 => 'December',
                            ])
                            ->default(now()->month),

                        Forms\Components\Select::make('year')
                            ->label('Year')
                            ->options(
                                collect(range(
                                    now()->year - 2,
                                    now()->year + 1
                                ))
                                    ->mapWithKeys(fn($year) => [
                                        $year => $year,
                                    ])
                                    ->toArray()
                            )
                            ->default(now()->year),

                    ])
                    ->query(function (Builder $query, array $data): Builder {

                        return $query
                            ->when(
                                $data['month'] ?? null,
                                fn(Builder $query, $month) =>
                                    $query->where('month', $month)
                            )
                            ->when(
                                $data['year'] ?? null,
                                fn(Builder $query, $year) =>
                                    $query->where('year', $year)
                            );
                    }),

                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'submitted' => 'Submitted',
                        'approved' => 'Approved',
                        'rejected' => 'Rejected',
                    ]),

                Tables\Filters\SelectFilter::make('store_id')
                    ->relationship('store', 'name'),

                Tables\Filters\SelectFilter::make('user_id')
                    ->relationship('user', 'name'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return static::applyRoleBasedDataScope(
            parent::getEloquentQuery(),
            Auth::user()
        );
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAttendanceReports::route('/'),
            'create' => Pages\CreateAttendanceReport::route('/create'),
            'edit' => Pages\EditAttendanceReport::route('/{record}/edit'),
        ];
    }
}
