<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/promotions/unsubscribe/{preference}', function (\App\Models\PromotionPreference $preference) {
    return view('promotions-unsubscribe', ['done' => false]);
})->middleware('signed')->name('promotions.unsubscribe');

Route::post('/promotions/unsubscribe/{preference}', function (\App\Models\PromotionPreference $preference) {
    $preference->update(['enabled' => false]);
    return view('promotions-unsubscribe', ['done' => true]);
})->middleware('signed');
