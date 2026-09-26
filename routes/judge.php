<?php

use App\Http\Controllers\Judge\DashboardController;
use Illuminate\Support\Facades\Route;

/*
| Judge routes — loaded from bootstrap/app.php with the `web`, `auth`,
| `verified`, `judge.area` and `two-factor.required` middleware,
| the `/judge` prefix and the `judge.` name prefix.
*/

Route::get('/', DashboardController::class)->name('dashboard');
