<?php

namespace App\Http\Controllers;

use App\Models\Guide;

class PublicGuideController extends Controller
{
    public function index()
    {
        $guides = Guide::published()
            ->orderBy('title')
            ->get();

        return view('guides.index', compact('guides'));
    }
}
