<?php

namespace App\Boe;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use SimpleXMLElement;

/**
 * La API de datos abiertos del BOE para la legislación consolidada: los datos de una norma y su
 * texto completo, con todas las redacciones que ha tenido cada artículo.
 *
 * @see https://www.boe.es/datosabiertos/documentos/APIconsolidada.pdf
 */
final class BoeClient
{
    private const BASE_URL = 'https://www.boe.es/datosabiertos/api/legislacion-consolidada/id/';

    /**
     * El título, el rango, la dirección ELI y la fecha de la última actualización de la norma.
     *
     * @return array{title: string, rank: string, eli_url: ?string, consolidated_at: ?string}
     */
    public function metadata(string $boeId): array
    {
        $xml = $this->parse($this->get($boeId, 'metadatos'));
        $data = $xml->data->metadatos ?? $xml->data;

        $updated = (string) ($data->fecha_actualizacion ?? '');

        return [
            'title' => trim((string) $data->titulo),
            'rank' => trim((string) $data->rango),
            'eli_url' => trim((string) ($data->url_eli ?? '')) ?: null,
            'consolidated_at' => preg_match('/^\d{8}T\d{6}Z$/', $updated) ? $updated : null,
        ];
    }

    /**
     * El texto consolidado en XML. Se guarda tal cual en storage/app/private/boe, para ver qué
     * llegó si algo no cuadra al importarlo.
     */
    public function text(string $boeId): string
    {
        $body = $this->get($boeId, 'texto');

        Storage::put("boe/{$boeId}.xml", $body);

        return $body;
    }

    private function get(string $boeId, string $resource): string
    {
        // El identificador acaba en la URL: solo se aceptan los de la forma BOE-A-1994-26003.
        if (! preg_match('/^BOE-A-\d{4}-\d{1,6}$/', $boeId)) {
            throw new InvalidArgumentException("«{$boeId}» no es un identificador del BOE.");
        }

        return Http::accept('application/xml')
            ->timeout(60)
            ->retry(2, 1000)
            ->get(self::BASE_URL.$boeId.'/'.$resource)
            ->throw()
            ->body();
    }

    private function parse(string $body): SimpleXMLElement
    {
        $xml = simplexml_load_string($body, options: LIBXML_NONET);

        if ($xml === false || (string) ($xml->status->code ?? '') !== '200') {
            throw new InvalidArgumentException('El BOE no ha devuelto una respuesta válida.');
        }

        return $xml;
    }
}
