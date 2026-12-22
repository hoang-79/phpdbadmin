<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zugriff nur aus den Netzen in `phpdbadmin.access.allowed_ips`; leer: von überall. Steht vor Sitzung und Anmeldung.
 */
class RestrictToAllowedNetworks
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $allowed */
        $allowed = config('phpdbadmin.access.allowed_ips', []);

        abort_if($allowed !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowed), 403);

        return $next($request);
    }
}
