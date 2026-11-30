<?php

namespace App\Support\Media\Http;

use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaPath;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Routing\Controller;

/** The Media library page: the library mounted in manage mode. Every change goes through MediaController. */
class MediaPagesController extends Controller
{
    use AuthorizesRequests;

    /** A cached route list keeps this route after the flag is turned off, so it is read again here. */
    public function callAction($method, $parameters)
    {
        abort_unless((bool) config('media.routes.enabled'), 404);

        return parent::callAction($method, $parameters);
    }

    public function index(MediaLibrary $library): View
    {
        $this->authorize('media.view');

        $folder = config('media.unused_folder');
        $unused = is_string($folder) && $folder !== '' ? $library->unused(MediaPath::root().'/'.$folder) : null;

        return view('admin.media.index', ['unused' => $unused]);
    }
}
