<?php

namespace App\Http\Controllers\Api;

use App\Models\Team;
use App\Models\Gallery;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Http\Controllers\Controller;

class GalleryApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $team = Team::where('link', $request->link)->first();

        if (!$team) {
            return response()->json(['error' => 'Team not found'], 404);
        }

        $galleryItems = Gallery::where('team_id', $team->id)
            ->get()
            ->map(function ($item) {
                return [
                    'title' => $item->title,
                    'year' => (int) $item->year,
                    'contestant' => $item->contestant,
                    'image' => $item->image,
                ];
            });

        // Works flagged "view on front" come from /api/works-front only, grouped
        // by their contest's year in dam-fe; adding them here showed them twice.
        $galleries = $galleryItems
            ->groupBy('year')
            ->map(function ($items, $year) {
                return [
                    'year' => (int) $year,
                    'galleries' => $items->values()->toArray(),
                ];
            })
            ->sortByDesc('year')
            ->values()
            ->toArray();

        return response()->json([
            'success' => true,
            'data' => $galleries,
        ]);
    }
}
