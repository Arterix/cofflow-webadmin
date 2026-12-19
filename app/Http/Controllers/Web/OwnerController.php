<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Admin\DashboardController;
use App\Http\Controllers\Web\Admin\ReportController;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Portal owner (read-only). Memakai tampilan dashboard dan laporan yang sama
 * persis dengan admin; sidebar otomatis hanya menampilkan Dashboard dan Laporan.
 */
class OwnerController extends Controller
{
    public function dashboard(Request $request): View
    {
        return app(DashboardController::class)->index($request);
    }

    public function report(Request $request): View
    {
        return app(ReportController::class)->index($request);
    }
}
