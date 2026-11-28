<?php

namespace App\Console\Commands;

use App\Boe\BoeClient;
use App\Boe\LawParser;
use App\Meili\Article;
use App\Models\Law;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('laws:import {ids?* : Los identificadores del BOE, como BOE-A-1994-26003. Sin ninguno, las normas de config/legislation.php}')]
#[Description('Descarga normas del BOE, las trocea por artículos y las indexa en Meilisearch')]
class ImportLaws extends Command
{
    public function handle(BoeClient $boe, LawParser $parser): int
    {
        $ids = $this->argument('ids') ?: array_keys(config('legislation.laws'));

        // Crea el índice si no existe y le pasa los ajustes: campos, filtros, sinónimos y,
        // si hay clave de OpenAI, el embedder.
        Article::sync();
        $this->line(Article::hasEmbedder() ? 'Con búsqueda por significado (OpenAI).' : 'Sin clave de OpenAI: solo búsqueda por palabras.');

        foreach ($ids as $boeId) {
            $started = microtime(true);

            $metadata = $boe->metadata($boeId);
            $articles = $parser->articles($boe->text($boeId));

            $law = Law::updateOrCreate(['boe_id' => $boeId], [
                ...$metadata,
                'consolidated_at' => $metadata['consolidated_at'] ? Carbon::parse($metadata['consolidated_at']) : null,
                'short_name' => config("legislation.laws.{$boeId}", $boeId),
                'articles_count' => count($articles),
                'imported_at' => now(),
            ]);

            // Se borran los artículos de la importación anterior, por si alguno ha desaparecido.
            Article::waitForTask(Article::deleteWhere("law_id = {$law->id}"), 60000);

            Article::import(collect($articles)->map(fn (array $article, int $position) => [
                ...$article,
                'id' => "{$boeId}-{$article['block']}",
                'law_id' => $law->id,
                'law' => $law->short_name,
                'position' => $position,
                'url' => "https://www.boe.es/buscar/act.php?id={$boeId}#{$article['block']}",
            ]), batchSize: 50);

            // Meilisearch no avisa si un lote falla (por ejemplo, porque OpenAI rechaza la
            // clave), así que se comprueba cuántos artículos han llegado de verdad.
            $indexed = Article::query()->where('law_id', $law->id)->count();
            $seconds = round(microtime(true) - $started, 1);

            if ($indexed !== count($articles)) {
                $this->error("{$law->short_name}: {$indexed} de ".count($articles).' artículos indexados. Revisa las tareas de Meilisearch.');

                return self::FAILURE;
            }

            $this->info("{$law->short_name}: {$indexed} artículos en {$seconds} s.");
        }

        return self::SUCCESS;
    }
}
