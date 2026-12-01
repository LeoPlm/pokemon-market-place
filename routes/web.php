<?php

use App\Models\Listing;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

// Vendre une carte : email vérifié (RG-01) et droit de publier (ListingPolicy::create : RG-02)
Volt::route('annonces/creer', 'listings.create')
    ->middleware(['auth', 'verified', 'can:create,'.Listing::class])
    ->name('listings.create');

require __DIR__.'/auth.php';
