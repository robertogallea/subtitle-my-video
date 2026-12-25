<?php

use App\Http\Controllers\VideoController;
use Illuminate\Support\Facades\Route;

Route::view('/privacy', 'privacy')->name('privacy');

Route::controller(VideoController::class)->group(function () {
    Route::get('/', 'create')->name('home');
    Route::post('/videos', 'store')->middleware('throttle:5,1')->name('videos.store');
    Route::post('/sample', 'sample')->middleware('throttle:5,1')->name('videos.sample');

    Route::prefix('/videos/{video}')->whereUuid('video')->name('videos.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->name('update');
        Route::delete('/', 'destroy')->name('destroy');
        Route::get('/status', 'status')->name('status');
        Route::post('/render', 'render')->middleware('throttle:20,1')->name('render');
        Route::get('/source', 'source')->name('source');
        Route::get('/output', 'output')->name('output');
        Route::get('/subtitles.srt', 'srt')->name('srt');
    });
});
