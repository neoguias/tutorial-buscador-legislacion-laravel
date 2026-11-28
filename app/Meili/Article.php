<?php

namespace App\Meili;

use App\Models\Law;
use EduLazaro\Larameili\Meili;
use EduLazaro\Larameili\Relations\BelongsToEloquent;
use Illuminate\Support\HtmlString;

/**
 * Un artículo o una disposición de una norma. Viven solo en Meilisearch: llegan del BOE de una
 * vez, nadie los edita uno a uno y la única pregunta que les hacemos es cuáles tratan de lo que
 * se está buscando.
 */
class Article extends Meili
{
    /** Las marcas con las que Meilisearch rodea las palabras encontradas en los fragmentos. */
    public const MARK_START = '[[mark]]';

    public const MARK_END = '[[/mark]]';

    protected static string $index = 'articles';

    protected static array $searchable = ['label', 'heading', 'text'];

    protected static array $filterable = ['law', 'law_id'];

    protected static array $sortable = ['position'];

    // Las palabras que no aportan nada a una búsqueda en español. Sin ellas, «muerte del
    // inquilino» no puntúa un artículo por cada «del» que tenga.
    protected static array $stopWords = [
        'a', 'al', 'con', 'de', 'del', 'el', 'en', 'la', 'las', 'lo', 'los', 'o', 'para', 'por', 'que', 'se', 'su', 'sus', 'un', 'una', 'y',
    ];

    // Las palabras de la calle y las de la ley. Con ellas, «alquiler» encuentra los artículos
    // que hablan de «arrendamiento», también sin búsqueda por significado.
    protected static array $synonyms = [
        'alquiler' => ['arrendamiento'],
        'arrendamiento' => ['alquiler'],
        'inquilino' => ['arrendatario'],
        'arrendatario' => ['inquilino'],
        'casero' => ['arrendador'],
    ];

    protected static array $casts = [
        'law_id' => 'int',
        'position' => 'int',
    ];

    /**
     * Si hay clave de OpenAI, la búsqueda por significado está disponible.
     */
    public static function hasEmbedder(): bool
    {
        return filled(config('services.openai.key'));
    }

    /**
     * Los ajustes del índice, con el embedder de OpenAI cuando hay clave. Meilisearch genera los
     * vectores de los artículos al indexarlos y el de cada búsqueda al recibirla, así que la
     * aplicación nunca llama a OpenAI. Sin clave se quita el embedder, si lo hubiera.
     */
    public static function settings(): array
    {
        return [...parent::settings(), 'embedders' => static::hasEmbedder() ? [
            'default' => [
                'source' => 'openAi',
                'apiKey' => config('services.openai.key'),
                'model' => config('legislation.embedding_model'),
                'documentTemplate' => '{{ doc.law }}, {{ doc.label }}. {{ doc.heading }}. {{ doc.text }}',
                'documentTemplateMaxBytes' => config('legislation.embedding_max_bytes'),
            ],
        ] : null];
    }

    /**
     * La norma completa, de la base de datos. El atributo law es solo su nombre corto, que es lo
     * que se filtra y se cuenta en Meilisearch.
     */
    public function statute(): BelongsToEloquent
    {
        return $this->belongsToEloquent(Law::class, foreignKey: 'law_id');
    }

    /** «Artículo 36. Fianza», o solo «Artículo noveno» cuando el artículo no tiene título. */
    public function title(): string
    {
        return $this->heading ? "{$this->label}. {$this->heading}" : $this->label;
    }

    /**
     * El trozo del artículo que devuelve Meilisearch, con las palabras encontradas resaltadas.
     * El texto viene del BOE y se escapa entero; solo las marcas de Meilisearch se convierten
     * en <mark>.
     */
    public function snippet(): HtmlString
    {
        $text = e($this->_formatted['text'] ?? $this->text);

        return new HtmlString(str_replace([e(self::MARK_START), e(self::MARK_END)], ['<mark>', '</mark>'], $text));
    }

    /** Los párrafos del artículo, para leerlo entero. */
    public function paragraphs(): array
    {
        return explode("\n", $this->text);
    }
}
