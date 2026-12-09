<?php

namespace App\Http\Middleware;

use App\Analytics\Tracker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Counts real visitors for Admin → ভিজিটর পরিসংখ্যান. A tracking error never affects the page. */
class TrackVisits
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            if (Tracker::shouldTrack($request, $response) && ($token = Tracker::record($request, $response))) {
                $html = (string) $response->getContent();
                $pos = strripos($html, '</body>');
                if ($pos !== false) {
                    $response->setContent(substr($html, 0, $pos).Tracker::beaconScript($token).substr($html, $pos));
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $response;
    }
}
