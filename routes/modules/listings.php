<?php

use App\Http\Controllers\ListingController;
use App\Http\Controllers\ListingPhotoController;
use Illuminate\Support\Facades\Route;

// Fallback publik untuk foto listing saat symlink public/storage tidak tersedia.
Route::get('/storage/listings/{filename}', ListingPhotoController::class)
    ->where('filename', '[A-Za-z0-9._-]+')
    ->name('listings.photo');

Route::middleware(['auth', 'active', 'role:WARGA'])->group(function () {

    Route::get('/listings', [ListingController::class, 'index'])->name('listings.index');
    Route::get('/listings/{listing}/edit', [ListingController::class, 'edit'])->name('listings.edit');
    Route::get('/listings/harga-acuan', [ListingController::class, 'hargaAcuan'])->middleware('throttle:60,1')->name('listings.reference-price');
    Route::put('/listings/{listing}', [ListingController::class, 'update'])->middleware('throttle:listing-upload')->name('listings.update');
    Route::patch('/listings/{listing}/archive', [ListingController::class, 'archive'])->name('listings.archive');
    Route::patch('/listings/{listing}/submit', [ListingController::class, 'ajukan'])->name('listings.submit');
    Route::get('/listings/create', [ListingController::class, 'create'])->name('listings.create');
    Route::post('/listings', [ListingController::class, 'store'])->middleware('throttle:listing-upload')->name('listings.store');
});
