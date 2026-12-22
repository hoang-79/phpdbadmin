<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Vertrauenswürdige Proxys
    |--------------------------------------------------------------------------
    |
    | Steht phpdbadmin hinter einem Reverse Proxy oder Load Balancer, gehört dessen Adresse hierher (IP oder Netz, mit
    | Komma getrennt; `*` nur, wenn ausschliesslich der Proxy die App erreicht). Sonst sehen Protokoll, Grenzen der
    | Anmeldung und `phpdbadmin.access.allowed_ips` die Adresse des Proxys statt der Person. Leer: niemandem vertrauen.
    | Liest Laravel selbst (Illuminate\Http\Middleware\TrustProxies).
    |
    */

    'proxies' => env('PHPDBADMIN_TRUSTED_PROXIES') ?: null,

];
