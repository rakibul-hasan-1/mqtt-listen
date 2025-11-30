<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ListenerController;
use App\Http\Controllers\MqttController;

Route::get('/locations', [ListenerController::class, 'getLocations']);
Route::get('/locations/{deviceId}', [ListenerController::class, 'getDeviceLocation']);
Route::post('/search/nearby', [ListenerController::class, 'searchNearby']);

// MQTT Routes
Route::prefix('mqtt')->group(function () {
    Route::post('/publish', [MqttController::class, 'publish']);
    Route::post('/publish/location', [MqttController::class, 'publishLocation']);
    Route::get('/test', [MqttController::class, 'testConnection']);
});
