<?php

use App\Meili\Article;
use App\Models\Law;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * El buscador: la pregunta o las palabras, las normas como filtro y, si hay clave de OpenAI,
 * cuánto pesa el significado frente a las palabras exactas.
 */
new #[Title('Buscador de legislación')] class extends Component
{
    #[Url]
    public string $q = '';

    #[Url]
    public string $law = '';

    #[Url]
    public ?float $ratio = null;

    public function mount(): void
    {
        $this->ratio ??= (float) config('legislation.semantic_ratio');
    }

    #[Computed]
    public function laws()
    {
        return Law::orderBy('short_name')->get();
    }

    /**
     * Los artículos que encajan con la búsqueda, con un fragmento resaltado de cada uno, y
     * cuántos hay en cada norma.
     *
     * Por significado, todos los artículos se parecen algo a la pregunta y Meilisearch los
     * cuenta todos, así que el recuento por normas solo sirve en la búsqueda por palabras.
     */
    #[Computed]
    public function results(): ?array
    {
        if (trim($this->q) === '') {
            return null;
        }

        $response = $this->search($this->law, 20);

        // Con una norma elegida, el recuento por normas sale de la misma búsqueda sin filtro,
        // para poder saltar a las demás.
        $byLaw = $this->law === '' ? $response['facetDistribution']['law'] ?? [] : $this->search('', 1)['facetDistribution']['law'] ?? [];

        return [
            'articles' => Article::hydrate($response['hits']),
            'byLaw' => $byLaw,
            'counted' => ! $this->byMeaning(),
            'semanticHits' => $response['semanticHitCount'] ?? null,
            'ms' => $response['processingTimeMs'],
        ];
    }

    /**
     * Larameili compila los filtros y la búsqueda híbrida. Los fragmentos resaltados se le
     * piden directamente al cliente de Meilisearch, que el modelo expone con index().
     */
    private function search(string $law, int $limit): array
    {
        $query = Article::query()->facets(['law'])->limit($limit);

        if ($law !== '') {
            $query->where('law', $law);
        }

        if ($this->byMeaning()) {
            $query->semantic($this->ratio);
        }

        // La respuesta en bruto, porque toArray() se deja por el camino semanticHitCount.
        return Article::index()->search($this->q, [
            ...$query->compile(),
            'attributesToHighlight' => ['text'],
            'attributesToCrop' => ['text'],
            'cropLength' => 40,
            'highlightPreTag' => Article::MARK_START,
            'highlightPostTag' => Article::MARK_END,
        ])->getRaw();
    }

    private function byMeaning(): bool
    {
        return Article::hasEmbedder() && $this->ratio > 0;
    }
};
?>

<div>
    <input type="search" wire:model.live.debounce.400ms="q" autofocus
        placeholder="Escribe unas palabras o una pregunta: ¿cuánto es la fianza de un alquiler?"
        class="w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-lg shadow-sm focus:border-blue-700 focus:outline-none">

    <div class="mt-3 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
        @if (Article::hasEmbedder())
            <label class="flex items-center gap-2">
                <span class="text-slate-500">Palabras</span>
                <input type="range" min="0" max="1" step="0.1" wire:model.live="ratio" class="w-40 accent-blue-800">
                <span class="text-slate-500">Significado</span>
                <span class="w-8 font-mono text-xs">{{ number_format($ratio, 1) }}</span>
            </label>
        @else
            <p class="text-amber-800">Sin clave de OpenAI: el buscador encuentra palabras, no significados.</p>
        @endif

        @if ($this->results)
            <p class="text-slate-500">
                {{ trans_choice(':count artículo|:count artículos', count($this->results['articles'])) }} en {{ $this->results['ms'] }} ms
                @if ($this->results['semanticHits'] !== null)
                    · {{ trans_choice(':count llega por significado|:count llegan por significado', $this->results['semanticHits']) }}
                @endif
            </p>
        @endif
    </div>

    @if ($this->results)
        <nav class="mt-5 flex flex-wrap gap-2 text-sm" aria-label="Normas">
            <button wire:click="$set('law', '')" @class(['rounded-full border px-3 py-1', 'border-blue-800 bg-blue-800 text-white' => $law === '', 'border-slate-300 bg-white hover:border-blue-800' => $law !== ''])>Todas</button>
            @foreach ($this->results['byLaw'] as $name => $count)
                <button wire:click="$set('law', '{{ $name }}')" wire:key="law-{{ $name }}" @class(['rounded-full border px-3 py-1', 'border-blue-800 bg-blue-800 text-white' => $law === $name, 'border-slate-300 bg-white hover:border-blue-800' => $law !== $name])>{{ $name }}@if ($this->results['counted']) · {{ $count }}@endif</button>
            @endforeach
        </nav>

        <ol class="mt-5 space-y-3">
            @forelse ($this->results['articles'] as $article)
                <li wire:key="article-{{ $article->id }}" class="rounded-lg border border-slate-200 bg-white p-4">
                    <div class="flex items-baseline gap-3">
                        <span class="rounded bg-slate-100 px-1.5 py-0.5 text-xs font-semibold text-slate-600">{{ $article->law }}</span>
                        <a href="{{ route('article', $article->id) }}" wire:navigate class="font-semibold text-blue-800 hover:underline">{{ $article->title() }}</a>
                    </div>
                    <p class="mt-2 text-sm leading-relaxed text-slate-700">{{ $article->snippet() }}</p>
                    <a href="{{ $article->url }}" target="_blank" rel="noopener" class="mt-2 inline-block text-xs text-slate-500 hover:text-blue-800">Ver en el BOE ↗</a>
                </li>
            @empty
                <li class="text-slate-500">Ningún artículo encaja con esa búsqueda.</li>
            @endforelse
        </ol>
    @else
        <section class="mt-8">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Normas que puedes consultar</h2>
            <ul class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white">
                @forelse ($this->laws as $item)
                    <li wire:key="law-{{ $item->id }}" class="flex flex-wrap items-baseline gap-x-3 px-4 py-3 text-sm">
                        <span class="w-20 font-semibold">{{ $item->short_name }}</span>
                        <span class="mr-auto min-w-0 flex-1">{{ $item->title }}</span>
                        <span class="text-xs text-slate-500">{{ $item->articles_count }} preceptos · actualizada el {{ $item->consolidated_at?->isoFormat('D MMM YYYY') }}</span>
                        <a href="{{ $item->boeUrl() }}" target="_blank" rel="noopener" class="text-xs text-slate-500 hover:text-blue-800">BOE ↗</a>
                    </li>
                @empty
                    <li class="px-4 py-3 text-sm text-slate-500">Todavía no hay normas. Impórtalas con <code>php artisan laws:import</code>.</li>
                @endforelse
            </ul>
        </section>
    @endif
</div>
