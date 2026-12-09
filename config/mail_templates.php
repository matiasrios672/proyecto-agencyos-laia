<?php

/**
 * Plantillas de correo de Agency OS: valores por defecto. El Superadministrador puede editar asunto y cuerpo,
 * y activar o desactivar cada correo desde Administración → Plantillas de correo (se guarda en `mail_templates`).
 *
 * Campos: group, label, description, audience (cliente|equipo), motive (sales|billing|support|null → bloque de
 * WhatsApp), locked (no se puede desactivar: sin ese correo alguien quedaría sin acceso), enabled (por defecto),
 * subject, body (Markdown), variables [nombre => [label, sample, raw?]].
 *
 * En asunto y cuerpo, {variable} se reemplaza por su valor (escapado; las `raw` ya vienen formateadas).
 * Componentes:
 *   <x-portada etiqueta="Categoría">Titular (1ª línea) y bajada</x-portada>   → cabecera y vista previa de la bandeja
 *   <x-destacado etiqueta="Total">Cifra (1ª línea) y aclaración</x-destacado>
 *   <x-detalle>Etiqueta: valor (una por línea)</x-detalle> · <x-pasos>un paso por línea</x-pasos> · <x-panel>…</x-panel>
 *   [[boton: Texto | {url}]]
 */

return [
    // Variables disponibles en todos los correos (datos de Configuración → Marca y contacto).
    'common_variables' => [
        'empresa' => 'Nombre de la empresa',
        'sitio_web' => 'Sitio web',
        'email_contacto' => 'Email de contacto',
        'telefono' => 'Teléfono',
    ],

    'groups' => ['Clientes', 'Finanzas', 'Equipo', 'Seguridad y accesos', 'Sistema', 'Personalizadas'],

    // Texto con el que arranca una plantilla nueva (variables: {nombre}, {asunto}, {mensaje} + las comunes).
    'custom_starter' => [
        'subject' => '{asunto}',
        'body' => <<<'MD'
<x-portada etiqueta="Novedades de {empresa}">
{asunto}
Hola, {nombre}. Esto es lo que queremos contarte.
</x-portada>

{mensaje}

Un abrazo,<br>
**El equipo de {empresa}**
MD,
    ],

    'templates' => [
        // ---------------------------------------------------------------- Clientes
        'quote.sent' => [
            'group' => 'Clientes',
            'label' => 'Envío de presupuesto',
            'description' => 'Se manda al cliente cuando enviás un presupuesto por email (con el PDF adjunto).',
            'audience' => 'cliente',
            'motive' => 'sales',
            'locked' => false,
            'enabled' => true,
            'subject' => '{nombre}, tu propuesta está lista · {numero}',
            'body' => <<<'MD'
<x-portada etiqueta="Tu propuesta">
{nombre}, ya está lista
La armamos a la medida de lo que necesitás. Mirala con calma.
</x-portada>

<x-destacado etiqueta="Presupuesto {numero}">
{total}
{vigencia_texto}
</x-destacado>

En la propuesta vas a encontrar qué incluye cada servicio, cuánto cuesta y en qué condiciones. Te la adjuntamos en PDF y también la podés ver online:

[[boton: Ver mi propuesta | {url}]]

## Cómo seguimos

<x-pasos>
Revisá la propuesta y anotá cualquier duda.
Respondé este correo si querés ajustar algo: la adaptamos juntos.
Cuando nos des el OK, coordinamos el arranque.
</x-pasos>

Gracias por pensar en **{empresa}** para tu proyecto.

Un abrazo,<br>
**El equipo de {empresa}**
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre del destinatario', 'sample' => 'Camila Fernández'],
                'numero' => ['label' => 'Número de presupuesto', 'sample' => 'P-2026-0042'],
                'total' => ['label' => 'Total formateado', 'sample' => 'ARS 450.000,00'],
                'vigencia_texto' => ['label' => 'Frase de vigencia (vacía si no tiene)', 'sample' => 'La propuesta es válida hasta el 30 de diciembre de 2026.'],
                'url' => ['label' => 'Enlace para ver el presupuesto', 'sample' => 'https://agencyos.example.com/p/demo'],
            ],
        ],

        'announcement.sent' => [
            'group' => 'Clientes',
            'label' => 'Comunicado a clientes',
            'description' => 'Aviso masivo que enviás desde Finanzas → Comunicados.',
            'audience' => 'cliente',
            'motive' => null,
            'locked' => false,
            'enabled' => true,
            'subject' => '{asunto}',
            'body' => <<<'MD'
<x-portada etiqueta="Novedades de {empresa}">
{asunto}
Hola, {nombre}. Esto es lo que queremos contarte.
</x-portada>

{mensaje}

Un abrazo,<br>
**El equipo de {empresa}**
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre del cliente', 'sample' => 'Estudio Rivera'],
                'asunto' => ['label' => 'Asunto cargado en el comunicado', 'sample' => 'Novedades de diciembre'],
                'mensaje' => ['label' => 'Texto cargado en el comunicado', 'sample' => "Les contamos que el 24 y 31 de diciembre no habrá atención.\nRetomamos el 2 de enero."],
            ],
        ],

        // ---------------------------------------------------------------- Finanzas
        'invoice.reminder_before' => [
            'group' => 'Finanzas',
            'label' => 'Recordatorio de pago (antes del vencimiento)',
            'description' => 'Se manda al cliente unos días antes de que venza un cobro (los días se definen en Configuración → Mora y suspensión).',
            'audience' => 'cliente',
            'motive' => 'billing',
            'locked' => false,
            'enabled' => true,
            'subject' => 'Tu cobro {numero} {plazo} · {importe}',
            'body' => <<<'MD'
<x-portada etiqueta="Recordatorio de pago">
Tu pago {plazo}
Hola, {nombre}. Te dejamos todo a mano para que lo resuelvas en un minuto.
</x-portada>

<x-detalle>
Concepto: {concepto}
Cobro: {numero}
Vencimiento: {vencimiento}
Importe: {importe}
</x-detalle>

<x-panel>
{datos_bancarios}
</x-panel>

## Cómo informar tu pago

<x-pasos>
Transferí el importe a los datos que figuran arriba.
Respondé este correo con el comprobante, o enviánoslo por WhatsApp.
Lo registramos y te confirmamos que lo recibimos.
</x-pasos>

Si ya abonaste, con el comprobante lo dejamos al día. ¡Gracias por confiar en nosotros!

Un abrazo,<br>
**El equipo de {empresa}**
MD,
            'variables' => [
                'plazo' => ['label' => 'Plazo del cobro (vence hoy / mañana / en N días)', 'sample' => 'vence en 3 días'],
                'nombre' => ['label' => 'Nombre del cliente', 'sample' => 'Estudio Rivera'],
                'concepto' => ['label' => 'Concepto del cobro', 'sample' => 'Abono mensual de redes sociales'],
                'numero' => ['label' => 'Número de cobro', 'sample' => 'C-2026-0118'],
                'importe' => ['label' => 'Importe formateado', 'sample' => 'ARS 180.000,00'],
                'vencimiento' => ['label' => 'Fecha de vencimiento (larga)', 'sample' => '10 de diciembre de 2026'],
                'vencimiento_corto' => ['label' => 'Fecha de vencimiento (dd/mm)', 'sample' => '10/12'],
                'datos_bancarios' => ['label' => 'Bloque con datos bancarios (vacío si no están cargados)', 'sample' => "**Datos para transferir**\n\n- **Titular:** Laia Estudio Creativo Digital\n- **Banco:** Banco Ejemplo\n- **Alias:** laia.estudio", 'raw' => true],
            ],
        ],

        'invoice.reminder_overdue' => [
            'group' => 'Finanzas',
            'label' => 'Aviso de pago vencido (mora)',
            'description' => 'Se manda al cliente cuando un cobro ya venció y no está acreditado.',
            'audience' => 'cliente',
            'motive' => 'billing',
            'locked' => false,
            'enabled' => true,
            'subject' => 'Tu cobro {numero} {plazo} · {importe}',
            'body' => <<<'MD'
<x-portada etiqueta="Pago pendiente">
{nombre}, quedó un pago por registrar
El cobro {numero} {plazo}. Si ya lo abonaste, solo necesitamos el comprobante.
</x-portada>

<x-detalle>
Concepto: {concepto}
Cobro: {numero}
Venció el: {vencimiento}
Importe: {importe}
</x-detalle>

<x-panel>
{datos_bancarios}
</x-panel>

## ¿Ya lo pagaste?

<x-pasos>
Respondé este correo con el comprobante, o enviánoslo por WhatsApp.
Lo registramos y te confirmamos que lo recibimos.
</x-pasos>

Si todavía no pudiste abonarlo, escribinos y buscamos juntos la mejor forma de ponerlo al día.

Un abrazo,<br>
**El equipo de {empresa}**
MD,
            'variables' => [
                'plazo' => ['label' => 'Plazo del cobro (venció hace N días)', 'sample' => 'venció hace 3 días'],
                'nombre' => ['label' => 'Nombre del cliente', 'sample' => 'Estudio Rivera'],
                'concepto' => ['label' => 'Concepto del cobro', 'sample' => 'Abono mensual de redes sociales'],
                'numero' => ['label' => 'Número de cobro', 'sample' => 'C-2026-0118'],
                'importe' => ['label' => 'Importe formateado', 'sample' => 'ARS 180.000,00'],
                'vencimiento' => ['label' => 'Fecha de vencimiento (larga)', 'sample' => '10 de diciembre de 2026'],
                'datos_bancarios' => ['label' => 'Bloque con datos bancarios (vacío si no están cargados)', 'sample' => "**Datos para transferir**\n\n- **Titular:** Laia Estudio Creativo Digital\n- **Banco:** Banco Ejemplo\n- **Alias:** laia.estudio", 'raw' => true],
            ],
        ],

        'finance.payout_generated' => [
            'group' => 'Finanzas',
            'label' => 'Liquidación generada (al equipo)',
            'description' => 'Avisa a la persona del equipo cuando se cobra un cliente y le corresponde una liquidación.',
            'audience' => 'equipo',
            'motive' => null,
            'locked' => false,
            'enabled' => true,
            'subject' => 'Se generó una liquidación a tu favor · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Liquidaciones">
Tenés una liquidación a favor
{nombre}, se cobró {cliente} y ya está registrada tu parte.
</x-portada>

<x-destacado etiqueta="Te corresponden">
{importe}
Cliente: {cliente}
</x-destacado>

[[boton: Ver mis liquidaciones | {url}]]

Saludos,<br>
**Equipo {empresa}**
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre de la persona', 'sample' => 'Julián Pérez'],
                'cliente' => ['label' => 'Cliente que pagó', 'sample' => 'Estudio Rivera'],
                'importe' => ['label' => 'Importe de la liquidación', 'sample' => 'ARS 54.000,00'],
                'url' => ['label' => 'Enlace a liquidaciones', 'sample' => 'https://agencyos.example.com/liquidaciones'],
            ],
        ],

        'finance.payout_settled' => [
            'group' => 'Finanzas',
            'label' => 'Liquidación pagada (al equipo)',
            'description' => 'Avisa a la persona del equipo cuando se le paga una liquidación.',
            'audience' => 'equipo',
            'motive' => null,
            'locked' => false,
            'enabled' => true,
            'subject' => 'Te liquidaron {importe} · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Liquidaciones">
¡Pago enviado!
{nombre}, ya te liquidamos. Gracias por tu trabajo.
</x-portada>

<x-destacado etiqueta="Te liquidamos">
{importe}
</x-destacado>

[[boton: Ver el detalle | {url}]]

Saludos,<br>
**Equipo {empresa}**
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre de la persona', 'sample' => 'Julián Pérez'],
                'importe' => ['label' => 'Importe liquidado', 'sample' => 'ARS 54.000,00'],
                'url' => ['label' => 'Enlace a liquidaciones', 'sample' => 'https://agencyos.example.com/liquidaciones'],
            ],
        ],

        // ---------------------------------------------------------------- Equipo
        'assignment.client' => [
            'group' => 'Equipo',
            'label' => 'Cliente asignado',
            'description' => 'Avisa a la persona del equipo cuando le asignan un cliente.',
            'audience' => 'equipo',
            'motive' => null,
            'locked' => false,
            'enabled' => true,
            'subject' => 'Te asignaron un cliente: {cliente}',
            'body' => <<<'MD'
<x-portada etiqueta="Nuevo cliente">
Sumaste un cliente: {cliente}
{nombre}, {asignado_por} te asignó para trabajar con esta cuenta.
</x-portada>

En la ficha tenés los datos de contacto, el equipo y los accesos que necesitás para empezar.

[[boton: Abrir el cliente | {url}]]

Saludos,<br>
**Equipo {empresa}**
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre de la persona asignada', 'sample' => 'Julián Pérez'],
                'cliente' => ['label' => 'Nombre del cliente', 'sample' => 'Estudio Rivera'],
                'asignado_por' => ['label' => 'Quién hizo la asignación', 'sample' => 'Matías Ríos'],
                'url' => ['label' => 'Enlace al cliente', 'sample' => 'https://agencyos.example.com/clientes/1'],
            ],
        ],

        'assignment.card' => [
            'group' => 'Equipo',
            'label' => 'Tarjeta asignada',
            'description' => 'Avisa cuando asignan una tarjeta de un tablero Kanban. Puede ser frecuente: activalo solo si lo necesitan.',
            'audience' => 'equipo',
            'motive' => null,
            'locked' => false,
            'enabled' => false,
            'subject' => 'Te asignaron una tarjeta en {cliente}',
            'body' => <<<'MD'
<x-portada etiqueta="Nueva tarea">
{tarjeta}
{nombre}, {asignado_por} te asignó esta tarjeta en el tablero de {cliente}.
</x-portada>

[[boton: Abrir el tablero | {url}]]

Saludos,<br>
**Equipo {empresa}**
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre de la persona asignada', 'sample' => 'Julián Pérez'],
                'tarjeta' => ['label' => 'Título de la tarjeta', 'sample' => 'Diseñar pieza de Navidad'],
                'cliente' => ['label' => 'Cliente del tablero', 'sample' => 'Estudio Rivera'],
                'asignado_por' => ['label' => 'Quién hizo la asignación', 'sample' => 'Matías Ríos'],
                'url' => ['label' => 'Enlace al tablero', 'sample' => 'https://agencyos.example.com/clientes/1/tablero'],
            ],
        ],

        'message.mention' => [
            'group' => 'Equipo',
            'label' => 'Mención en mensajería',
            'description' => 'Avisa por email cuando mencionan a alguien en un chat. Viene desactivado: ya llega la notificación dentro de la app.',
            'audience' => 'equipo',
            'motive' => null,
            'locked' => false,
            'enabled' => false,
            'subject' => '{autor} te mencionó en un mensaje',
            'body' => <<<'MD'
<x-portada etiqueta="Mensajes">
{autor} te mencionó
{nombre}, te están esperando en la conversación.
</x-portada>

> {vista_previa}

[[boton: Responder | {url}]]

Saludos,<br>
**Equipo {empresa}**
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre de la persona mencionada', 'sample' => 'Julián Pérez'],
                'autor' => ['label' => 'Quién escribió el mensaje', 'sample' => 'Matías Ríos'],
                'vista_previa' => ['label' => 'Inicio del mensaje', 'sample' => '@Julián ¿podés revisar la grilla de enero cuando puedas?'],
                'url' => ['label' => 'Enlace a la conversación', 'sample' => 'https://agencyos.example.com/mensajes?c=3'],
            ],
        ],

        // ---------------------------------------------------------------- Seguridad y accesos
        'auth.invitation' => [
            'group' => 'Seguridad y accesos',
            'label' => 'Invitación al equipo',
            'description' => 'Alta de una persona nueva: enlace para crear su contraseña. No se puede desactivar (sin este correo no podrían entrar).',
            'audience' => 'equipo',
            'motive' => 'support',
            'locked' => true,
            'enabled' => true,
            'subject' => '{nombre}, tu acceso a Agency OS está listo · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Bienvenida al equipo">
¡Hola, {nombre}! Tu lugar ya está listo
Te dieron de alta en Agency OS, el espacio de trabajo de {empresa}.
</x-portada>

Solo falta que elijas tu contraseña:

[[boton: Crear mi contraseña | {url}]]

## Qué vas a encontrar

<x-pasos>
Tus clientes asignados, con sus datos y accesos.
Las grillas de contenido y los tableros de tareas.
Los mensajes del equipo y tus liquidaciones.
</x-pasos>

El enlace es personal, sirve una sola vez y vence en {horas} horas. Si vence, pedile a Dirección que te reenvíe la invitación.

Saludos,<br>
**Equipo {empresa}**
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre de la persona', 'sample' => 'Julián Pérez'],
                'url' => ['label' => 'Enlace para crear la contraseña', 'sample' => 'https://agencyos.example.com/invitacion/demo'],
                'horas' => ['label' => 'Horas de validez del enlace', 'sample' => '72'],
            ],
        ],

        'auth.password_reset' => [
            'group' => 'Seguridad y accesos',
            'label' => 'Restablecer contraseña',
            'description' => 'Enlace para elegir una contraseña nueva. No se puede desactivar.',
            'audience' => 'equipo',
            'motive' => 'support',
            'locked' => true,
            'enabled' => true,
            'subject' => 'Restablecé tu contraseña · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Seguridad">
Elegí una contraseña nueva
{nombre}, en un minuto volvés a entrar.
</x-portada>

Recibimos un pedido para restablecer la contraseña de tu cuenta en Agency OS.

[[boton: Elegir una contraseña nueva | {url}]]

El enlace es personal, se puede usar una sola vez y vence en {minutos} minutos.

Si no lo pediste vos, ignorá este correo: tu contraseña actual sigue siendo la misma.

Saludos,<br>
**Equipo {empresa}**
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre de la persona', 'sample' => 'Julián Pérez'],
                'url' => ['label' => 'Enlace para restablecer', 'sample' => 'https://agencyos.example.com/restablecer/demo'],
                'minutos' => ['label' => 'Minutos de validez del enlace', 'sample' => '60'],
            ],
        ],

        'auth.recovery_code_used' => [
            'group' => 'Seguridad y accesos',
            'label' => 'Ingreso con código de recuperación',
            'description' => 'Alerta de seguridad: alguien entró con un código de recuperación de dos pasos.',
            'audience' => 'equipo',
            'motive' => 'support',
            'locked' => false,
            'enabled' => true,
            'subject' => 'Ingresaste con un código de recuperación · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Alerta de seguridad">
Se usó un código de recuperación
{nombre}, alguien ingresó a tu cuenta con uno de tus códigos.
</x-portada>

Cada código se usa una sola vez. {restantes_texto}

**Si no fuiste vos, cambiá tu contraseña ahora.**

[[boton: Revisar mi cuenta | {url}]]

Saludos,<br>
**Equipo {empresa}**
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre de la persona', 'sample' => 'Julián Pérez'],
                'restantes_texto' => ['label' => 'Cuántos códigos quedan', 'sample' => 'Te quedan 7.'],
                'url' => ['label' => 'Enlace al perfil', 'sample' => 'https://agencyos.example.com/perfil'],
            ],
        ],

        'auth.two_factor_reset' => [
            'group' => 'Seguridad y accesos',
            'label' => 'Verificación en dos pasos restablecida',
            'description' => 'Alerta de seguridad: alguien desactivó los dos pasos de una cuenta.',
            'audience' => 'equipo',
            'motive' => 'support',
            'locked' => false,
            'enabled' => true,
            'subject' => 'Restablecieron tu verificación en dos pasos · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Alerta de seguridad">
Tu verificación en dos pasos se desactivó
{nombre}, hay un cambio de seguridad en tu cuenta.
</x-portada>

**{quien}** la restableció (por ejemplo, por un dispositivo perdido). Volvé a activarla desde tu perfil para que tu cuenta siga protegida.

[[boton: Activarla de nuevo | {url}]]

Si no esperabas este cambio, avisanos.

Saludos,<br>
**Equipo {empresa}**
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre de la persona', 'sample' => 'Julián Pérez'],
                'quien' => ['label' => 'Quién hizo el cambio', 'sample' => 'Matías Ríos'],
                'url' => ['label' => 'Enlace al perfil', 'sample' => 'https://agencyos.example.com/perfil'],
            ],
        ],

        'auth.password_changed_by_admin' => [
            'group' => 'Seguridad y accesos',
            'label' => 'Contraseña cambiada por un administrador',
            'description' => 'Alerta de seguridad: Dirección o el sysadmin cambiaron la contraseña de alguien del equipo. Nunca incluye la clave.',
            'audience' => 'equipo',
            'motive' => 'support',
            'locked' => false,
            'enabled' => true,
            'subject' => 'Cambiaron tu contraseña · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Alerta de seguridad">
Cambiaron tu contraseña
{nombre}, hay un cambio de seguridad en tu cuenta.
</x-portada>

**{quien}** actualizó la contraseña de tu cuenta. Te la va a pasar por un medio seguro. Cuando ingreses, te recomendamos cambiarla desde tu perfil.

[[boton: Ir a mi perfil | {url}]]

Si no esperabas este cambio, avisanos de inmediato.

Saludos,<br>
**Equipo {empresa}**
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre de la persona', 'sample' => 'Julián Pérez'],
                'quien' => ['label' => 'Quién hizo el cambio', 'sample' => 'Matías Ríos'],
                'url' => ['label' => 'Enlace al perfil', 'sample' => 'https://agencyos.example.com/perfil'],
            ],
        ],

        // ---------------------------------------------------------------- Sistema
        'system.laiatime_alert' => [
            'group' => 'Sistema',
            'label' => 'Alerta de LaiaTime',
            'description' => 'Avisos de la integración con LaiaTime (sincronización, deudas). Viene desactivado: llega dentro de la app.',
            'audience' => 'equipo',
            'motive' => null,
            'locked' => false,
            'enabled' => false,
            'subject' => '{titulo} · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="LaiaTime">
{titulo}
{nombre}, hay una novedad en la integración.
</x-portada>

{detalle}

[[boton: Abrir LaiaTime | {url}]]
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre de la persona', 'sample' => 'Matías Ríos'],
                'titulo' => ['label' => 'Título de la alerta', 'sample' => 'Cliente suspendido por mora'],
                'detalle' => ['label' => 'Detalle de la alerta', 'sample' => 'Estudio Rivera pasó a estado «Suspendido» por falta de pago.'],
                'url' => ['label' => 'Enlace a LaiaTime', 'sample' => 'https://agencyos.example.com/admin/laiatime'],
            ],
        ],
    ],
];
