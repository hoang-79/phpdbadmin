<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Passkey-Pflicht (`phpdbadmin.login.require_passkey`): Ohne Passkey erreicht ein Konto nur, was es zum Anlegen
 * braucht — Onboarding, Bestätigen, Registrieren —, dazu Sprache und Abmelden.
 */
class EnsurePasskeyIsRegistered
{
    private const array ALLOWED_ROUTES = [
        'onboarding', 'password.confirm', 'confirm.*', 'passkey.confirm-options', 'passkey.confirm',
        'passkey.registration-options', 'passkey.store', 'account.locale', 'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! config('phpdbadmin.login.require_passkey')
            || ! $user instanceof User
            || $request->routeIs(...self::ALLOWED_ROUTES)
            || $user->hasPasskeysEnabled()) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 403, __('Legen Sie zuerst einen Passkey an.'));

        // 303: Nach einem DELETE oder PUT soll der Browser die Seite mit GET laden.
        return redirect()->guest(route('onboarding'), $request->isMethod('GET') ? 302 : 303);
    }
}
