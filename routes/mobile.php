<?php

declare(strict_types=1);

use App\NativeComponents\Connectivity;
use App\NativeComponents\Updater;
use App\NativeComponents\Vision;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Native screens
|--------------------------------------------------------------------------
|
| Loaded by the NativePHP service provider. Each route maps a path to an EDGE
| `NativeComponent`: the component renders real SwiftUI / Compose UI, not a web
| view.
|
*/

Route::native('/', Updater::class)->name('updater');
Route::native('/updater', Updater::class);
Route::native('/connectivity', Connectivity::class)->name('connectivity');
Route::native('/vision', Vision::class)->name('vision');
