<?php

return [

    // Zona horaria de los comedores. En la base todo se guarda en UTC.
    'zona' => env('COMEDOR_ZONA', 'America/Mexico_City'),

    // Horas antes de la entrada en que empieza a contar la nueva jornada de un turno.
    'horas_antes_del_turno' => (int) env('COMEDOR_HORAS_ANTES', 2),

    // Dos lecturas de la misma persona en el mismo terminal dentro de este margen son un solo pase.
    'segundos_lectura_doble' => (int) env('COMEDOR_SEGUNDOS_LECTURA_DOBLE', 10),

    'hikvision' => [
        // Máximo que admite el DS-K1T342MFWX V3.16.1 (comprobado en el equipo).
        'eventos_por_pagina' => 30,
        // Horas que se repasan en cada consulta; lo ya guardado se ignora.
        'horas_repaso' => (int) env('COMEDOR_HORAS_REPASO', 3),
    ],

    // Eventos "minor" (major 5) de identificación correcta, según NET_DVR_ACS_ALARM_INFO de Hikvision.
    // 38 y 75 están comprobados en el equipo; 181 (clave) viene de la wiki y falta confirmarlo.
    'metodos' => [
        1 => 'Tarjeta',
        2 => 'Tarjeta + clave',
        38 => 'Huella',
        40 => 'Tarjeta + huella',
        43 => 'Tarjeta + huella + clave',
        46 => 'Huella + clave',
        54 => 'Rostro + huella',
        57 => 'Rostro + clave',
        60 => 'Rostro + tarjeta',
        63 => 'Rostro + clave + huella',
        66 => 'Rostro + tarjeta + huella',
        69 => 'Número + huella',
        72 => 'Número + huella + clave',
        75 => 'Rostro',
        77 => 'Número + rostro',
        101 => 'Número + clave',
        181 => 'Clave',
    ],

];
