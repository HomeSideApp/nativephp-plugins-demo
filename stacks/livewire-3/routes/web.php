<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Stacks\Livewire\UpdaterCard;

// The component renders `view()->file(...)`, so the stack only needs its layout
// registered for the full-page route below (Livewire's `#[Layout]` takes a
// view name, not a path).
View::addNamespace('stacks-livewire', __DIR__.'/../resources/views');

Route::get('/stacks/livewire-3', UpdaterCard::class)->name('stacks.livewire-3');
