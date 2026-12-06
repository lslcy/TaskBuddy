<?php

use App\Http\Controllers\DeviceController;
use App\Http\Middleware\AuthenticateDispenserDevice;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/device')->name('device.')->middleware(AuthenticateDispenserDevice::class)
    ->controller(DeviceController::class)->group(function (): void {
        Route::get('/health', 'health')->name('health');
        Route::post('/heartbeat', 'heartbeat')->name('heartbeat');
        Route::post('/scan', 'scan')->name('scan');
        Route::post('/collection/cancel', 'cancelCollection')->name('collection.cancel');
    });
