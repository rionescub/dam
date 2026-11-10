<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Diploma;
use App\Support\DiplomaPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class DiplomaApiController extends Controller
{
    /**
     * View all diplomas of the authenticated user within their team.
     *
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        $user = $request->user();

        $diplomas = Diploma::where('user_id', $user->id)->with('user', 'work', 'work.contest', 'work.details')
            ->get();

        return response()->json($diplomas);
    }

    /**
     * Download a specific diploma as a PDF, ensuring it belongs to the user's team.
     *
     * @param  int  $id
     * @return BinaryFileResponse|JsonResponse
     */
    public function download(Request $request, $id)
    {
        // Fetch the diploma and ensure it belongs to the user's team
        $diploma = Diploma::where('id', $id)
            ->with('user', 'work', 'contest', 'work.details')
            ->findOrFail($id);
        if ($diploma->user_id != $request->user()->id) {
            return response()->json(['message' => 'Unauthorized to download diploma'], Response::HTTP_FORBIDDEN);
        }

        return DiplomaPdf::download($diploma);
    }
}
