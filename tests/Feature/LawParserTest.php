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
 * El troceado del XML del BOE con bloques reales. De la Ley de Propiedad Horizontal, el preámbulo,
 * el capítulo I, el artículo primero, el octavo (derogado), el «CAPITULO III» mal etiquetado, una
 * disposición adicional que caducó el 3 de enero de 2025 y la que la sustituyó, que no trae fecha
 * de vigencia. De la LAU, el artículo 36 y una transitoria con tabla, y de la Ley de Consumidores,
 * el artículo 92, que tiene una redacción que entra en vigor el 25 de enero de 2027.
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
        $this->assertSame(['aprimero', 'da-2', 'segunda', 'a36', 'dtsegunda', 'a92'], $this->articles()->keys()->all());
    }

    public function test_a_derogated_article_that_only_says_so_is_left_out(): void
    {
        $xml = file_get_contents(base_path('tests/Fixtures/boe-texto.xml'));

        // El artículo octavo sigue en el XML, pero su redacción vigente solo dice «(Derogado).».
        $this->assertStringContainsString('<bloque id="aoctavo"', $xml);
        $this->assertArrayNotHasKey('aoctavo', $this->articles()->all());
    }

    public function test_a_wording_without_an_in_force_date_counts_from_its_publication(): void
    {
        // La disposición adicional primera se publicó el 3 de enero de 2025 sin fecha de vigencia.
        $this->assertArrayHasKey('da-2', $this->articles('2025-01-03')->all());
        $this->assertArrayNotHasKey('da-2', $this->articles('2025-01-02')->all());
    }

    public function test_a_provision_counts_until_its_expiry_date(): void
    {
        // La disposición adicional anterior caducó el 3 de enero de 2025: el día antes aún contaba.
        $this->assertArrayHasKey('da', $this->articles('2025-01-02')->all());
        $this->assertArrayNotHasKey('da', $this->articles('2025-01-03')->all());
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
