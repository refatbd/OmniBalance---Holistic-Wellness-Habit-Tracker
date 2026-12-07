<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstallerAuthorized
{
    public function handle(Request $request, Closure $next): Response
    {
        if ((bool) $request->session()->get('installer_authorized', false) === true) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => 'Installer authorization required. Verify the setup token from storage/app/private/installer-token first.',
            ], 403);
        }

        return redirect()
            ->route('installer.index')
            ->with('error', 'Enter the server-generated setup access code from storage/app/private/installer-token before continuing.');
    }
}
