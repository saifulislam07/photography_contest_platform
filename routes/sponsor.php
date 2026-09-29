<?php

use App\Http\Controllers\SponsorAreaController;
use Illuminate\Support\Facades\Route;

/*
| Sponsor area — loaded from bootstrap/app.php with web, auth, verified and
| sponsor.area (prefix /sponsor, names sponsor.*).
*/

Route::get('/', [SponsorAreaController::class, 'dashboard'])->name('dashboard');
Route::get('report.pdf', [SponsorAreaController::class, 'pdf'])->middleware('throttle:20,1')->name('report.pdf');
