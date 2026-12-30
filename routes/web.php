<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::livewire('ipam', 'ipam::overview')->name('ipam.index');
    Route::livewire('ipam/blocks/{block}', 'ipam::block')->whereNumber('block')->name('ipam.blocks.show');
    Route::livewire('ipam/ranges/{range}', 'ipam::block')->whereNumber('range')->name('ipam.ranges.show');
    Route::livewire('ipam/sections', 'ipam::sections')->name('ipam.sections');
    Route::livewire('ipam/import', 'ipam::import')->name('ipam.import');
});
