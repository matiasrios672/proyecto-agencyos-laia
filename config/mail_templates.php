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
 *   <x-servicios>Servicio | descripción (uno por línea)</x-servicios>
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

    'groups' => ['Leads', 'Clientes', 'Finanzas', 'Equipo', 'Seguridad y accesos', 'Sistema', 'Personalizadas'],

    // Texto con el que arranca una plantilla nueva (variables: {nombre}, {asunto}, {mensaje} + las comunes).
    'custom_starter' => [
        'subject' => '{asunto}',
        'body' => <<<'MD'
<x-portada etiqueta="Comunicado">
{asunto}
</x-portada>

Hola {nombre},

{mensaje}
MD,
    ],

    'templates' => [
        // ---------------------------------------------------------------- Leads
        'lead.outreach' => [
            'group' => 'Leads',
            'label' => 'Correo a un lead',
            'description' => 'Estructura de los correos que mandás desde Leads. El asunto y los textos se escriben al enviar.',
            'audience' => 'cliente',
            'motive' => 'lead',
            'locked' => false,
            'enabled' => true,
            'subject' => '{asunto}',
            'body' => <<<'MD'
<x-portada>
{titulo}
{bajada}
</x-portada>

{mensaje}

{servicios}

## Laiá en números

<x-detalle>
Marcas que confían en nosotras: +14
Seguidores en la marca más grande: 52,7 mil
Rubros: turismo, moda, gastronomía y cosmética
Alcance: todo el país, desde Entre Ríos
</x-detalle>

Somos un equipo chico y eso le conviene: atención personalizada, comunicación directa y una mirada que une estrategia, diseño y contenido.

## Cómo empezamos

<x-pasos>
Diagnóstico estratégico: analizamos marca, audiencia, objetivos y canales.
Plan de acción: una hoja de ruta con contenido, pauta y métricas.
Ejecución y optimización: campañas y contenido, ajustados con datos reales.
Reporte y escalado: reportes claros y oportunidades de mejora.
</x-pasos>

Trabajamos con tres packs (Básico, Intermedio y Premium) y nos adaptamos a lo que su marca necesita.

{reunion}

Puede ver nuestro trabajo en el [portfolio (PDF)](https://laiaestudiocreativo.com.ar/Portfolio.pdf) o en [Instagram](https://instagram.com/laia.estudiocreativo).
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre del lead', 'sample' => 'Estudio Rivera'],
                'asunto' => ['label' => 'Asunto escrito al enviar', 'sample' => 'Estudio Rivera: presentación de Laia'],
                'titulo' => ['label' => 'Titular escrito al enviar', 'sample' => 'Una comunicación a la altura de su trabajo'],
                'bajada' => ['label' => 'Bajada escrita al enviar', 'sample' => 'Un estudio creativo digital a su servicio.'],
                'mensaje' => ['label' => 'Mensaje escrito al enviar', 'sample' => "Hola Estudio Rivera,\n\nEstos son algunos de los servicios con los que podemos ayudarlos:"],
                'servicios' => ['label' => 'Servicios elegidos del catálogo', 'sample' => "<x-servicios>\nRedes sociales | Contenido y gestión mensual.\nIdentidad visual | Logo, colores y piezas.\n</x-servicios>", 'raw' => true],
                'reunion' => ['label' => 'Botón para coordinar una reunión', 'sample' => '[[boton: Coordinar una reunión | https://agencyos.example.com/agenda]]', 'raw' => true],
            ],
        ],

        // ---------------------------------------------------------------- Clientes
        'quote.sent' => [
            'group' => 'Clientes',
            'label' => 'Envío de presupuesto',
            'description' => 'Se manda al cliente cuando enviás un presupuesto por email (con el PDF adjunto).',
            'audience' => 'cliente',
            'motive' => 'sales',
            'locked' => false,
            'enabled' => true,
            'subject' => 'Presupuesto {numero} para {nombre} · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Presupuesto {numero}">
Su propuesta está lista
{vigencia_texto}
</x-portada>

Hola {nombre},

Preparamos la propuesta a partir de lo que conversamos. Va adjunta en PDF y también puede verla en línea.

<x-destacado etiqueta="Total de la propuesta">
{total}
{vigencia_texto}
</x-destacado>

## Qué incluye

{servicios}

## Resumen

{desglose}

[[boton: Ver la propuesta | {url}]]

## Cómo seguimos

<x-pasos>
Revise la propuesta y anote cualquier duda o ajuste que necesite.
Responda este correo con su conformidad y coordinamos el inicio.
Le enviamos el primer cobro y comenzamos a trabajar.
</x-pasos>

{contacto}
MD,
            'variables' => [
                'servicios' => ['label' => 'Servicios del presupuesto, con su valor', 'sample' => "<x-servicios>\nCommunity management | 1 × ARS 250.000,00 · mensual\nIdentidad visual | ARS 200.000,00 · pago único\n</x-servicios>", 'raw' => true],
                'desglose' => ['label' => 'Resumen: servicios, subtotal, descuento y vigencia', 'sample' => "<x-detalle>\nPresupuesto: P-2026-0042\nServicios incluidos: 2\nSubtotal: ARS 450.000,00\nVálido hasta: 30 de diciembre de 2026\n</x-detalle>", 'raw' => true],
                'contacto' => ['label' => 'Línea con la persona que armó el presupuesto', 'sample' => 'Su contacto: Matías Ríos · Dirección.', 'raw' => true],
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
<x-portada etiqueta="Comunicado">
{asunto}
</x-portada>

Hola {nombre},

{mensaje}
MD,
            'variables' => [
                'nombre' => ['label' => 'Nombre del cliente', 'sample' => 'Estudio Rivera'],
                'asunto' => ['label' => 'Asunto cargado en el comunicado', 'sample' => 'Novedades de diciembre'],
                'mensaje' => ['label' => 'Texto cargado en el comunicado', 'sample' => "Les informamos que el 24 y 31 de diciembre no habrá atención.\nRetomamos el 2 de enero."],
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
            'subject' => 'Recordatorio: su cobro {numero} {plazo} · {importe}',
            'body' => <<<'MD'
<x-portada etiqueta="Cobro {numero}">
Su pago {plazo}
Un recordatorio para que no se le pase.
</x-portada>

<x-estado tono="aviso">Próximo vencimiento</x-estado>

Hola {nombre}, le recordamos el próximo vencimiento:

<x-destacado etiqueta="Importe a pagar">
{importe}
Vence el {vencimiento}
</x-destacado>

<x-detalle>
Cobro: {numero}
Concepto: {concepto}
</x-detalle>

<x-panel>
{datos_bancarios}
</x-panel>

## Cómo pagar

<x-pasos>
Transfiera el importe a la cuenta indicada arriba.
Envíenos el comprobante respondiendo este correo.
Registramos el pago y le confirmamos la acreditación.
</x-pasos>

Si ya lo hizo, ignore este aviso.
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
            'subject' => 'Cobro {numero} pendiente: {plazo} · {importe}',
            'body' => <<<'MD'
<x-portada etiqueta="Cobro {numero}">
Tenemos un pago pendiente
Le pedimos que lo regularice a la brevedad.
</x-portada>

<x-estado tono="alerta">Pago vencido</x-estado>

Hola {nombre}, el siguiente cobro {plazo} y todavía no lo vemos acreditado:

<x-destacado etiqueta="Importe a pagar">
{importe}
Venció el {vencimiento}
</x-destacado>

<x-detalle>
Cobro: {numero}
Concepto: {concepto}
</x-detalle>

<x-panel>
{datos_bancarios}
</x-panel>

## Cómo pagar

<x-pasos>
Transfiera el importe a la cuenta indicada arriba.
Envíenos el comprobante respondiendo este correo.
Registramos el pago y le confirmamos la acreditación.
</x-pasos>

Si ya pagó, envíenos el comprobante y lo registramos. Si necesita otra fecha o forma de pago, avísenos y lo resolvemos.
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
            'subject' => 'Liquidación registrada a su favor · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Liquidaciones">
Se registró una liquidación a su favor
Corresponde al cobro de {cliente}.
</x-portada>

Hola {nombre},

Se registró el cobro del cliente **{cliente}** y se generó la liquidación que le corresponde.

<x-destacado etiqueta="Importe a su favor">
{importe}
</x-destacado>

{ficha}

## Qué sigue

<x-pasos>
Dirección revisa la liquidación y programa el pago.
Cuando se efectúe, recibirá un nuevo aviso con la confirmación.
Puede seguir el estado en cualquier momento desde su panel.
</x-pasos>

[[boton: Ver mis liquidaciones | {url}]]
MD,
            'variables' => [
                'ficha' => ['label' => 'Detalle de la liquidación', 'sample' => "<x-detalle>\nCliente que pagó: Estudio Rivera\nImporte a su favor: ARS 54.000,00\nRegistrada: 9 de diciembre de 2026, 10:30\nEstado: Pendiente de liquidar\n</x-detalle>", 'raw' => true],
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
            'subject' => 'Pago de su liquidación: {importe} · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Liquidaciones">
Su liquidación fue pagada
Muchas gracias por su trabajo.
</x-portada>

Hola {nombre},

Se registró el pago de su liquidación.

<x-destacado etiqueta="Importe liquidado">
{importe}
</x-destacado>

{ficha}

El detalle queda disponible en su panel. Si el importe no figura acreditado en su cuenta, comuníquese con Dirección.

[[boton: Ver el detalle | {url}]]
MD,
            'variables' => [
                'ficha' => ['label' => 'Detalle del pago', 'sample' => "<x-detalle>\nImporte liquidado: ARS 54.000,00\nFecha de pago: 9 de diciembre de 2026\nEstado: Pagada\n</x-detalle>", 'raw' => true],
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
            'subject' => 'Nuevo cliente asignado: {cliente}',
            'body' => <<<'MD'
<x-portada etiqueta="Asignación">
Tiene un nuevo cliente asignado
{cliente}
</x-portada>

Hola {nombre},

Le informamos que **{asignado_por}** le asignó el cliente **{cliente}**.

{ficha}

En la ficha encontrará la información disponible para comenzar a trabajar. Le sugerimos:

<x-pasos>
Revisar los datos de contacto y las notas del cliente.
Ver las grillas de contenido y las tareas pendientes.
Consultar con quien le hizo la asignación cualquier duda sobre el alcance.
</x-pasos>

[[boton: Abrir la ficha del cliente | {url}]]
MD,
            'variables' => [
                'ficha' => ['label' => 'Ficha del cliente: contacto, servicios y quién lo asignó', 'sample' => "<x-detalle>\nContacto: Laura Rivera\nEmail: contacto@rivera.com\nTeléfono: +54 9 342 555 0000\nServicios activos: Community management, Pauta publicitaria\n</x-detalle>", 'raw' => true],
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
            'subject' => 'Nueva tarea asignada en {cliente}',
            'body' => <<<'MD'
<x-portada etiqueta="Tareas">
Tiene una nueva tarea asignada
{tarjeta}
</x-portada>

Hola {nombre},

**{asignado_por}** le asignó una nueva tarea en el tablero de **{cliente}**.

{ficha}

En el tablero puede ver su descripción y actualizar su avance.

[[boton: Abrir el tablero | {url}]]
MD,
            'variables' => [
                'ficha' => ['label' => 'Ficha de la tarea: etapa, prioridad y fecha', 'sample' => "<x-detalle>\nCliente: Estudio Rivera\nEtapa: En curso\nPrioridad: Alta\nFecha límite: 20 de diciembre de 2026\n</x-detalle>", 'raw' => true],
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
            'subject' => 'Mención de {autor} en un mensaje',
            'body' => <<<'MD'
<x-portada etiqueta="Mensajes">
Tiene una mención pendiente
{autor} mencionó su nombre en una conversación.
</x-portada>

Hola {nombre},

**{autor}** escribió:

> {vista_previa}

{ficha}

Puede leer la conversación completa y responder desde Agency OS.

[[boton: Abrir la conversación | {url}]]
MD,
            'variables' => [
                'ficha' => ['label' => 'Datos del mensaje', 'sample' => "<x-detalle>\nEnviado: 9 de diciembre, 10:30\n</x-detalle>", 'raw' => true],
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
            'subject' => 'Su acceso a Agency OS · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Bienvenida al equipo">
Su cuenta ya está creada
Agency OS, el espacio de trabajo de {empresa}.
</x-portada>

Hola {nombre},

Le damos la bienvenida. Creamos su cuenta en **Agency OS**, el sistema donde organizamos clientes, contenidos, tareas y mensajes del equipo.

## Sus datos de acceso

{ficha}

## Para ingresar por primera vez

<x-pasos>
Presione el botón y elija una contraseña personal.
Inicie sesión con este mismo correo electrónico.
Desde su perfil, active la verificación en dos pasos para proteger su cuenta.
</x-pasos>

[[boton: Crear mi contraseña | {url}]]

El enlace es personal, sirve una sola vez y vence en {horas} horas. Si venciera, solicite a Dirección que le reenvíe la invitación.
MD,
            'variables' => [
                'ficha' => ['label' => 'Datos de acceso de la persona', 'sample' => "<x-detalle>\nSu usuario: julian@laia.test\nPuesto: Diseñador\nRol: Empleado\nEl enlace vence: 12 de diciembre, 10:30 h\n</x-detalle>", 'raw' => true],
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
            'subject' => 'Restablecimiento de contraseña · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Seguridad">
Restablezca su contraseña
Siga el enlace para elegir una nueva.
</x-portada>

Hola {nombre},

Recibimos un pedido para restablecer la contraseña de su cuenta en Agency OS.

{ficha}

[[boton: Elegir una contraseña nueva | {url}]]

El enlace es personal, se puede usar una sola vez y vence en {minutos} minutos.

## Si usted no lo solicitó

Puede ignorar este correo: su contraseña actual sigue siendo la misma. Recuerde que nunca le pediremos su contraseña por correo, teléfono ni mensaje.
MD,
            'variables' => [
                'ficha' => ['label' => 'Cuenta y momento del pedido', 'sample' => "<x-detalle>\nCuenta: julian@laia.test\nSolicitado: 9 de diciembre de 2026, 10:30 h\n</x-detalle>", 'raw' => true],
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
            'subject' => 'Se usó un código de recuperación en su cuenta · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Alerta de seguridad">
Ingreso con código de recuperación
Verifique que haya sido usted.
</x-portada>

Hola {nombre},

Le informamos que se ingresó a su cuenta de Agency OS utilizando un código de recuperación. Cada código sirve una única vez. {restantes_texto}

{ficha}

## Si no fue usted

<x-pasos>
Cambie su contraseña de inmediato.
Genere nuevos códigos de recuperación desde su perfil.
Avise a la administración de {empresa}.
</x-pasos>

[[boton: Revisar mi cuenta | {url}]]
MD,
            'variables' => [
                'ficha' => ['label' => 'Cuenta y momento del ingreso', 'sample' => "<x-detalle>\nCuenta: julian@laia.test\nFecha y hora: 9 de diciembre de 2026, 10:30 h\n</x-detalle>", 'raw' => true],
                'nombre' => ['label' => 'Nombre de la persona', 'sample' => 'Julián Pérez'],
                'restantes_texto' => ['label' => 'Cuántos códigos quedan', 'sample' => 'Le quedan 7.'],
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
            'subject' => 'Se restableció su verificación en dos pasos · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Alerta de seguridad">
Su verificación en dos pasos fue desactivada
Le recomendamos activarla nuevamente.
</x-portada>

Hola {nombre},

Le informamos que **{quien}** restableció la verificación en dos pasos de su cuenta (por ejemplo, ante la pérdida o el cambio de un dispositivo).

{ficha}

Hasta que la active nuevamente, su cuenta queda protegida solo por la contraseña. Puede hacerlo desde su perfil.

[[boton: Activar la verificación | {url}]]

Si no esperaba este cambio, comuníquese con la administración de inmediato.
MD,
            'variables' => [
                'ficha' => ['label' => 'Cuenta y quién hizo el cambio', 'sample' => "<x-detalle>\nCuenta: julian@laia.test\nRestablecida por: Matías Ríos\nFecha y hora: 9 de diciembre de 2026, 10:30 h\n</x-detalle>", 'raw' => true],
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
            'subject' => 'Se cambió la contraseña de su cuenta · {empresa}',
            'body' => <<<'MD'
<x-portada etiqueta="Alerta de seguridad">
Su contraseña fue modificada
Un administrador actualizó su acceso.
</x-portada>

Hola {nombre},

Le informamos que **{quien}** cambió la contraseña de su cuenta. Se la comunicará por un medio seguro: por su protección, nunca la incluimos en un correo.

Al ingresar, le recomendamos reemplazarla desde su perfil por una que solo usted conozca.

[[boton: Ir a mi perfil | {url}]]

Si no esperaba este cambio, comuníquese con la administración de inmediato.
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
Aviso de la integración con LaiaTime.
</x-portada>

Hola {nombre},

{detalle}

Puede revisar el estado de la integración desde el panel.

[[boton: Abrir LaiaTime | {url}]]

Saludos cordiales,<br>
**{empresa}**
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
