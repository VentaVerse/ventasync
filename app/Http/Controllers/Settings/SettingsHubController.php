<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Navigation;
use Illuminate\Contracts\View\View;

class SettingsHubController extends Controller
{
    public function index(): View
    {
        if (! Navigation::allows('settings.general')) {
            return view('settings.landing');
        }

        return view('settings.edit', ['setting' => Setting::singleton(), 'activeTab' => 'general', 'landing' => true]);
    }
}
