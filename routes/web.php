<?php

use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::search')->name('search');
Route::livewire('/articulos/{id}', 'pages::article')->name('article');
