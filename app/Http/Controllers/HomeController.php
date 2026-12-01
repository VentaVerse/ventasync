<?php

namespace App\Http\Controllers;

use App\Channels\ChannelRegistry;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index(Request $request, ChannelRegistry $registry)
    {
        $response = $registry->resolveRootRouteResponse($request);
        if ($response !== null) {
            return $response;
        }

        return redirect()->route('dashboard');
    }

    public function none(Request $request)
    {
        $landing = \App\Support\Landing::url($request->user());

        if ($landing !== null) {
            return redirect()->to($landing);
        }

        return response()->view('errors.nothing-to-open', [], 403);
    }
}
