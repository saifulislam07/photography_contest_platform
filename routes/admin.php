<?php

use App\Http\Controllers\Admin\DashboardController;
use Illuminate\Support\Facades\Route;

/*
| Admin routes — loaded from bootstrap/app.php with the `web` middleware,
| the `/admin` prefix and the `admin.` name prefix.
| Phase 2 adds the `auth` and `admin.area` middleware to this group.
*/

Route::get('/', DashboardController::class)->name('dashboard');
