<?php

declare(strict_types=1);

use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\MedicationCode;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * @param  list<array<int, string>>  $rows  Columnas por posición oficial (1 código, 2 nombre, 3 sección, 4 habilitado, 8 archivo RIPS, 12 capítulo).
 */
function sisproPage(int $total, array $rows, string $state = 's'): string
{
    $html = '<input type="hidden" name="__VIEWSTATE" id="v" value="'.$state.'&#43;" />Pág. <span>1</span> Items <span>'.$total.'</span><table><tr><th>Codigo</th></tr>';

    foreach ($rows as $row) {
        $html .= '<tr class="r">';

        for ($i = 0; $i < 22; $i++) {
            $html .= '<td align="left">'.htmlspecialchars($row[$i] ?? '').'&nbsp;</td>';
        }

        $html .= '</tr>';
    }

    return $html.'</table>';
}

function cupsRow(string $code, string $name, string $section, string $file, string $enabled = 'SI'): array
{
    return [1 => $code, 2 => $name, 3 => $section, 4 => $enabled, 8 => $file];
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['official_catalogs.minimum' => ['cie10' => 1, 'cups' => 1, 'cie11' => 1, 'medication' => 1]]);
});

test('CUPS sync reads every SISPRO page, maps the RIPS group and only deactivates what is no longer official', function (): void {
    CupsProcedure::query()->create(['code' => '890201', 'description' => 'Nombre viejo', 'group_code' => '01', 'service_code' => '328', 'is_active' => true]);
    CupsProcedure::query()->create(['code' => '999999', 'description' => 'Código inventado', 'group_code' => '01', 'is_active' => true]);

    Http::fake(['web.sispro.gov.co/*' => Http::sequence()
        ->push(sisproPage(7, []))
        ->push(sisproPage(7, [
            cupsRow('890201', 'CONSULTA DE PRIMERA VEZ POR MEDICINA GENERAL', 'SECCION 01 NO QUIRURGICOS', 'AC'),
            cupsRow('010101', 'PUNCION CISTERNAL, VIA LATERAL', 'SECCION 00 QUIRURGICOS', 'AP'),
            cupsRow('902210', 'HEMOGRAMA IV', 'SECCION 01 NO QUIRURGICOS', 'AP'),
            cupsRow('895100', 'ELECTROCARDIOGRAMA SOD', 'SECCION 01 NO QUIRURGICOS', 'AP', 'NO'),
        ], 'pagina1'))
        ->push(sisproPage(7, [
            cupsRow('601T01', 'TRASLADO ASISTENCIAL BASICO TERRESTRE PRIMARIO', 'SECCION 00 QUIRURGICOS', 'AT'),
            cupsRow('5DSB01', 'DERECHOS DE SALA DE OBSERVACION', 'SECCION 00 QUIRURGICOS', 'AT'),
            cupsRow('12505', 'CRANIECTOMIA SIN CERO INICIAL', 'SECCION 00 QUIRURGICOS', 'AP'),
        ])),
    ]);

    $this->artisan('clinica:sync-official-catalogs', ['catalog' => ['cups']])
        ->expectsOutputToContain('CUPS: 5 vigentes, 5 nuevos, 1 inactivados.')
        ->assertSuccessful();

    $cups = CupsProcedure::query()->get()->keyBy('code');

    expect($cups->keys()->all())->not->toContain('12505')
        ->and($cups['890201']->description)->toBe('CONSULTA DE PRIMERA VEZ POR MEDICINA GENERAL')
        ->and($cups['890201']->service_code)->toBe('328')
        ->and($cups['010101']->group_code)->toBe('04')
        ->and($cups['902210']->group_code)->toBe('02')
        ->and($cups['601T01']->group_code)->toBe('OS02')
        ->and($cups['5DSB01']->group_code)->toBe('OS03')
        ->and($cups['895100']->is_active)->toBeFalse()
        ->and($cups['999999']->is_active)->toBeFalse();

    // La página siguiente se pide con el estado de la anterior, no con el inicial.
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_ends_with((string) $request['__EVENTTARGET'], 'imgNext')
        && $request['__VIEWSTATE'] === 'pagina1+');
});

test('an incomplete or suspiciously small download changes nothing', function (): void {
    DiagnosisCode::query()->create(['system' => 'cie10', 'code' => 'I10X', 'description' => 'Hipertensión', 'is_active' => true]);
    $row = [1 => 'A000', 2 => 'COLERA', 4 => 'SI', 12 => 'INFECCIOSAS (A00-B99)'];

    Http::fake(['web.sispro.gov.co/*' => Http::sequence()
        ->push(sisproPage(2, []))->push(sisproPage(2, [$row]))->push(sisproPage(2, [$row]))
        ->push(sisproPage(1, []))->push(sisproPage(1, [$row])),
    ]);

    $this->artisan('clinica:sync-official-catalogs', ['catalog' => ['cie10']])
        ->expectsOutputToContain('SISPRO declaró 2 registros en CIE10 y se leyeron 1.')
        ->assertFailed();

    config(['official_catalogs.minimum.cie10' => 12000]);
    $this->artisan('clinica:sync-official-catalogs', ['catalog' => ['cie10']])
        ->expectsOutputToContain('No se cambió nada')
        ->assertFailed();

    expect(DiagnosisCode::query()->pluck('is_active', 'code')->all())->toBe(['I10X' => true]);
});

test('CUM rows are grouped by medicine and searchable by brand, and a dry run does not write', function (): void {
    $row = static fn (string $ingredient, string $amount): array => [
        'expedientecum' => '20048021', 'consecutivocum' => '3', 'producto' => 'CARDIK 160/5', 'cantidadcum' => '30',
        'principioactivo' => $ingredient, 'cantidad' => $amount, 'unidadmedida' => 'mg', 'formafarmaceutica' => 'TABLETA RECUBIERTA',
    ];

    Http::fake([
        'www.datos.gov.co/resource/i7cb-raxc.json*' => Http::response([$row('VALSARTAN', '160'), $row('AMLODIPINO', '5'), $row('VALSARTAN', '160')]),
        'www.datos.gov.co/resource/vgr4-gemg.json*' => Http::response([]),
    ]);

    $this->artisan('clinica:sync-official-catalogs', ['catalog' => ['medication'], '--dry-run' => true])->assertSuccessful();
    expect(MedicationCode::query()->count())->toBe(0);

    $this->artisan('clinica:sync-official-catalogs', ['catalog' => ['medication']])->assertSuccessful();
    $medication = MedicationCode::query()->sole();

    expect($medication->cum_code)->toBe('20048021-3')
        ->and($medication->dci_name)->toBe('AMLODIPINO + VALSARTAN')
        ->and($medication->concentration)->toBe('5 mg + 160 mg')
        ->and($medication->product_name)->toBe('CARDIK 160/5 x 30')
        ->and($medication->unit_measure)->toBe('TAB')
        ->and(MedicationCode::query()->search('valsartan cardik')->count())->toBe(1)
        ->and(MedicationCode::query()->search('valsartan cozaar')->count())->toBe(0);
});

test('CIE-11 sync keeps diagnoses and leaves out extension and functioning codes', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'who');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('SimpleTabulation-ICD-11-MMS-es.txt', "\u{FEFF}Code\tTitle\tClassKind\tChapterNo\n"
        ."\t\"Enfermedades del sistema circulatorio\"\tchapter\t11\n"
        ."BA00\t\"- - Hipertensión esencial [possible translation]\"\tcategory\t11\n"
        ."XM0AB1\t\"- Extensión\"\tcategory\tX\n"
        ."VA00\t\"- Funcionamiento\"\tcategory\tV\n");
    $zip->close();
    Http::fake(['icdcdn.who.int/*' => Http::response((string) file_get_contents($path))]);
    unlink($path);

    $this->artisan('clinica:sync-official-catalogs', ['catalog' => ['cie11']])->assertSuccessful();
    $code = DiagnosisCode::query()->sole();

    expect($code->code)->toBe('BA00')
        ->and($code->description)->toBe('Hipertensión esencial')
        ->and($code->chapter)->toBe('Enfermedades del sistema circulatorio');
});
