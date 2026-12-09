<?php

namespace App\Http\Controllers;

use App\Analytics\Tracker;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Time-on-page / "online now" beacon from the visitor tracker. */
class VisitorPingController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $t = (string) $request->input('t');
        if (preg_match('/^[A-Za-z0-9]{16}$/', $t)) {
            rescue(fn () => Tracker::ping($t), null, false);
        }

        return response()->noContent();
    }
}
