<?php

namespace App\Providers;

use App\Models\Complain;
use App\Models\JobCard;
use App\Observers\ComplainObserver;
use App\Observers\JobCardObserver;
use Illuminate\Support\ServiceProvider;
use App\Models\User;
use App\Models\StoreInventory;
use App\Models\Inventory;
use App\Observers\StoreInventoryObserver;
use App\Observers\InventoryObserver;
use TomatoPHP\FilamentDocs\Facades\FilamentDocs;
use Filament\Tables\Columns\TextColumn;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Infolists\Infolist;
use Filament\Tables\Table;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        StoreInventory::observe(StoreInventoryObserver::class);
        Inventory::observe(InventoryObserver::class);
        Complain::observe(ComplainObserver::class);
        JobCard::observe(JobCardObserver::class);


        // Global Table date/datetime display format
        Table::$defaultDateDisplayFormat = 'd-m-y';
        Table::$defaultDateTimeDisplayFormat = 'd-m-y h:i A';

        // Global Infolist date/datetime display format
        Infolist::$defaultDateDisplayFormat = 'd-m-y';
        Infolist::$defaultDateTimeDisplayFormat = 'd-m-y h:i A';

        // Global Form DatePicker format (DB remains Y-m-d)
        DatePicker::configureUsing(function (DatePicker $component): void {
            $component
                ->displayFormat('d-m-y')
                ->native(false);
        });

        // Global Form DateTimePicker format
        DateTimePicker::configureUsing(function (DateTimePicker $component): void {
            $component
                ->displayFormat('d-m-y h:i A')
                ->native(false);
        });


        //FilamentDocs::header('filament.header');
        // FilamentDocs::footer('filament.footer');        
    }
}
