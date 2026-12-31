<?php

namespace App\Http\Controllers\Telequill;

use App\Http\Controllers\Controller;
use App\Services\TelequillGluster;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GlusterController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(TelequillGluster::enabled(), 404);

        return view('telequill.gluster.index', [
            'gluster' => TelequillGluster::status($request->boolean('refresh')),
        ]);
    }
}
