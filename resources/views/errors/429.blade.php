{{-- Mengenbremse (config/phpdbadmin.php, `limits`): sagt, wann es weitergeht. Ohne Skripte, damit sie auch im Fenster von Inertia steht. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>phpdbadmin · {{ __('Kurz warten') }}</title>
        <style nonce="{{ Vite::cspNonce() }}">
            body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f6f8f9; color: #17252a; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
            main { max-width: 32rem; padding: 2rem; }
            h1 { margin: 0 0 .5rem; font-size: 1.25rem; color: #0b6e82; }
            p { margin: 0; }
            @media (prefers-color-scheme: dark) { body { background: #10191c; color: #e3ecef; } h1 { color: #5cc3d6; } }
        </style>
    </head>
    <body>
        <main>
            <h1>{{ __('Kurz warten') }}</h1>
            <p>{{ $exception->getMessage() ?: __('Zu viele Anfragen in kurzer Zeit.') }}</p>
        </main>
    </body>
</html>
