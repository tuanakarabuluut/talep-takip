<?php

use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\ApprovalRuleController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DecisionController;
use App\Http\Controllers\DelegationController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserImportController;
use App\Http\Controllers\WorkRequestController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/giris', [AuthController::class, 'show'])->name('login');
    Route::post('/giris', [AuthController::class, 'login']);

    Route::controller(PasswordResetController::class)->name('password.')->group(function () {
        Route::get('/sifremi-unuttum', 'request')->name('request');
        Route::post('/sifremi-unuttum', 'email')->name('email')->middleware('throttle:6,1');
        Route::get('/sifre-belirle/{token}', 'edit')->name('reset');
        Route::post('/sifre-belirle', 'update')->name('store')->middleware('throttle:6,1');
    });
});

Route::middleware(['auth', EnsureUserIsActive::class])->group(function () {
    Route::post('/cikis', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('/sifre', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/sifre', [PasswordController::class, 'update'])->name('password.update');

    Route::controller(WorkRequestController::class)->prefix('talepler')->name('requests.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/yeni', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{workRequest}', 'show')->name('show')->whereNumber('workRequest');
    });

    Route::controller(DecisionController::class)->prefix('talepler/{workRequest}')->name('requests.')->group(function () {
        Route::post('/onayla', 'approve')->name('approve');
        Route::post('/reddet', 'reject')->name('reject');
        Route::post('/iptal', 'cancel')->name('cancel');
        Route::post('/tamamla', 'complete')->name('complete');
    });

    Route::get('/ekler/{attachment}', AttachmentController::class)->name('attachments.show');

    Route::controller(NotificationController::class)->prefix('bildirimler')->name('notifications.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'open')->name('open')->whereUuid('id');
        Route::post('/okundu', 'readAll')->name('readAll');
    });

    Route::controller(DelegationController::class)->middleware('can:delegate')->prefix('vekalet')->name('delegations.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::delete('/{delegation}', 'destroy')->name('destroy');
    });

    Route::controller(ApiTokenController::class)->prefix('api-anahtarlari')->name('tokens.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::delete('/{token}', 'destroy')->name('destroy');
    });

    Route::controller(BudgetController::class)->prefix('butce')->name('budgets.')->group(function () {
        Route::get('/', 'index')->name('index')->middleware('can:view-reports');
        Route::put('/', 'update')->name('update')->middleware('can:manage-users');
        Route::post('/kopyala', 'copyPrevious')->name('copy')->middleware('can:manage-users');
    });

    Route::middleware('can:manage-users')->group(function () {
        Route::controller(UserImportController::class)->prefix('kullanicilar/toplu')->group(function () {
            Route::get('/', 'create')->name('users.import');
            Route::post('/kontrol', 'preview')->name('users.import.preview');
            Route::post('/', 'store')->name('users.import.store');
        });
        // Sayfa yenilenirse önizleme adresi hata vermesin
        Route::get('/kullanicilar/toplu/kontrol', fn () => redirect()->route('users.import'));

        Route::controller(DepartmentController::class)->prefix('departmanlar')->name('departments.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{department}', 'update')->name('update');
            Route::delete('/{department}', 'destroy')->name('destroy');
        });

        Route::controller(HolidayController::class)->prefix('tatiller')->name('holidays.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('/sabit', 'storeFixed')->name('fixed');
            Route::delete('/{holiday}', 'destroy')->name('destroy');
        });
    });

    Route::controller(ApprovalRuleController::class)->middleware('can:manage-users')->prefix('onay-akislari')->name('rules.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/{rule}/yukari', 'moveUp')->name('up');
        Route::delete('/{rule}', 'destroy')->name('destroy');
    });

    Route::middleware('can:view-reports')->prefix('raporlar')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/csv', [ReportController::class, 'export'])->name('export');
    });

    Route::resource('kullanicilar', UserController::class)
        ->middleware('can:manage-users')
        ->parameters(['kullanicilar' => 'user'])
        ->names('users')
        ->except(['show', 'destroy']);
});
