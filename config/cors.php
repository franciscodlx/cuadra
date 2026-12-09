<?php

declare(strict_types=1);

/*
| CORS (ADR 0019). Las pantallas de Cuadra llaman a la API desde su propio origen, así que ningún
| otro sitio necesita permiso: sin esto, una página ajena podría hacer que el navegador de sus
| visitantes pidiera cobros (o notificaciones de cobro a celulares ajenos) en Cuadra.
*/
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST'],
    'allowed_origins' => array_values(array_filter([rtrim((string) env('APP_URL', ''), '/')])),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Content-Type', 'Accept', 'Authorization'],
    'exposed_headers' => [],
    'max_age' => 600,
    'supports_credentials' => false,
];
