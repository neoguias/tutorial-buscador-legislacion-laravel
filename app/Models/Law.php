<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Una norma importada del BOE. Sus artículos no están aquí, sino en Meilisearch.
 */
class Law extends Model
{
    protected $fillable = ['boe_id', 'short_name', 'title', 'rank', 'eli_url', 'consolidated_at', 'articles_count', 'imported_at'];

    protected function casts(): array
    {
        return [
            'consolidated_at' => 'datetime',
            'imported_at' => 'datetime',
            'articles_count' => 'integer',
        ];
    }

    /**
     * El texto consolidado de la norma en la web del BOE.
     */
    public function boeUrl(): string
    {
        return 'https://www.boe.es/buscar/act.php?id='.$this->boe_id;
    }
}
