<?php

use App\Http\Controllers\Admin\DashboardController;
use Illuminate\Support\Facades\Route;

/*
| Admin routes — loaded from bootstrap/app.php with the `web` middleware,
| the `/admin` prefix and the `admin.` name prefix.
| Middleware: web, auth, verified, admin.area, two-factor.required.
*/

Route::get('/', DashboardController::class)->name('dashboard');
