<?php

// Valores por defecto de un negocio nuevo. (Cada negocio guarda los suyos en la tabla users.)
// Importante: este archivo debe empezar exactamente con "<?php": cualquier espacio antes se
// imprime en todas las respuestas y corrompe descargas como el Excel de métricas.
return [
    'hora_apertura' => '06:00',
    'hora_cierre' => '23:00',
    'max_horas_por_reserva' => 4,
    // Zona horaria en que atienden los negocios: define qué es "hoy" y qué horas ya pasaron
    'zona' => 'America/Bogota',

    // Foto del diseño de uñas: apagada por ahora (solo se trabaja con el logo de cada negocio).
    // Para encenderla: DISENOS_ACTIVOS=true. Ojo: esas fotos se guardan como archivos, no en la base de datos.
    'disenos_activos' => (bool) env('DISENOS_ACTIVOS', false),

    // Respaldo nocturno por correo. CRON_SECRET: clave que debe traer quien llama a /cron/respaldo.
    // RESPALDO_EMAIL: a dónde llega el respaldo (si no se define, al correo del superadmin).
    'cron_secret' => env('CRON_SECRET'),
    'respaldo_email' => env('RESPALDO_EMAIL') ?: env('SUPERADMIN_EMAIL'),

    // Cuenta maestra que crea el SuperAdminSeeder. En producción define SUPERADMIN_PASSWORD
    // (si no, se genera una clave aleatoria y se muestra una sola vez en el registro del despliegue).
    'superadmin' => [
        'email' => env('SUPERADMIN_EMAIL', 'superadmin@canchas.com'),
        'password' => env('SUPERADMIN_PASSWORD'),
    ],
];
