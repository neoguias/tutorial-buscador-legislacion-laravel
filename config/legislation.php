<?php

return [

    // Las normas que importa `php artisan laws:import` sin argumentos: su identificador en el
    // BOE y el nombre corto con el que aparecen en el buscador.
    'laws' => [
        'BOE-A-1994-26003' => 'LAU',
        'BOE-A-1960-10906' => 'LPH',
        'BOE-A-2007-20555' => 'TRLGDCU',
        'BOE-A-2015-11430' => 'ET',
    ],

    // El modelo de OpenAI que convierte cada artículo en un vector, y cuántos bytes de cada
    // artículo se le pasan. Meilisearch recorta a 400 por defecto, y el más largo, el artículo 37
    // del Estatuto de los Trabajadores, ocupa 16.131. Con 20.000 cabe entero y queda margen.
    'embedding_model' => 'text-embedding-3-small',
    'embedding_max_bytes' => 20000,

    // Lo que pesa la búsqueda por significado al abrir el buscador: 0 es solo por palabras y
    // 1 solo por significado.
    'semantic_ratio' => 0.5,

];
