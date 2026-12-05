<?php

namespace App\Http\Controllers\Shared;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    public function showPrivate(Request $request): StreamedResponse
    {
        $encoded = (string) $request->query('path', '');
        $path = base64_decode($encoded, true);
        abort_if(! $path || str_contains($path, '..'), 404);

        $disk = Storage::disk('private');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path);
    }
}
