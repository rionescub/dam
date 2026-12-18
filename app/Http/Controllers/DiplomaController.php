<?php

namespace App\Http\Controllers;

use App\Models\Diploma;
use App\Support\DiplomaPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DiplomaController extends Controller
{
    /**
     * Handle the download of a diploma PDF.
     *
     * @return StreamedResponse|Response
     */
    public function download(Request $request, Diploma $diploma)
    {
        // Organizers of the diploma's team only (DiplomaPolicy); participants
        // download their own from the API
        Gate::authorize('view', $diploma);

        // Eager load necessary relationships
        $diploma->load('user', 'work', 'contest', 'work.details');

        return DiplomaPdf::download($diploma);
    }
}
