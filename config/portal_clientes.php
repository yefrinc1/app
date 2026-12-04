<?php

return [
    'token_hours' => (int) env('PORTAL_CLIENTE_TOKEN_HOURS', 168),

    'tutoriales' => [
        'primaria_ps4' => env('PORTAL_TUTORIAL_PRIMARIA_PS4'),
        'primaria_ps5' => env('PORTAL_TUTORIAL_PRIMARIA_PS5'),
        'secundaria_ps4' => env('PORTAL_TUTORIAL_SECUNDARIA_PS4'),
        'secundaria_ps5' => env('PORTAL_TUTORIAL_SECUNDARIA_PS5'),
    ],

    'tutoriales_candado' => [
        'primaria_ps4' => env('PORTAL_TUTORIAL_CANDADO_PRIMARIA_PS4'),
        'primaria_ps5' => env('PORTAL_TUTORIAL_CANDADO_PRIMARIA_PS5'),
        'secundaria_ps4' => env('PORTAL_TUTORIAL_CANDADO_SECUNDARIA_PS4'),
        'secundaria_ps5' => env('PORTAL_TUTORIAL_CANDADO_SECUNDARIA_PS5'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Ofertas del portal
    |--------------------------------------------------------------------------
    |
    | Los productos, variantes, precios, imágenes y enlaces no se configuran
    | aquí. Se sincronizan diariamente desde la categoría de ofertas de
    | Jumpseller y se guardan en portal_ofertas_jumpseller.
    |
    */
    'oferta' => [
        'activa' => filter_var(env('PORTAL_OFERTA_ACTIVA', true), FILTER_VALIDATE_BOOLEAN),
        'whatsapp' => env('PORTAL_WHATSAPP', '573014647533'),
        'url_tienda' => env('PORTAL_OFERTA_URL_TIENDA', 'https://mrjuegoz.com/ofertas'),
        'max_varios' => (int) env('PORTAL_OFERTA_MAX_VARIOS', 6),
        'gta' => [
            'titulo' => 'Grand Theft Auto VI',
            'subtitulo' => 'Ofertas disponibles por tiempo limitado.',
            'presentacion' => 'cartas',
        ],
        'fc27' => [
            'titulo' => 'EA SPORTS FC 27',
            'subtitulo' => 'Ofertas disponibles para PS4 y PS5.',
            'presentacion' => 'variantes',
        ],
        'varios' => [
            'titulo' => 'Ofertas de la tienda',
            'subtitulo' => 'Juegos en descuento para complementar tu biblioteca.',
            'presentacion' => 'galeria',
        ],
    ],
];
