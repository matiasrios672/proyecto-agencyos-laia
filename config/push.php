<?php

use App\Notifications\CardAssigned;
use App\Notifications\ClientAssigned;
use App\Notifications\DailyDigest;
use App\Notifications\LeadFollowUpDue;
use App\Notifications\MentionedInMessage;
use App\Notifications\NewWebLead;
use App\Notifications\PayoutGenerated;
use App\Notifications\PayoutSettled;
use App\Notifications\TeamOverdueDigest;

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
        'finanzas' => 'Cobros y liquidaciones',
        'leads' => 'Seguimiento de leads',
        'resumen' => 'Resumen de la mañana (tareas pendientes)',
    ],

    // Categorías que además salen por correo (para mostrar u ocultar el interruptor de correo).
    'mail_categories' => ['tareas', 'mensajes', 'finanzas'],

    // Clase de notificación => categoría (las que no figuran son de seguridad y salen siempre).
    'map' => [
        CardAssigned::class => 'tareas',
        ClientAssigned::class => 'tareas',
        MentionedInMessage::class => 'mensajes',
        PayoutGenerated::class => 'finanzas',
        PayoutSettled::class => 'finanzas',
        LeadFollowUpDue::class => 'leads',
        NewWebLead::class => 'leads',
        DailyDigest::class => 'resumen',
        TeamOverdueDigest::class => 'resumen',
    ],
];
