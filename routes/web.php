<?php

use App\Http\Controllers\AgentSalesController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ModuleAccessController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QrnoUpgradeController;
use App\Http\Controllers\SalesMonitoringController;
use App\Http\Controllers\SalesTransmittalController;
use App\Http\Controllers\TripUpgradeController;
use App\Http\Controllers\UserAccountController;
use App\Http\Controllers\WeeklyDepositController;
use App\Http\Controllers\AboutController;
use App\Http\Controllers\DeveloperMaintenanceController;
use App\Http\Controllers\TripFilesImportController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

// Unrestricted Authenticated Routes
Route::middleware(['auth'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Profile photo (private storage, served only to logged-in users)
    Route::get('/avatar/{user}', [AvatarController::class, 'show'])
        ->whereNumber('user')
        ->name('avatar.show');
    Route::post('/profile/avatar', [AvatarController::class, 'store'])->name('avatar.store');
    Route::delete('/profile/avatar', [AvatarController::class, 'destroy'])->name('avatar.destroy');
});

// Protected Authenticated Routes
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/about', [AboutController::class, 'index'])->name('about');

    // Main Dashboard (Keep without module middleware so users can log in safely)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/cancelled', [DashboardController::class, 'cancelledTrips'])->name('dashboard.cancelled');

    // Agent Sales
    Route::get('/agent-sales', [AgentSalesController::class, 'index'])
        ->middleware('module:agent-sales,view')
        ->name('agent-sales.dashboard');

    // Audit Logs
    Route::prefix('logs')->name('logs.')->group(function () {
        Route::get('audit', [AuditLogController::class, 'index'])
            ->middleware('module:audit-logs,view')
            ->name('audit');

        Route::get('audit/export', [AuditLogController::class, 'export'])
            ->middleware('module:audit-logs,view')
            ->name('audit.export');
    });

    // User Accounts
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [UserAccountController::class, 'index'])
            ->middleware('module:users,view')
            ->name('index');

        Route::post('/', [UserAccountController::class, 'store'])
            ->middleware('module:users,create')
            ->name('store');

        Route::put('/{user}', [UserAccountController::class, 'update'])
            ->middleware('module:users,edit')
            ->name('update');

        Route::post('/{user}/reset-password', [UserAccountController::class, 'resetPassword'])
            ->middleware('module:users,edit')
            ->name('reset-password');

        Route::delete('/{user}', [UserAccountController::class, 'destroy'])
            ->middleware('module:users,delete')
            ->name('destroy');

        Route::patch('/{user}/status', [UserAccountController::class, 'toggleStatus'])
            ->middleware('module:users,edit')
            ->name('status');
    });

    // Module Access Management
    Route::prefix('module-access')->name('module-access.')->group(function () {
        Route::get('/', [ModuleAccessController::class, 'index'])
            ->middleware('module:module-access,view')
            ->name('index');

        Route::put('/', [ModuleAccessController::class, 'update'])
            ->middleware('module:module-access,edit')
            ->name('update');
    });

    // Sales Monitoring
    Route::prefix('sales-monitoring')->name('sales-monitoring.')->group(function () {
        Route::get('/', [SalesMonitoringController::class, 'index'])
            ->middleware('module:sales-monitoring,view')
            ->name('index');

        Route::get('/details', [SalesMonitoringController::class, 'details'])
            ->middleware('module:sales-monitoring,view')
            ->name('details');

        Route::post('/post', [SalesMonitoringController::class, 'post'])
            ->middleware('module:sales-monitoring,create')
            ->name('post');

        Route::post('/receive', [SalesMonitoringController::class, 'receive'])
            ->middleware('module:sales-monitoring,edit')
            ->name('receive');

        Route::get('/file/{file}', [SalesMonitoringController::class, 'file'])
            ->whereNumber('file')
            ->middleware('module:sales-monitoring,view')
            ->name('file');
    });

    // Sales Transmittal
    Route::prefix('sales-transmittal')->name('sales-transmittal.')->group(function () {
        Route::get('/', [SalesTransmittalController::class, 'index'])
            ->middleware('module:sales-transmittal,view')
            ->name('index');

        Route::post('/', [SalesTransmittalController::class, 'store'])
            ->middleware('module:sales-transmittal,create')
            ->name('store');

        Route::post('/{id}/receive', [SalesTransmittalController::class, 'receive'])
            ->whereNumber('id')
            ->middleware('module:sales-transmittal,edit')
            ->name('receive');

        Route::get('/file/{file}', [SalesTransmittalController::class, 'file'])
            ->whereNumber('file')
            ->middleware('module:sales-transmittal,view')
            ->name('file');
    });

    // Weekly Deposit
    Route::prefix('weekly-deposit')->name('weekly-deposit.')->group(function () {
        Route::get('/', [WeeklyDepositController::class, 'index'])
            ->name('index')->middleware('module:week-deposit,view');

        Route::get('/trips', [WeeklyDepositController::class, 'trips'])
            ->name('trips')->middleware('module:week-deposit,create');

        Route::post('/', [WeeklyDepositController::class, 'store'])
            ->name('store')->middleware('module:week-deposit,create');

        // keep these AFTER /trips
        Route::get('/{id}', [WeeklyDepositController::class, 'show'])
            ->whereNumber('id')->name('show')->middleware('module:week-deposit,view');

        Route::get('/{id}/file/{name}', [WeeklyDepositController::class, 'file'])
            ->whereNumber('id')->name('file')->middleware('module:week-deposit,view');

        // Accounting attachments (added for the "Mark as Closed" popup)
        Route::get('/{id}/accounting-file/{name}', [WeeklyDepositController::class, 'accountingFile'])
            ->whereNumber('id')->name('accounting-file')->middleware('module:week-deposit,view');

        // "Mark as Closed" (the controller also checks for Accounting / Treasury)
        Route::post('/{id}/close', [WeeklyDepositController::class, 'close'])
            ->whereNumber('id')->name('close')->middleware('module:week-deposit,edit');
    });

    // Booking (passengers, vehicle, one way / round trip)
    Route::prefix('booking')->name('booking.')->group(function () {
        Route::get('/', [BookingController::class, 'index'])->middleware('module:booking,view')->name('index');
        Route::get('/departures', [BookingController::class, 'departures'])->middleware('module:booking,view')->name('departures');
        Route::get('/passenger-types', [BookingController::class, 'types'])->middleware('module:booking,view')->name('types');
        Route::get('/models', [BookingController::class, 'models'])->middleware('module:booking,view')->name('models');
        Route::get('/vehicle-info', [BookingController::class, 'vehicle'])->middleware('module:booking,view')->name('vehicle');
        Route::get('/file/{name}', [BookingController::class, 'file'])->middleware('module:booking,view')->name('file');

        Route::post('/quote', [BookingController::class, 'quote'])->middleware('module:booking,create')->name('quote');
        Route::post('/', [BookingController::class, 'store'])->middleware('module:booking,create')->name('store');
    });

    // Booking Upgrade
    Route::prefix('booking-upgrade')->name('booking-upgrade.')->group(function () {
        // 1. Upgrade via Trip
        Route::prefix('trip')->name('trip.')->group(function () {
            Route::get('/', [TripUpgradeController::class, 'index'])
                ->middleware('module:upgrade-trip,view')
                ->name('index');

            Route::get('/departures', [TripUpgradeController::class, 'departures'])
                ->middleware('module:upgrade-trip,view')
                ->name('departures');

            Route::post('/', [TripUpgradeController::class, 'store'])
                ->middleware('module:upgrade-trip,create')
                ->name('store');
        });

        // 2. Upgrade via QRNo
        Route::prefix('qrno')->name('qrno.')->group(function () {
            Route::get('/', [QrnoUpgradeController::class, 'index'])
                ->middleware('module:upgrade-qrno,view')
                ->name('index');

            Route::post('/', [QrnoUpgradeController::class, 'store'])
                ->middleware('module:upgrade-qrno,create')
                ->name('store');
        });
    });

    // Developer's Maintenance (restricted in the controller to config('iwats.developer_type_ids'), default admin only)
    Route::prefix('developer-maintenance')->name('developer.')->group(function () {
        // 1. Import Trip Sales (Excel -> OICTripSales)
        Route::prefix('trip-sales')->name('trip-sales.')->group(function () {
            Route::get('/', [DeveloperMaintenanceController::class, 'index'])->name('index');
            Route::post('/upload', [DeveloperMaintenanceController::class, 'upload'])->name('upload');
            Route::post('/save', [DeveloperMaintenanceController::class, 'save'])->name('save');
            Route::post('/cancel', [DeveloperMaintenanceController::class, 'cancel'])->name('cancel');
        });

        // 2. Import Trip Sales Files (Excel list + files -> OICTripSalesFiles)
        Route::prefix('trip-files')->name('trip-files.')->group(function () {
            Route::get('/', [TripFilesImportController::class, 'index'])->name('index');
            Route::post('/upload', [TripFilesImportController::class, 'upload'])->name('upload');
            Route::post('/save', [TripFilesImportController::class, 'save'])->name('save');
            Route::post('/cancel', [TripFilesImportController::class, 'cancel'])->name('cancel');
        });
    });

});

require __DIR__.'/auth.php';