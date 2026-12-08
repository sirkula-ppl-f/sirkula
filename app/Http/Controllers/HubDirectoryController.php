<?php

namespace App\Http\Controllers;

use App\Models\Hub;
use Illuminate\View\View;

class HubDirectoryController extends Controller
{
    public function index(): View
    {
        $hubs = Hub::query()
            ->select([
                'id',
                'name',
                'type',
                'region_id',
                'public_address',
            ])
            ->active()
            ->with('region:id,name')
            ->orderBy('name')
            ->paginate(12);

        return view('hubs.index', compact('hubs'));
    }
}
