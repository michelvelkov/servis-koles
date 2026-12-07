<?php

use App\Http\Controllers\EstimateController;
use App\Http\Controllers\OrderWorkflowController;
use App\Http\Controllers\PickupCalendarController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ServiceOrderController;
use App\Http\Controllers\SessionController;
use App\Models\ServiceOrder;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/nalogi');
Route::view('/prijava', 'auth.login')->middleware('guest')->name('login');
Route::post('/prijava', [SessionController::class, 'store'])->middleware(['guest', 'throttle:workshop-login']);
Route::post('/odjava', [SessionController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'can:viewAny,' . ServiceOrder::class])->prefix('nalogi')->name('orders.')->group(function () {
    Route::get('/', [ServiceOrderController::class, 'index'])->name('index');
    Route::get('/koledar', PickupCalendarController::class)->name('calendar');

    Route::middleware('can:intake,' . ServiceOrder::class)->group(function () {
        Route::get('/nov', [ServiceOrderController::class, 'create'])->name('create');
        Route::post('/', [ServiceOrderController::class, 'store'])->name('store');
        Route::get('/{order}/uredi', [ServiceOrderController::class, 'edit'])->name('edit');
        Route::patch('/{order}', [ServiceOrderController::class, 'update'])->name('update');
        Route::delete('/{order}', [ServiceOrderController::class, 'destroy'])->name('destroy');
        Route::post('/{order}/odlocitev', [OrderWorkflowController::class, 'decide'])->name('decide');
        Route::post('/{order}/izrocitev', [OrderWorkflowController::class, 'handOver'])->name('handover');
        Route::patch('/{order}/rok-prevzema', [OrderWorkflowController::class, 'reschedulePickup'])->name('reschedule-pickup');
        Route::patch('/{order}/serviser', [ServiceOrderController::class, 'assign'])->name('assign');
        Route::get('/{order}/potrdilo/{kind}', [ReceiptController::class, 'show'])
            ->whereIn('kind', ['sprejem', 'izrocitev'])->name('receipt');
    });

    Route::get('/{order}', [ServiceOrderController::class, 'show'])->name('show');

    Route::middleware('can:repair,' . ServiceOrder::class)->group(function () {
        Route::get('/{order}/ocena', [EstimateController::class, 'edit'])->name('estimate');
        Route::put('/{order}/ocena', [EstimateController::class, 'update'])->name('save-estimate');
        Route::post('/{order}/pripravljeno', [OrderWorkflowController::class, 'ready'])->name('ready');
        Route::post('/{order}/cakanje-na-del', [OrderWorkflowController::class, 'waitForPart'])->name('wait');
        Route::post('/{order}/nadaljuj', [OrderWorkflowController::class, 'resume'])->name('resume');
    });
});
