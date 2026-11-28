# Buscador de legislación con búsqueda híbrida en Laravel

Un buscador de artículos de ley con textos reales del BOE. Importa cuatro normas de la API de datos abiertos del Boletín Oficial del Estado, las trocea por artículos y disposiciones y las guarda en Meilisearch. Al buscar, combina la búsqueda por palabras con la búsqueda por significado, pensada para las preguntas que la gente escribe con sus palabras y no con las de la ley, como «¿puedo irme del piso antes de que acabe el contrato?».

Las normas que importa son:

- [Ley 29/1994, de Arrendamientos Urbanos](https://www.boe.es/buscar/act.php?id=BOE-A-1994-26003) (LAU).
- [Ley 49/1960, sobre propiedad horizontal](https://www.boe.es/buscar/act.php?id=BOE-A-1960-10906) (LPH).
- [Real Decreto Legislativo 1/2007, Ley General para la Defensa de los Consumidores y Usuarios](https://www.boe.es/buscar/act.php?id=BOE-A-2007-20555) (TRLGDCU).
- [Real Decreto Legislativo 2/2015, Estatuto de los Trabajadores](https://www.boe.es/buscar/act.php?id=BOE-A-2015-11430) (ET).

De cada precepto se guarda la redacción vigente el día de la importación, sin las notas de las reformas. Los textos que el BOE ya publica con fecha de entrada en vigor futura se quedan fuera hasta ese día.

Está hecho con Laravel 13, Livewire 4 y Meilisearch 1.42. Los artículos viven solo en Meilisearch gracias a [Larameili](https://github.com/edulazaro/larameili), de [Edu Lázaro](https://github.com/edulazaro), que trata un índice de Meilisearch como si fuera una tabla con modelos al estilo de Eloquent. Las normas, que son cuatro filas, van en SQLite.

El tutorial completo, paso a paso, está en Neoguias: [Cómo crear un buscador de legislación con búsqueda híbrida en Laravel](https://www.neoguias.com/crear-buscador-legislacion-laravel/).

## Cómo arrancarlo

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
docker compose up -d
php artisan laws:import
npm install && npm run build
php artisan serve
```

Abre `http://localhost:8000`. Meilisearch escucha en el puerto 7704 y `laws:import` descarga las cuatro normas del BOE. También puedes importar otra pasándole su identificador:

```bash
php artisan laws:import BOE-A-2000-323
```

Las respuestas del BOE se guardan en `storage/app/private/boe` para poder revisarlas si algo no cuadra.

### La búsqueda por significado

Sin clave de OpenAI el buscador funciona solo por palabras, y lo avisa en pantalla. Para buscar también por significado, añade tu clave a `.env` y vuelve a importar:

```bash
OPENAI_API_KEY=sk-...
```

Con la clave, Meilisearch convierte cada artículo en un vector con el modelo `text-embedding-3-small` al indexarlo, y cada búsqueda al recibirla. La aplicación nunca llama a OpenAI, y en el buscador aparece un control para decidir cuánto pesa el significado frente a las palabras.

## Tests

Los tests del troceado usan un XML con bloques reales del BOE guardado en `tests/Fixtures`. Los de la búsqueda necesitan Meilisearch en marcha (`docker compose up -d`): cada uno crea un índice con prefijo propio y lo borra al terminar, y si Meilisearch no responde se saltan. Ninguno llama a OpenAI: la búsqueda por significado se prueba con vectores falsos de tres dimensiones.

```bash
php artisan test
```

Requiere PHP 8.3, Node 20 o superior y Docker.

## Dónde está cada cosa

- [`app/Boe/BoeClient.php`](app/Boe/BoeClient.php): las llamadas a la API de legislación consolidada del BOE.
- [`app/Boe/LawParser.php`](app/Boe/LawParser.php): trocea el XML del BOE en artículos y disposiciones, con su redacción vigente.
- [`app/Meili/Article.php`](app/Meili/Article.php): el modelo de Larameili de los artículos, con los ajustes del índice, los sinónimos, las palabras vacías y el embedder de OpenAI.
- [`app/Console/Commands/ImportLaws.php`](app/Console/Commands/ImportLaws.php): el comando `laws:import`.
- [`resources/views/pages`](resources/views/pages): el buscador y la página de cada artículo.
- [`config/legislation.php`](config/legislation.php): las normas que se importan, el modelo de vectores y el peso inicial del significado.
- [`tests/Feature`](tests/Feature): el troceado, la importación, la búsqueda, el resaltado y la búsqueda híbrida.

## Aviso

Es un ejemplo para aprender. Para consultar una norma con valor jurídico, acude siempre al texto del BOE, que es el que enlaza cada resultado.

## Autor

Creado por [Edu Lázaro](https://edulazaro.com) para [Neoguias](https://www.neoguias.com).

## Licencia

Este ejemplo es software libre con [licencia MIT](LICENSE).
