<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::livewire('ipam', 'ipam::overview')->name('ipam.index');
});
