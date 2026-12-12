<?php

/**
 * Definición de los ajustes editables desde el panel de Configuración del Sistema.
 * Cada clave: label, type (text|password|number|boolean|textarea), secret (se cifra), default.
 */
return [
    'roles' => ['sysadmin', 'dueno', 'empleado'],

    // Clave propia de la bóveda de credenciales (vacío = se usa APP_KEY). Generala con `php artisan vault:generate-key`.
    'vault_key' => env('VAULT_KEY', ''),

    // Token compartido con el servidor de la web de Laia para enviar consultas del formulario como leads (vacío = desactivado).
    'web_leads_token' => env('WEB_LEADS_TOKEN', ''),

    'role_labels' => [
        'sysadmin' => 'Desarrollador',
        'dueno' => 'CEO',
        'empleado' => 'Empleado',
    ],

    // Permisos granulares, agrupados para la matriz visual. Cada acción se puede dar o quitar por separado.
    'permissions' => [
        'Clientes' => [
            'clients.view' => 'Ver los clientes que tiene asignados',
            'clients.view_all' => 'Ver todos los clientes (aunque no esté asignado)',
            'clients.create' => 'Dar de alta clientes',
            'clients.edit' => 'Editar datos del cliente y su estado de cuenta',
            'clients.assign' => 'Asignar y quitar empleados de un cliente',
            'clients.delete' => 'Eliminar clientes (van a la papelera)',
            'clients.restore' => 'Ver la papelera y restaurar clientes',
            'clients.export' => 'Exportar clientes a Excel o PDF (solo los que puede ver)',
        ],
        'Bóveda de credenciales' => [
            'vault.view' => 'Ver y copiar credenciales',
            'vault.create' => 'Agregar credenciales',
            'vault.edit' => 'Editar credenciales',
            'vault.delete' => 'Eliminar credenciales',
            'vault.laia' => 'Ver y copiar las cuentas de Laia (redes, hosting, banco…)',
            'vault.laia_manage' => 'Agregar, editar y eliminar cuentas de Laia',
        ],
        'Calendarios de contenido' => [
            'content.view' => 'Ver calendarios, tableros y «Mis tareas»',
            'content.upload' => 'Subir calendarios (PDF)',
            'content.status' => 'Cambiar el estado de un calendario',
            'content.share' => 'Compartir calendarios con un enlace',
            'content.delete' => 'Eliminar calendarios',
        ],
        'Tareas (tableros)' => [
            'tasks.create' => 'Crear tarjetas',
            'tasks.edit' => 'Editar, asignar y mover tarjetas',
            'tasks.delete' => 'Eliminar tarjetas',
        ],
        'Presupuestos' => [
            'quotes.view' => 'Ver presupuestos',
            'quotes.create' => 'Crear presupuestos',
            'quotes.edit' => 'Editar presupuestos en borrador o enviados',
            'quotes.send' => 'Enviar presupuestos por email o WhatsApp',
            'quotes.resolve' => 'Aprobar, rechazar y convertir en cliente',
            'quotes.delete' => 'Eliminar borradores',
        ],
        'Catálogo de servicios' => [
            'catalog.view' => 'Ver el catálogo y sus precios',
            'catalog.manage' => 'Crear, editar y quitar servicios del catálogo',
        ],
        'Finanzas' => [
            'finance.view' => 'Ver finanzas: resumen, cobros, cobranzas y egresos',
            'finance.invoices' => 'Emitir, cobrar y anular cobros',
            'finance.collections' => 'Enviar avisos de cobro y pausar recordatorios',
            'finance.expenses' => 'Cargar, editar y borrar egresos',
            'finance.payouts' => 'Liquidar al equipo',
            'finance.announcements' => 'Crear y enviar comunicados a clientes (para verlos hace falta communications.view)',
            'finance.services' => 'Alta, edición y baja de servicios contratados (montos y reparto)',
            'finance.export' => 'Exportar cobros y egresos a Excel o PDF',
            'payouts.view_own' => 'Ver mis propias liquidaciones',
        ],
        'Comunicación' => [
            'communications.view' => 'Ver comunicados y su historial',
        ],
        'Equipo' => [
            'employees.view' => 'Ver el equipo y la actividad reciente',
            'employees.create' => 'Dar de alta e invitar empleados',
            'employees.edit' => 'Editar datos y puesto de un empleado',
            'employees.deactivate' => 'Dar de baja y reactivar empleados',
            'employees.security' => 'Cambiar contraseñas y restablecer la verificación en dos pasos',
            'employees.bank' => 'Ver y editar datos bancarios de empleados',
            'employees.export' => 'Exportar el listado del equipo a Excel o PDF (sin datos bancarios ni de seguridad)',
            'employees.presence' => 'Ver quién está activo, ausente o desconectado, la última vez que entró y su ubicación (el Desarrollador nunca aparece para quien no lo es)',
        ],
        'Leads' => [
            'leads.view' => 'Ver leads',
            'leads.create' => 'Cargar e importar leads',
            'leads.edit' => 'Editar leads, cambiar su estado y programar seguimientos',
            'leads.contact' => 'Enviar correos y WhatsApp a leads',
            'leads.delete' => 'Eliminar leads',
            'leads.export' => 'Exportar leads a Excel o PDF',
        ],
        'Mensajería' => [
            'messages.use' => 'Usar mensajería y notificaciones',
        ],
        'Administración' => [
            'admin.mail_templates' => 'Editar las plantillas de correo',
            'admin.system' => 'Ver el estado del sistema y reintentar tareas fallidas',
            'admin.audit' => 'Ver la auditoría: todo lo que se hace en el sistema, quién y cuándo',
            'admin.permissions' => 'Gestionar roles y permisos (solo puede dar los permisos que ya tiene)',
            'admin.settings' => 'Editar la configuración general: marca, contacto y datos bancarios (lo técnico queda para el Desarrollador)',
        ],
    ],

    // Permisos por defecto de cada rol (sysadmin pasa por Gate::before).
    'role_defaults' => [
        'dueno' => [
            'clients.view', 'clients.view_all', 'clients.create', 'clients.edit', 'clients.assign', 'clients.delete', 'clients.restore', 'clients.export',
            'vault.view', 'vault.create', 'vault.edit', 'vault.delete', 'vault.laia', 'vault.laia_manage',
            'content.view', 'content.upload', 'content.status', 'content.share', 'content.delete',
            'tasks.create', 'tasks.edit', 'tasks.delete',
            'quotes.view', 'quotes.create', 'quotes.edit', 'quotes.send', 'quotes.resolve', 'quotes.delete',
            'catalog.view', 'catalog.manage',
            'finance.view', 'finance.invoices', 'finance.collections', 'finance.expenses', 'finance.payouts', 'finance.announcements', 'finance.services', 'finance.export',
            'communications.view', 'payouts.view_own',
            'employees.view', 'employees.create', 'employees.edit', 'employees.deactivate', 'employees.security', 'employees.bank', 'employees.export', 'employees.presence',
            'leads.view', 'leads.create', 'leads.edit', 'leads.contact', 'leads.delete', 'leads.export',
            'messages.use',
            // El CEO tiene todo lo del negocio. Lo técnico (estado del sistema, SMTP, «ver como») queda para el Desarrollador.
            'admin.mail_templates', 'admin.audit', 'admin.permissions', 'admin.settings',
        ],
        'empleado' => [
            'clients.view', 'vault.view', 'content.view', 'content.upload', 'content.status', 'content.share', 'content.delete',
            'tasks.create', 'tasks.edit', 'tasks.delete', 'payouts.view_own', 'messages.use',
        ],
    ],

    // Un permiso que solo sirve si la persona también tiene otro (alcanza con uno de la lista). La matriz avisa cuando falta.
    'dependencies' => [
        'clients.create' => ['clients.view', 'clients.view_all'],
        'clients.edit' => ['clients.view', 'clients.view_all'],
        'clients.assign' => ['clients.view', 'clients.view_all'],
        'clients.delete' => ['clients.view', 'clients.view_all'],
        'vault.view' => ['clients.view', 'clients.view_all'],
        'vault.create' => ['clients.view', 'clients.view_all'],
        'vault.edit' => ['clients.view', 'clients.view_all'],
        'vault.delete' => ['clients.view', 'clients.view_all'],
        'content.view' => ['clients.view', 'clients.view_all'],
        'vault.laia_manage' => ['vault.laia'],
        'clients.export' => ['clients.view', 'clients.view_all'],
        'leads.export' => ['leads.view'],
        'finance.export' => ['finance.view'],
        'employees.export' => ['employees.view'],
        'content.upload' => ['content.view'],
        'content.status' => ['content.view'],
        'content.share' => ['content.view'],
        'content.delete' => ['content.view'],
        'tasks.create' => ['content.view'],
        'tasks.edit' => ['content.view'],
        'tasks.delete' => ['content.view'],
        'quotes.create' => ['quotes.view'],
        'quotes.edit' => ['quotes.view'],
        'quotes.send' => ['quotes.view'],
        'quotes.resolve' => ['quotes.view'],
        'quotes.delete' => ['quotes.view'],
        'catalog.manage' => ['catalog.view'],
        'finance.invoices' => ['finance.view'],
        'finance.collections' => ['finance.view'],
        'finance.expenses' => ['finance.view'],
        'finance.payouts' => ['finance.view'],
        'finance.announcements' => ['communications.view'],
        'finance.services' => ['finance.view'],
        'employees.create' => ['employees.view'],
        'employees.edit' => ['employees.view'],
        'employees.deactivate' => ['employees.view'],
        'employees.security' => ['employees.view'],
        'employees.bank' => ['employees.view'],
        'leads.create' => ['leads.view'],
        'leads.edit' => ['leads.view'],
        'leads.contact' => ['leads.view'],
        'leads.delete' => ['leads.view'],
    ],

    // Plantillas por puesto: se aplican a una persona y le suman estos permisos (no le quitan nada).
    'presets' => [
        'community_manager' => [
            'label' => 'Community manager',
            'description' => 'Calendarios y tarjetas de los clientes que tiene asignados, credenciales de redes y mensajería.',
            'permissions' => ['clients.view', 'vault.view', 'content.view', 'content.upload', 'content.status', 'content.share', 'tasks.create', 'tasks.edit', 'tasks.delete', 'payouts.view_own', 'messages.use'],
        ],
        'ventas' => [
            'label' => 'Ventas',
            'description' => 'Leads completos, presupuestos (crear, editar y enviar) y catálogo. No aprueba ni ve finanzas.',
            'permissions' => ['clients.view', 'leads.view', 'leads.create', 'leads.edit', 'leads.contact', 'quotes.view', 'quotes.create', 'quotes.edit', 'quotes.send', 'catalog.view', 'messages.use'],
        ],
        'administrativo' => [
            'label' => 'Administrativo / cobranzas',
            'description' => 'Cobros, cobranzas, egresos y comunicados sobre todos los clientes. No toca credenciales ni equipo.',
            'permissions' => ['clients.view_all', 'finance.view', 'finance.invoices', 'finance.collections', 'finance.expenses', 'finance.announcements', 'communications.view', 'quotes.view', 'payouts.view_own', 'messages.use'],
        ],
        'solo_lectura' => [
            'label' => 'Solo lectura',
            'description' => 'Puede mirar clientes, calendarios, presupuestos, catálogo y leads, pero no cambiar nada.',
            'permissions' => ['clients.view_all', 'content.view', 'quotes.view', 'catalog.view', 'leads.view', 'messages.use'],
        ],
    ],

    // Permisos que existían antes de la división en acciones: a quien los tenía se le dan todos los nuevos.
    'legacy_permissions' => [
        'clients.manage' => ['clients.create', 'clients.edit', 'clients.assign', 'clients.delete', 'clients.restore'],
        'vault.manage' => ['vault.create', 'vault.edit', 'vault.delete'],
        'content.manage' => ['content.upload', 'content.status', 'content.share', 'content.delete', 'tasks.create', 'tasks.edit', 'tasks.delete'],
        'quotes.manage' => ['quotes.create', 'quotes.edit', 'quotes.send', 'quotes.resolve', 'quotes.delete', 'catalog.manage'],
        'finance.manage' => ['finance.invoices', 'finance.collections', 'finance.expenses', 'finance.payouts', 'finance.announcements', 'finance.services'],
        'employees.manage' => ['employees.view', 'employees.create', 'employees.edit', 'employees.deactivate', 'employees.security', 'employees.bank'],
        'leads.manage' => ['leads.create', 'leads.edit', 'leads.contact', 'leads.delete'],
    ],
    // Quien podía ver presupuestos ahora también ve el catálogo.
    'legacy_extra' => ['quotes.view' => ['catalog.view']],

    // Grupos de /admin/configuracion que solo edita el Desarrollador (infraestructura y seguridad técnica).
    'technical_settings_groups' => ['Correo (SMTP)', 'Seguridad'],

    // Grupos de ajustes que se editan junto a su módulo (no aparecen en /admin/configuracion).
    // módulo => [grupos de 'settings']. Permiso de cada panel: ver routes/web.php.
    'settings_modules' => [
        'collections' => ['Mora y suspensión', 'Finanzas'],
        'leads' => ['Leads (captación)'],
    ],

    'settings' => [
        'Correo (SMTP)' => [
            'smtp.host' => ['label' => 'Servidor SMTP', 'type' => 'text', 'default' => ''],
            'smtp.port' => ['label' => 'Puerto', 'type' => 'number', 'default' => '587'],
            'smtp.username' => ['label' => 'Usuario', 'type' => 'text', 'default' => ''],
            'smtp.password' => ['label' => 'Contraseña', 'type' => 'password', 'secret' => true, 'default' => ''],
            'smtp.encryption' => ['label' => 'Cifrado (tls / ssl)', 'type' => 'text', 'default' => 'tls'],
            'smtp.from_address' => ['label' => 'Email de Laia que figura como remitente (de un dominio verificado en tu proveedor)', 'type' => 'text', 'default' => ''],
            'smtp.from_name' => ['label' => 'Remitente (nombre)', 'type' => 'text', 'default' => ''],
        ],
        'Marca y contacto (correos)' => [
            'mail.style' => ['label' => 'Estética de los correos: institucional (azul), marino, editorial o moderno', 'type' => 'text', 'default' => 'institucional'],
            'brand.company' => ['label' => 'Nombre de la empresa', 'type' => 'text', 'default' => 'Laia Estudio Creativo Digital'],
            'brand.tagline' => ['label' => 'Bajada de la marca (uso interno; los correos ya no la repiten bajo el logo)', 'type' => 'text', 'default' => 'Estudio creativo digital'],
            'brand.signature_name' => ['label' => 'Firma de los correos (equipo o persona que firma)', 'type' => 'text', 'default' => 'Equipo de Laia'],
            'brand.logo_color_url' => ['label' => 'URL pública del logo a color, para fondo blanco (vacío = logo oficial incluido)', 'type' => 'text', 'default' => ''],
            'brand.website' => ['label' => 'Sitio web (con https://)', 'type' => 'text', 'default' => 'https://laiaestudiocreativo.com.ar'],
            'brand.email' => ['label' => 'Email de contacto de Laia (se muestra en los correos y recibe las respuestas)', 'type' => 'text', 'default' => 'estudiocreativolaia@gmail.com'],
            'brand.phone' => ['label' => 'Teléfono (como querés que se vea)', 'type' => 'text', 'default' => '+54 9 343 622-2825'],
            'brand.instagram' => ['label' => 'Instagram (URL completa)', 'type' => 'text', 'default' => 'https://instagram.com/laia.estudiocreativo'],
            'brand.address' => ['label' => 'Dirección / ciudad', 'type' => 'text', 'default' => 'Entre Ríos, Argentina'],
            'brand.whatsapp' => ['label' => 'WhatsApp general (con código de país, solo números. Ej: 5493425551234)', 'type' => 'text', 'default' => '5493436222825'],
            'brand.whatsapp_sales' => ['label' => 'WhatsApp Comercial / presupuestos (vacío = el general)', 'type' => 'text', 'default' => ''],
            'brand.whatsapp_billing' => ['label' => 'WhatsApp Cobranzas / pagos (vacío = el general)', 'type' => 'text', 'default' => ''],
            'brand.whatsapp_support' => ['label' => 'WhatsApp Soporte / accesos (vacío = el general)', 'type' => 'text', 'default' => ''],
            'brand.whatsapp_msg_sales' => ['label' => 'Mensaje precargado: Comercial', 'type' => 'text', 'default' => 'Hola Laia, quiero consultar por el presupuesto que me enviaron.'],
            'brand.whatsapp_msg_billing' => ['label' => 'Mensaje precargado: Cobranzas', 'type' => 'text', 'default' => 'Hola Laia, les escribo por un pago.'],
            'brand.whatsapp_msg_support' => ['label' => 'Mensaje precargado: Soporte', 'type' => 'text', 'default' => 'Hola Laia, necesito ayuda con mi acceso a Agency OS.'],
        ],
        'Leads (captación)' => [
            'leads.meeting_url' => ['label' => 'Enlace para agendar reuniones (https://, ej. tu agenda de Google o Calendly)', 'type' => 'text', 'default' => ''],
            'leads.daily_email_limit' => ['label' => 'Máximo de correos a leads por día', 'type' => 'number', 'default' => '50'],
        ],
        'Resumen diario (push)' => [
            'digest.enabled' => ['label' => 'Enviar cada mañana el resumen de tareas pendientes (push y campana)', 'type' => 'boolean', 'default' => '1'],
            'digest.time' => ['label' => 'Hora de envío (HH:MM, hora argentina). Si el servidor estaba apagado, se manda apenas vuelve y hasta el mediodía', 'type' => 'text', 'default' => '07:00'],
            'digest.weekdays_only' => ['label' => 'Solo de lunes a viernes', 'type' => 'boolean', 'default' => '1'],
            'digest.team_report' => ['label' => 'Avisar a Dirección quién del equipo tiene tareas vencidas', 'type' => 'boolean', 'default' => '1'],
        ],
        'Mora y suspensión' => [
            'dunning.reminders_auto' => ['label' => 'Enviar avisos de cobro automáticamente (si está apagado, los revisás y enviás desde Cobranzas)', 'type' => 'boolean', 'default' => '0'],
            'dunning.reminder_before_days' => ['label' => 'Recordatorio previo (días antes)', 'type' => 'number', 'default' => '3'],
            'dunning.reminder_after_days' => ['label' => 'Recordatorio de mora (días después)', 'type' => 'number', 'default' => '1'],
        ],
        'Seguridad' => [
            'security.require_2fa_privileged' => ['label' => 'Exigir verificación en dos pasos al Desarrollador y al CEO', 'type' => 'boolean', 'default' => '0'],
        ],
        'Finanzas' => [
            'finance.invoice_lead_days' => ['label' => 'Emitir cobros mensuales con (días de anticipación)', 'type' => 'number', 'default' => '10'],
            'finance.usd_ars_rate' => ['label' => 'Cotización USD → ARS (para consolidar el dashboard)', 'type' => 'number', 'default' => ''],
        ],
        'Datos bancarios de Laia' => [
            'bank.holder' => ['label' => 'Titular', 'type' => 'text', 'default' => 'Laia Estudio Creativo Digital'],
            'bank.cuit' => ['label' => 'CUIT', 'type' => 'text', 'default' => ''],
            'bank.name' => ['label' => 'Banco', 'type' => 'text', 'default' => ''],
            'bank.cbu' => ['label' => 'CBU / CVU', 'type' => 'text', 'default' => ''],
            'bank.alias' => ['label' => 'Alias', 'type' => 'text', 'default' => ''],
        ],
    ],
];
