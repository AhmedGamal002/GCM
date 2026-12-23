<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Blade shell of the signed-in user's dashboard; its numbers come from GET /api/v1/dashboard. The driver's is his own
 * home (client's PH03 notes, 2026-12): the welcome card and today's trips — everything else of the dashboard is on his
 * Statistics page (Trips\DriverTripPageController::statistics).
 */
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        return view($request->user()->hasRole('driver') ? 'tenant.trips.driver.home' : 'dashboard');
    }
}
