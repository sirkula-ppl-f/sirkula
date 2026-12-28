<?php

namespace App\Http\Controllers;

use App\Models\Guide;
use Illuminate\View\View;

class PublicGuideController extends Controller
{
    public function index(): View
    {
        $guides = Guide::query()
            ->where('status', 'published')
            ->orderBy('placement')
            ->orderBy('title')
            ->get();

        foreach ($guides as $guide) {
            $guide->increment('view_count');
        }

        return view('guides.public', compact('guides'));
    }
}
