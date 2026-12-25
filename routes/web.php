<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::feed')->name('home');
Route::livewire('/feeds/{feed}', 'pages::feed')->name('feeds.show');
Route::livewire('/settings', 'pages::settings')->name('settings');
