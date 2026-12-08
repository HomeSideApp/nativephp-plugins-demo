<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

View::addNamespace('stacks-inertia-react', __DIR__.'/../resources/views');

Route::get('/stacks/inertia-react', static fn () => view('stacks-inertia-react::updater'))
    ->name('stacks.inertia-react');
