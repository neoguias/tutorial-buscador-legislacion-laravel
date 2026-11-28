<?php

namespace App\Boe;

use Carbon\CarbonInterface;
use DOMXPath;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use SimpleXMLElement;

/**
 * Trocea el texto consolidado de una norma en sus artículos y disposiciones.
 *
 * El XML del BOE trae cada precepto en un <bloque> con todas sus redacciones, una <version> por
 * cada reforma. De cada bloque se queda con la redacción vigente hoy, sin las notas de las
 * reformas, y se salta los preceptos que ya no están en vigor.
 */
final class LawParser
{
    /** Las clases de párrafo que no son texto del precepto. */
    private const SKIPPED_CLASSES = ['articulo', 'capitulo_num', 'capitulo_tit', 'titulo_num', 'titulo_tit', 'seccion', 'firma_rey', 'firma_ministro'];

    /** Lo que queda de un precepto derogado o vaciado, que no es texto que buscar. */
    private const EMPTY_TEXTS = ['(derogado)', '(derogada)', '(suprimido)', 'sin contenido'];

    /**
     * @return list<array{block: string, label: string, heading: string, text: string}>
     */
    public function articles(string $xml, ?CarbonInterface $today = null): array
    {
        $document = simplexml_load_string($xml, options: LIBXML_NONET);

        if ($document === false || (string) ($document->status->code ?? '') !== '200') {
            throw new InvalidArgumentException('El BOE no ha devuelto un texto consolidado válido.');
        }

        $today = ($today ?? Carbon::today())->format('Ymd');
        $articles = [];

        foreach ($document->data->texto->bloque ?? [] as $block) {
            if ((string) $block['tipo'] !== 'precepto' || $this->hasExpired($block, $today)) {
                continue;
            }

            $version = $this->currentVersion($block, $today);
            $heading = $version?->xpath("p[@class='articulo']")[0] ?? null;

            // Sin la línea «Artículo 36. Fianza.» se trata de un título mal etiquetado como precepto.
            if ($heading === null) {
                continue;
            }

            $text = $this->text($version);

            // Los artículos derogados se quedan en el texto como «(Derogado).», sin nada más.
            if ($text === '' || in_array(mb_strtolower(rtrim($text, '.')), self::EMPTY_TEXTS, true)) {
                continue;
            }

            $label = $this->clean((string) $block['titulo']);

            $articles[] = [
                'block' => (string) $block['id'],
                'label' => $label,
                'heading' => $this->headingAfterLabel($this->clean(dom_import_simplexml($heading)->textContent), $label),
                'text' => $text,
            ];
        }

        return $articles;
    }

    /**
     * Un precepto con fecha de caducidad dejó de estar en vigor ese día. Si la fecha es futura,
     * todavía cuenta.
     */
    private function hasExpired(SimpleXMLElement $block, string $today): bool
    {
        $expiresOn = (string) ($block['fecha_caducidad'] ?? '');

        return $expiresOn !== '' && $expiresOn <= $today;
    }

    /**
     * La última redacción que ya está en vigor. El BOE incluye también las que entrarán en vigor
     * más adelante, cuando una reforma se publica con fecha de efecto futura. Algunas redacciones
     * no traen fecha de vigencia, y entonces cuenta la de su publicación.
     */
    private function currentVersion(SimpleXMLElement $block, string $today): ?SimpleXMLElement
    {
        $current = null;

        foreach ($block->version as $version) {
            $inForceFrom = (string) $version['fecha_vigencia'] ?: (string) $version['fecha_publicacion'];

            if ($inForceFrom !== '' && $inForceFrom <= $today) {
                $current = $version;
            }
        }

        return $current;
    }

    /**
     * Los párrafos y tablas de una redacción, uno por línea, sin el encabezado ni las notas de
     * las reformas, que van en <blockquote>.
     */
    private function text(SimpleXMLElement $version): string
    {
        $lines = [];

        foreach ($version->children() as $element) {
            $name = $element->getName();

            if ($name === 'p' && ! in_array((string) $element['class'], self::SKIPPED_CLASSES, true)) {
                $lines[] = $this->clean(dom_import_simplexml($element)->textContent);
            }

            if ($name === 'table') {
                foreach ($element->xpath('.//tr') as $row) {
                    $cells = array_map(fn ($cell) => $this->cellText($cell), $row->xpath('td|th'));
                    $lines[] = implode(' | ', array_filter($cells));
                }
            }
        }

        return implode("\n", array_filter($lines));
    }

    /**
     * «Artículo 36. Fianza.» se queda en «Fianza». Los artículos sin título, como «Artículo
     * noveno.», no tienen nada después del número.
     */
    private function headingAfterLabel(string $heading, string $label): string
    {
        if ($label !== '' && mb_stripos($heading, $label) === 0) {
            $heading = mb_substr($heading, mb_strlen($label));
        }

        return trim($heading, " .:\u{00A0}");
    }

    /**
     * El texto de una celda. Las celdas del BOE parten las líneas con <br/>, así que los trozos se
     * unen con un espacio para que «personas<br/>que convivan» no se quede en «personasque».
     */
    private function cellText(SimpleXMLElement $cell): string
    {
        $node = dom_import_simplexml($cell);
        $parts = [];

        foreach ((new DOMXPath($node->ownerDocument))->query('.//text()', $node) as $text) {
            $parts[] = $text->nodeValue;
        }

        return $this->clean(implode(' ', $parts));
    }

    private function clean(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
