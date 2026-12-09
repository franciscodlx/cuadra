<?php

/*
| Configuración de Cuadra. Los secretos viven SOLO en .env (nunca en git):
|   PEY_API_KEY, PEY_WEBHOOK_SECRET, ADMIN_TOKEN, MODEL_API_KEY.
*/
return [

    // Quien organiza usa este token (Authorization: Bearer ...) para abrir y cerrar bolsas.
    'admin_token' => env('ADMIN_TOKEN'),

    'pey' => [
        // simulator: sin dinero real (por defecto) · live: API real de Pey, cobra de verdad.
        'mode' => env('PEY_MODE', 'simulator'),
        'base_url' => env('PEY_BASE_URL', 'https://api.pey.mx'),
        'api_key' => env('PEY_API_KEY'),
        // whsec_... que muestra el portal de Pey UNA vez al crear el webhook. El simulador usa uno de desarrollo.
        'webhook_secret' => env('PEY_WEBHOOK_SECRET'),
        'webhook_tolerance_seconds' => (int) env('PEY_WEBHOOK_TOLERANCE_SECONDS', 300),
        // Re-consultar la transacción en Pey antes de cumplir el cupo (ADR 0002).
        'confirm_with_provider' => (bool) env('PEY_CONFIRM_WITH_PROVIDER', true),
        'timeout_seconds' => (int) env('PEY_TIMEOUT_SECONDS', 10),
        // Vigencia de cada cobro (QR, notificación). En el taller, nunca más que el apartado.
        'charge_ttl_seconds' => (int) env('PEY_CHARGE_TTL_SECONDS', 900),
        // Margen después de expirar en que la conciliación todavía pregunta (el banco puede tardar).
        'reconcile_grace_seconds' => (int) env('PEY_RECONCILE_GRACE_SECONDS', 600),
        // A dónde entrega el SIMULADOR los avisos firmados. Vacío = APP_URL/webhooks/pey. En contenedores,
        // la red interna (http://web:7280/webhooks/pey): APP_URL es el dominio público (ADR 0009).
        'simulator_webhook_url' => env('PEY_SIMULATOR_WEBHOOK_URL'),
        // ¿Se ofrece CoDi (QR, aviso al celular)? auto: sí, hasta que Pey diga que la cuenta no lo tiene activado
        // (entonces solo tarjeta y se reintenta cada codi_recheck_seconds) · on · off: solo tarjeta (ADR 0012).
        'codi' => env('PEY_CODI', 'auto'),
        // Opcional: id de la cuenta bancaria en Pey (Finanzas), para que el diagnóstico lea su estado CoDi ante Banxico.
        'bank_account_id' => env('PEY_BANK_ACCOUNT_ID'),
        'codi_recheck_seconds' => (int) env('PEY_CODI_RECHECK_SECONDS', 600),
    ],

    // Minutos que un lugar del taller queda apartado mientras la persona paga.
    'hold_minutes' => (int) env('CUADRA_HOLD_MINUTES', 10),

    // Muse (Meta Model API): el agente de quien organiza y la tarjeta colectiva (ADR 0008).
    'muse' => [
        'api_key' => env('MODEL_API_KEY'),
        'base_url' => env('MUSE_BASE_URL', 'https://api.meta.ai/v1'),
        'model' => env('MUSE_CHAT_MODEL', 'muse-spark-1.3'),
        'reasoning_effort' => env('MUSE_REASONING_EFFORT', 'low'),
        'timeout_seconds' => (float) env('MUSE_TIMEOUT_SECONDS', 30),
    ],

    // muse: Muse propone bolsas (con herramientas y visión) y escribe la tarjeta · scripted: asistente
    // sin red y determinista (pruebas, demo sin internet). Si Muse falla, contesta el guionado.
    'agent' => [
        'model' => env('AGENT_MODEL', 'scripted'),
        'max_rounds' => (int) env('AGENT_MAX_ROUNDS', 6),
        // Cada pedido son varias llamadas a Muse: límite por IP y minuto.
        'rate_per_minute' => (int) env('AGENT_RATE_PER_MINUTE', 20),
    ],

    // A dónde se conecta el navegador para los hechos en vivo (Reverb). Detrás de un túnel, el host público.
    'realtime' => [
        'key' => env('REVERB_APP_KEY'),
        'host' => env('REVERB_PUBLIC_HOST', env('REVERB_HOST', 'localhost')),
        'port' => (int) env('REVERB_PUBLIC_PORT', env('REVERB_PORT', 443)),
        'scheme' => env('REVERB_PUBLIC_SCHEME', env('REVERB_SCHEME', 'https')),
    ],

    // Límites (ADR 0005).
    'pay_rate_per_minute' => (int) env('CUADRA_PAY_RATE_PER_MINUTE', 60),
    'push_per_phone_per_10_minutes' => (int) env('CUADRA_PUSH_PER_PHONE', 3),
    'admin_failures_per_minute' => (int) env('CUADRA_ADMIN_FAILURES_PER_MINUTE', 10),
    'webhook_max_bytes' => (int) env('CUADRA_WEBHOOK_MAX_BYTES', 65536),
];
