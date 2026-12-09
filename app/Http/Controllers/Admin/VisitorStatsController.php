<?php

namespace App\Http\Controllers\Admin;

use App\Analytics\GeoIp;
use App\Analytics\Report;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VisitorStatsController extends Controller
{
    public function index(Request $request): View
    {
        $r = new Report((string) $request->query('range', '30d'));

        return view('admin.visitors.index', [
            'r' => $r,
            'summary' => $r->summary(),
            'cmp' => Report::todayVsYesterday(),
            'online' => Report::online(),
            'trend' => $r->trend(),
            'hours' => $r->hours(),
            'countries' => $r->countries(),
            'sources' => $r->breakdown('source', 6),
            'engines' => $r->engines(),
            'referrers' => $r->referrers(),
            'browsers' => $r->breakdown('browser', 8),
            'os' => $r->breakdown('os', 8),
            'devices' => $r->breakdown('device', 3),
            'pages' => $r->topPages(),
            'landings' => $r->searchLandings(),
            'searches' => $r->siteSearches(),
            'recent' => Report::recent(),
            'geoip' => GeoIp::updatedAt(),
        ]);
    }

    /** Live panel refresh (every 15 s). */
    public function live(): JsonResponse
    {
        return response()->json(['online' => Report::online(), 'cmp' => Report::todayVsYesterday()]);
    }

    public function updateGeo(): RedirectResponse
    {
        $res = GeoIp::update();

        return back()->with($res['ok'] ? 'status' : 'error', $res['message']);
    }
}
