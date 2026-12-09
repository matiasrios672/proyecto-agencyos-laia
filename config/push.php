<?php

// Web Push (VAPID). Generá las claves con `php artisan agency:vapid` y cargalas como variables de entorno.
// Sin claves, el push queda apagado y el resto de la app funciona igual.
return [
    'public_key' => env('VAPID_PUBLIC_KEY'),
    'private_key' => env('VAPID_PRIVATE_KEY'),
    // Contacto del emisor: un mailto: o la URL de la app.
    'subject' => env('VAPID_SUBJECT', env('APP_URL', 'http://localhost')),

    // Tipos de aviso que cada persona puede activar o desactivar. 'seguridad' no se puede apagar.
    'categories' => [
        'tareas' => 'Tareas y clientes asignados',
        'mensajes' => 'Menciones y mensajes',
        'finanzas' => 'Cobros, liquidaciones y LaiaTime',
        'leads' => 'Seguimiento de leads',
    ],

    // Clase de notificación => categoría (las que no figuran son de seguridad y salen siempre).
    'map' => [
        \App\Notifications\CardAssigned::class => 'tareas',
        \App\Notifications\ClientAssigned::class => 'tareas',
        \App\Notifications\MentionedInMessage::class => 'mensajes',
        \App\Notifications\PayoutGenerated::class => 'finanzas',
        \App\Notifications\PayoutSettled::class => 'finanzas',
        \App\Notifications\LaiaTimeAlert::class => 'finanzas',
        \App\Notifications\LeadFollowUpDue::class => 'leads',
    ],
];
