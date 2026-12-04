<?php

declare(strict_types=1);

namespace Jasontorres\CloudView;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class Cloudview
{
    public static function isEnabled(): bool
    {
        $enabled = config('cloudview.enabled');

        if ($enabled === null || $enabled === '') {
            return app()->environment('local');
        }

        return filter_var($enabled, FILTER_VALIDATE_BOOLEAN);
    }

    public static function allows(?Authenticatable $user): bool
    {
        if (app()->environment('local') && ! config('cloudview.authorize_in_local', false)) {
            return true;
        }

        if (! Gate::has('viewCloudview')) {
            return false;
        }

        return Gate::forUser($user)->allows('viewCloudview');
    }

    public static function allowsRequest(Request $request): bool
    {
        return self::allows($request->user());
    }
}
