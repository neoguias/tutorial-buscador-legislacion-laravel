<?php

namespace Tests\Feature;

use App\Meili\Article;
use App\Models\Law;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;
use Throwable;

/**
 * La importación y el buscador contra un Meilisearch real, arrancado con `docker compose up -d`.
 * Cada test usa un índice con prefijo propio, que se borra al terminar. El BOE se simula con el
 * mismo XML que los tests del troceado, y ningún test llama a OpenAI.
 */
class SearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Las páginas usan @vite: sin esto los tests pedirían haber compilado antes los assets.
        $this->withoutVite();

        config([
            'larameili.prefix' => 'test_'.Str::lower(Str::random(6)).'_',
            'services.openai.key' => null,
        ]);

        try {
            Article::client()->health();
        } catch (Throwable) {
            $this->markTestSkipped('Meilisearch no está en marcha: arráncalo con docker compose up -d.');
        }

        // Las respuestas del BOE se guardan en disco: en los tests, en uno falso.
        Storage::fake();

        Http::fake([
            '*/metadatos' => Http::response(file_get_contents(base_path('tests/Fixtures/boe-metadatos.xml'))),
            '*/texto' => Http::response(file_get_contents(base_path('tests/Fixtures/boe-texto.xml'))),
        ]);
    }

    protected function tearDown(): void
    {
        try {
            Article::waitForTask(Article::client()->deleteIndex(Article::indexName()), 10000);
        } catch (Throwable) {
        }

        parent::tearDown();
    }

    private function import(): void
    {
        $this->artisan('laws:import', ['ids' => ['BOE-A-1960-10906']])->assertSuccessful();
    }

    public function test_the_import_saves_the_law_and_indexes_its_articles(): void
    {
        $this->import();
        $this->import();

        $law = Law::sole();
        Storage::assertExists('boe/BOE-A-1960-10906.xml');

        $this->assertSame('LPH', $law->short_name);
        $this->assertSame('Ley 49/1960, de 21 de julio, sobre propiedad horizontal.', $law->title);
        $this->assertSame(6, $law->articles_count);
        // Importar dos veces no duplica nada.
        $this->assertSame(6, Article::query()->where('law_id', $law->id)->count());

        $article = Article::find('BOE-A-1960-10906-a36');
        $this->assertSame('Fianza', $article->heading);
        $this->assertSame('https://www.boe.es/buscar/act.php?id=BOE-A-1960-10906#a36', $article->url);
        $this->assertSame($law->id, $article->statute->id);
    }

    public function test_the_search_highlights_the_words_it_finds(): void
    {
        $this->import();

        Livewire::test('pages::search')
            ->set('q', 'fianza en metálico')
            ->assertSee('Artículo 36. Fianza')
            ->assertSeeHtml('<mark>fianza</mark>')
            ->assertSee('Sin clave de OpenAI');
    }

    public function test_synonyms_find_the_legal_word_for_the_everyday_one(): void
    {
        $this->import();

        // El artículo 36 dice «arrendatario», nunca «inquilino».
        $results = Livewire::test('pages::search')->set('q', 'inquilino fianza')->get('results');

        $this->assertContains('BOE-A-1960-10906-a36', $results['articles']->pluck('id')->all());
    }

    public function test_the_text_from_the_boe_is_escaped(): void
    {
        $this->import();
        Article::waitForTask(Article::insert([['id' => 'prueba-1', 'law_id' => 1, 'law' => 'LPH', 'label' => 'Artículo de prueba', 'heading' => '', 'text' => 'Una garantía <b onclick="alert(1)">peligrosa</b> para el arrendador.', 'position' => 99, 'url' => '#']]), 10000);

        Livewire::test('pages::search')
            ->set('q', 'peligrosa')
            ->assertSeeHtml('&lt;b onclick=&quot;alert(1)&quot;')
            ->assertSeeHtml('<mark>')
            ->assertDontSeeHtml('<b onclick');
    }

    public function test_the_law_filter_narrows_the_results(): void
    {
        $this->import();
        Article::waitForTask(Article::insert([['id' => 'prueba-2', 'law_id' => 2, 'law' => 'ET', 'label' => 'Artículo 1', 'heading' => 'Ámbito', 'text' => 'Una fianza laboral de prueba.', 'position' => 1, 'url' => '#']]), 10000);

        $all = Livewire::test('pages::search')->set('q', 'fianza')->get('results');
        $onlyEt = Livewire::test('pages::search')->set('q', 'fianza')->set('law', 'ET')->get('results');

        $this->assertSame(['ET', 'LPH'], collect($all['byLaw'])->keys()->sort()->values()->all());
        $this->assertSame(['ET'], $onlyEt['articles']->pluck('law')->unique()->values()->all());
        // Con el filtro puesto, el recuento sigue enseñando las dos normas para poder saltar de una a otra.
        $this->assertCount(2, $onlyEt['byLaw']);
        // Sin clave, la búsqueda es solo por palabras y los recuentos se enseñan.
        $this->assertTrue($all['counted']);
    }

    public function test_with_a_key_the_index_gets_the_openai_embedder(): void
    {
        $this->assertNull(Article::settings()['embedders']);

        config(['services.openai.key' => 'sk-prueba']);
        $embedder = Article::settings()['embedders']['default'];

        $this->assertSame('openAi', $embedder['source']);
        $this->assertSame('text-embedding-3-small', $embedder['model']);
        $this->assertStringContainsString('{{ doc.text }}', $embedder['documentTemplate']);
        // Sin subir el límite, Meilisearch solo pasaría a OpenAI los primeros 400 bytes de cada artículo.
        $this->assertSame(20000, $embedder['documentTemplateMaxBytes']);
    }

    public function test_hybrid_search_ranks_by_meaning_with_a_fake_embedder(): void
    {
        // Un embedder de vectores propios, de tres dimensiones, en lugar del de OpenAI: cada
        // artículo trae su vector y la búsqueda manda el de la pregunta. Con esta fuente, todos
        // los documentos deben traer vector, así que se declara con el índice vacío.
        Article::sync();
        Article::waitForTask(Article::index()->updateEmbedders(['default' => ['source' => 'userProvided', 'dimensions' => 3]]), 30000);

        $article = fn (string $id, string $label, string $text, array $vector) => [
            'id' => $id, 'law_id' => 1, 'law' => 'LAU', 'label' => $label, 'heading' => '', 'text' => $text,
            'position' => 0, 'url' => '#', '_vectors' => ['default' => $vector],
        ];

        $task = Article::waitForTask(Article::insert([
            $article('fianza', 'Artículo 36', 'A la celebración del contrato será obligatoria la exigencia y prestación de fianza en metálico.', [1, 0, 0]),
            $article('obras', 'Artículo 21', 'El arrendador está obligado a realizar las reparaciones necesarias para conservar la vivienda.', [0, 1, 0]),
            $article('muerte', 'Artículo 16', 'En caso de muerte del arrendatario podrán subrogarse en el contrato las personas que convivan con él.', [0, 0, 1]),
        ]), 30000);
        $this->assertSame('succeeded', $task['status']);

        // «Dinero que se deja al alquilar» no comparte ni una palabra con el artículo 36, pero
        // su vector apunta al mismo sitio.
        $hits = Article::index()->search('dinero que se deja al alquilar', [
            ...Article::query()->semantic(1.0)->limit(1)->compile(),
            'vector' => [0.9, 0.1, 0],
        ])->getHits();

        $this->assertSame('fianza', $hits[0]['id']);
    }
}
