<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sponsor;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SponsorsApiController extends Controller
{
    /**
     * Get a list of sponsors.
     *
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        // Fetch only the relevant fields: name, logo, url
        // $locale = $request->server('HTTPS_LOCALE') ?: 'ro';

        $team = Team::where('link', $request->link)->first();

        if (! $team) {
            return response()->json(['error' => 'Team not found'], 404);
        }
        $sponsors = Sponsor::where('team_id', $team->id)->select('id', 'name', 'image', 'url', 'type')->get();

        return response()->json($sponsors);
    }
}
