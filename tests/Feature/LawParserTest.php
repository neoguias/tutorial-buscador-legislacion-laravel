<?php

namespace Tests\Feature;

use App\Boe\BoeClient;
use App\Boe\LawParser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * El troceado del XML del BOE con bloques reales: el preámbulo y el capítulo I de la Ley de
 * Propiedad Horizontal, dos de sus artículos, su «CAPITULO III» mal etiquetado y una disposición
 * caducada, el artículo 36 y una transitoria con tabla de la LAU y el artículo 92 de la Ley de
 * Consumidores, que tiene una redacción que entra en vigor el 25 de enero de 2027.
 */
class LawParserTest extends TestCase
{
    private function articles(string $date = '2026-11-28'): Collection
    {
        $xml = file_get_contents(base_path('tests/Fixtures/boe-texto.xml'));

        return collect((new LawParser)->articles($xml, Carbon::parse($date)))->keyBy('block');
    }

    public function test_it_keeps_only_the_articles_in_force(): void
    {
        $this->assertSame(['aprimero', 'segunda', 'a36', 'dtsegunda', 'a92'], $this->articles()->keys()->all());
    }

    public function test_it_splits_the_label_and_the_heading(): void
    {
        $articles = $this->articles();

        $this->assertSame('Artículo 36', $articles['a36']['label']);
        $this->assertSame('Fianza', $articles['a36']['heading']);
        $this->assertSame('Artículo primero', $articles['aprimero']['label']);
        $this->assertSame('', $articles['aprimero']['heading']);
    }

    public function test_it_takes_the_current_wording_without_the_reform_notes(): void
    {
        $text = $this->articles()['aprimero']['text'];

        // El párrafo de los locales lo añadió la reforma de 1999; la nota de esa reforma no se guarda.
        $this->assertStringContainsString('A efectos de esta Ley tendrán también la consideración de locales', $text);
        $this->assertStringNotContainsString('Se modifica por', $text);
    }

    public function test_a_wording_with_a_future_date_waits_until_it_comes_into_force(): void
    {
        $newParagraph = 'solo se aplicarán los artículos 3, 4 y 59 bis';

        $this->assertStringNotContainsString($newParagraph, $this->articles('2026-11-28')['a92']['text']);
        $this->assertStringContainsString($newParagraph, $this->articles('2027-01-25')['a92']['text']);
    }

    public function test_tables_become_one_line_per_row(): void
    {
        $text = $this->articles()['dtsegunda']['text'];

        $this->assertStringContainsString('Número de personas que convivan en la vivienda arrendada | Límite en número de veces el salario mínimo interprofesional', $text);
        $this->assertStringContainsString('1 ó 2 | 2,5', $text);
    }

    public function test_the_client_only_accepts_boe_identifiers(): void
    {
        Http::fake();

        $this->expectException(InvalidArgumentException::class);

        (new BoeClient)->text('../../config/app');
    }
}
