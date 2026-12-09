<?php

/**
 * Textos de arranque para contactar leads. En el panel se pueden cambiar antes de cada envío.
 * Variables: {nombre}, {rubro} (del lead) y {empresa} (tu marca).
 */
return [
    'presets' => [
        'presentacion' => [
            'label' => 'Presentación y servicios',
            'subject' => '{nombre}: presentación de {empresa}',
            'title' => 'Una comunicación a la altura de su trabajo',
            'subtitle' => 'Somos {empresa}, un estudio creativo digital.',
            'message' => "Estimado/a {nombre}:\n\nEsperamos que se encuentre muy bien. Nos presentamos: somos **{empresa}**, un estudio creativo digital. Acompañamos a negocios que quieren comunicar con claridad lo que hacen y transformar esa visibilidad en consultas concretas.\n\nNos ponemos en contacto porque creemos que, en {rubro}, una presencia digital cuidada puede marcar una diferencia.\n\nNuestra forma de trabajar es sencilla:\n\n1. Conocemos su negocio, sus objetivos y a quién desea llegar.\n2. Le presentamos una propuesta por escrito, con alcance y valores claros.\n3. Una vez aprobada, coordinamos el inicio y le informamos los avances.\n\nCon gusto le detallamos cuáles de nuestros servicios se ajustan mejor a su caso.",
            'services' => true,
            'meeting' => true,
            'whatsapp' => 'Estimado/a {nombre}: le escribimos de {empresa}, un estudio creativo digital. Acompañamos a negocios de {rubro} a comunicar mejor lo que hacen. ¿Nos permite contarle brevemente cómo podríamos colaborar? Muchas gracias.',
        ],
        'reunion' => [
            'label' => 'Invitación a una reunión',
            'subject' => '{nombre}: invitación a una reunión con {empresa}',
            'title' => 'Nos gustaría conocer su negocio',
            'subtitle' => 'Le proponemos una primera reunión.',
            'message' => "Estimado/a {nombre}:\n\nEsperamos que se encuentre muy bien. Desde **{empresa}** nos gustaría proponerle una reunión para conocer su negocio y conversar sobre sus objetivos.\n\nDurante el encuentro podremos:\n\n- Escuchar en qué momento se encuentra y qué desea lograr.\n- Revisar juntos su comunicación actual.\n- Explicarle cómo trabajaríamos y responder sus consultas.\n\nElija el día y horario que le resulten más cómodos.",
            'services' => false,
            'meeting' => true,
            'whatsapp' => 'Estimado/a {nombre}: le escribimos de {empresa}. Nos gustaría proponerle una breve reunión para conocer su negocio y contarle cómo trabajamos. ¿Qué día y horario le resultarían cómodos? Muchas gracias.',
        ],
        'seguimiento' => [
            'label' => 'Seguimiento',
            'subject' => '{nombre}: seguimiento de nuestro contacto',
            'title' => 'Seguimos a su disposición',
            'subtitle' => 'Retomamos nuestro mensaje anterior.',
            'message' => "Estimado/a {nombre}:\n\nEsperamos que se encuentre muy bien. Hace unos días nos pusimos en contacto y sabemos que la actividad diaria no siempre deja tiempo para responder.\n\nSi le interesa mejorar la comunicación de su negocio, con gusto ampliamos la información o coordinamos una reunión. Y si no es el momento, lo comprendemos perfectamente.",
            'services' => false,
            'meeting' => true,
            'whatsapp' => 'Estimado/a {nombre}: le escribimos de {empresa} para retomar nuestro mensaje anterior. Si le interesa, con gusto ampliamos la información. Muchas gracias por su tiempo.',
        ],
        'diagnostico' => [
            'label' => 'Diagnóstico sin costo',
            'subject' => '{nombre}: una revisión de su presencia digital, sin costo',
            'title' => 'Le preparamos una revisión sin costo',
            'subtitle' => 'Un diagnóstico breve de su comunicación en redes.',
            'message' => "Estimado/a {nombre}:\n\nEsperamos que se encuentre muy bien. En **{empresa}** revisamos la presencia digital de negocios de {rubro} y nos gustaría hacerle, sin costo ni compromiso, un diagnóstico breve de su comunicación actual.\n\nLe mostraremos:\n\n- Qué está funcionando y qué conviene ajustar.\n- Oportunidades concretas para llegar a más clientes.\n- Un posible plan de trabajo, si le interesa.\n\nSi desea recibirlo, solo tiene que responder este correo.",
            'services' => false,
            'meeting' => true,
            'whatsapp' => 'Estimado/a {nombre}: le escribimos de {empresa}. Nos gustaría hacerle, sin costo, un diagnóstico breve de la comunicación de su negocio. ¿Le interesa que se lo enviemos? Muchas gracias.',
        ],
        'cierre' => [
            'label' => 'Último aviso amable',
            'subject' => '{nombre}: ¿lo dejamos para más adelante?',
            'title' => 'Quedamos a su disposición',
            'subtitle' => 'No queremos ser insistentes.',
            'message' => "Estimado/a {nombre}:\n\nEscribimos algunas veces y no queremos resultarle insistentes. Si ahora no es el momento para mejorar la comunicación de su negocio, lo comprendemos perfectamente.\n\nQuedamos a su disposición: cuando lo necesite, basta con responder este correo y retomamos la conversación.\n\nMuchas gracias por su tiempo.",
            'services' => false,
            'meeting' => false,
            'whatsapp' => 'Estimado/a {nombre}: no queremos ser insistentes. Si en algún momento le interesa mejorar la comunicación de su negocio, quedamos a su disposición. Muchas gracias por su tiempo.',
        ],
    ],

    // Segundos entre un correo y el siguiente al enviar a varios.
    'spacing_seconds' => 20,
    'max_import_rows' => 2000,
];
