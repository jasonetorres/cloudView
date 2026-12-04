<?php

declare(strict_types=1);

namespace Jasontorres\CloudView\Http\Controllers;

use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AssetController extends Controller
{
    public function show(string $path): BinaryFileResponse
    {
        $path = ltrim($path, '/');

        if ($path === '' || str_contains($path, "\0") || str_contains($path, '..')) {
            abort(404);
        }

        $root = realpath(dirname(__DIR__, 3).'/public');
        $full = $root === false ? false : realpath($root.DIRECTORY_SEPARATOR.$path);

        if ($root === false || $full === false || ! is_file($full) || ! str_starts_with($full, $root.DIRECTORY_SEPARATOR)) {
            abort(404);
        }

        $extension = strtolower(pathinfo($full, PATHINFO_EXTENSION));
        $mime = $this->mime($extension);

        if ($mime === null) {
            abort(404);
        }

        return response()->file($full, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function mime(string $extension): ?string
    {
        return match ($extension) {
            'js' => 'application/javascript; charset=UTF-8',
            'css' => 'text/css; charset=UTF-8',
            'map' => 'application/json; charset=UTF-8',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            default => null,
        };
    }
}
