<?php

namespace Modules\LegalDocument\Http\Controllers;

use Illuminate\Routing\Controller;

class LegalDocumentController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:nda_settings.view');
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('legaldocument::index');
    }
}
