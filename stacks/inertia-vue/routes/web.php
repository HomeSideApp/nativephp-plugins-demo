<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

View::addNamespace('stacks-inertia-vue', __DIR__.'/../resources/views');

Route::get('/stacks/inertia-vue', static fn () => view('stacks-inertia-vue::updater'))
    ->name('stacks.inertia-vue');
