<?php

use App\Meili\Article;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Un artículo completo, con la norma a la que pertenece y el enlace a su sitio en el BOE.
 */
new class extends Component
{
    public string $id;

    public function mount(string $id): void
    {
        abort_unless(Article::find($id), 404);

        $this->id = $id;
    }

    #[Computed]
    public function article(): Article
    {
        return Article::find($this->id);
    }

    public function render()
    {
        return $this->view()->title("{$this->article->law}, {$this->article->title()}");
    }
};
?>

<div>
    <a href="{{ route('search') }}" wire:navigate class="text-sm text-blue-800 hover:underline">← Buscador</a>

    <p class="mt-4 text-sm text-slate-500">{{ $this->article->statute?->title }}</p>
    <h1 class="text-2xl font-semibold">{{ $this->article->title() }}</h1>

    <div class="mt-6 space-y-3 rounded-lg border border-slate-200 bg-white p-6 leading-relaxed">
        @foreach ($this->article->paragraphs() as $paragraph)
            <p>{{ $paragraph }}</p>
        @endforeach
    </div>

    <a href="{{ $this->article->url }}" target="_blank" rel="noopener" class="mt-4 inline-block text-sm text-blue-800 hover:underline">Leer el artículo en el BOE ↗</a>
</div>
