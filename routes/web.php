<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::inicio')->name('dashboard');
    Route::livewire('pases', 'pages::pases')->name('pases');
    Route::livewire('empleados', 'pages::empleados')->name('empleados');
    Route::livewire('terminales', 'pages::terminales')->name('terminales');
    Route::livewire('configuracion', 'pages::configuracion')->name('configuracion');
    Route::livewire('pantalla/{comedor}', 'pages::pantalla')->name('pantalla');
});

require __DIR__.'/settings.php';
