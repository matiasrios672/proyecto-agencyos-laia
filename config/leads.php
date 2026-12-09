<?php

/**
 * Textos de arranque para contactar leads. En el panel se pueden cambiar antes de cada envío.
 * Variables: {nombre}, {rubro} (del lead) y {empresa} (tu marca).
 */
return [
    'presets' => [
        'presentacion' => [
            'label' => 'Presentación y servicios',
            'subject' => '{nombre}: una propuesta para su comunicación digital',
            'title' => 'Hacemos que su negocio se vea como lo que es',
            'subtitle' => 'Estrategia, contenido y diseño para negocios de {rubro}.',
            'message' => "Hola {nombre},\n\nSomos {empresa}. Trabajamos con negocios de {rubro} para que lo que comunican en redes y en la web se traduzca en consultas reales, no solo en seguidores.\n\nAsí empezamos:\n\n1. Una charla corta para entender su negocio y a quién quiere llegar.\n2. Una propuesta escrita, con alcance, plazos y valores claros.\n3. Puesta en marcha y reportes de resultados cada mes.",
            'services' => true,
            'meeting' => true,
            'whatsapp' => 'Hola {nombre}, somos {empresa}. Trabajamos con negocios de {rubro} para que su comunicación en redes genere consultas. ¿Le cuento en dos líneas cómo podríamos ayudarle?',
        ],
        'reunion' => [
            'label' => 'Invitación a una reunión',
            'subject' => '{nombre}: ¿30 minutos para conversar?',
            'title' => '30 minutos para conocer su negocio',
            'subtitle' => 'Sin compromiso.',
            'message' => "Hola {nombre},\n\nQuisiéramos conocer su negocio y contarle cómo trabajamos. En media hora vemos:\n\n- Qué quiere lograr y en qué punto está hoy.\n- Qué ajustaríamos en su comunicación actual.\n- Si tiene sentido trabajar juntos, y cómo.\n\nElija el día y horario que le quede cómodo.",
            'services' => false,
            'meeting' => true,
            'whatsapp' => 'Hola {nombre}, somos {empresa}. Nos gustaría conversar 30 minutos sobre su negocio y contarle cómo trabajamos. ¿Qué día le queda cómodo?',
        ],
        'seguimiento' => [
            'label' => 'Seguimiento',
            'subject' => '{nombre}: retomamos nuestro mensaje',
            'title' => 'Retomamos nuestro mensaje',
            'subtitle' => 'Por si se perdió entre el trabajo del día.',
            'message' => "Hola {nombre},\n\nLe escribimos hace unos días y sabemos que el trabajo no siempre deja tiempo para responder.\n\nSi mejorar la comunicación de su negocio está en sus planes, con gusto le ampliamos la información o coordinamos una charla. Si no es el momento, avísenos y no insistimos.",
            'services' => false,
            'meeting' => true,
            'whatsapp' => 'Hola {nombre}, retomamos nuestro mensaje anterior de {empresa}. Si le interesa, le ampliamos la información; si no es el momento, no hay problema.',
        ],
        'diagnostico' => [
            'label' => 'Diagnóstico sin costo',
            'subject' => '{nombre}: una revisión gratuita de su presencia digital',
            'title' => 'Revisamos su presencia digital, sin costo',
            'subtitle' => 'Un informe breve con puntos concretos.',
            'message' => "Hola {nombre},\n\nRevisamos la presencia digital de negocios de {rubro} y nos gustaría hacerle un diagnóstico del suyo, sin costo ni compromiso.\n\nRecibirá un informe corto con:\n\n- Qué está funcionando y qué conviene ajustar.\n- Tres oportunidades concretas para llegar a más clientes.\n- Un plan de trabajo posible, si le interesa.\n\nPara recibirlo, solo responda este correo.",
            'services' => false,
            'meeting' => true,
            'whatsapp' => 'Hola {nombre}, somos {empresa}. Podemos hacerle gratis un diagnóstico breve de la presencia digital de su negocio. ¿Se lo enviamos?',
        ],
        'cierre' => [
            'label' => 'Último aviso amable',
            'subject' => '{nombre}: ¿lo dejamos para más adelante?',
            'title' => '¿Lo dejamos para más adelante?',
            'subtitle' => 'Este es nuestro último mensaje por ahora.',
            'message' => "Hola {nombre},\n\nLe escribimos algunas veces y no queremos resultarle insistentes. Si ahora no es el momento, lo entendemos y no le escribiremos más.\n\nCuando quiera retomar, responda este correo y seguimos desde donde quedamos.",
            'services' => false,
            'meeting' => false,
            'whatsapp' => 'Hola {nombre}, no queremos ser insistentes. Si en algún momento le interesa mejorar la comunicación de su negocio, escríbanos y retomamos. ¡Gracias por su tiempo!',
        ],
    ],

    // Segundos entre un correo y el siguiente al enviar a varios.
    'spacing_seconds' => 20,
    'max_import_rows' => 2000,
];
