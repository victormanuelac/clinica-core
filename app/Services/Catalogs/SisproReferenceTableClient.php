<?php

declare(strict_types=1);

namespace App\Services\Catalogs;

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Lee una tabla de referencia completa del sitio público de SISPRO. El sitio no
 * ofrece API: es un formulario ASP.NET paginado, así que se conserva la sesión y
 * se comprueba que lo leído coincida con el total que declara la página.
 */
readonly class SisproReferenceTableClient
{
    private const string PAGER = 'ctl00$cntContenido$dpggrvTablaReferencia$';

    private const string PAGE_SIZE = '2000';

    private const int COLUMNS = 22;

    private const int MAX_PAGES = 40;

    /**
     * @return array<string, list<string>> Filas por código, con las 22 columnas oficiales.
     */
    public function fetch(string $table): array
    {
        $url = config('official_catalogs.sispro_url').'?Code='.rawurlencode($table);
        $http = Http::timeout((int) config('official_catalogs.timeout_seconds'))
            ->withOptions(['cookies' => new CookieJar])
            ->withUserAgent('Mozilla/5.0');

        $html = $http->get($url)->throw()->body();
        $total = $this->declaredTotal($html, $table);
        $html = $this->postBack($http, $url, $html, 'ddlPageSize');
        $rows = $this->rows($html);

        for ($page = 2; count($rows) < $total && $page <= self::MAX_PAGES; $page++) {
            $before = count($rows);
            $html = $this->postBack($http, $url, $html, 'imgNext');
            // `+` y no array_merge: los códigos numéricos son claves enteras y se renumerarían.
            $rows += $this->rows($html);

            if (count($rows) === $before) {
                break;
            }
        }

        if (count($rows) !== $total) {
            throw new RuntimeException(sprintf('SISPRO declaró %d registros en %s y se leyeron %d.', $total, $table, count($rows)));
        }

        return $rows;
    }

    private function declaredTotal(string $html, string $table): int
    {
        if (preg_match('/Items\s*(?:<[^>]+>\s*)*(\d+)/', $html, $match) !== 1) {
            throw new RuntimeException('SISPRO no devolvió la tabla '.$table.'.');
        }

        return (int) $match[1];
    }

    private function postBack(PendingRequest $http, string $url, string $html, string $control): string
    {
        $fields = [];
        preg_match_all('/<input[^>]*type="hidden"[^>]*>/', $html, $inputs);

        foreach ($inputs[0] as $input) {
            if (preg_match('/name="([^"]+)"/', $input, $name) === 1) {
                $fields[$name[1]] = preg_match('/value="([^"]*)"/', $input, $value) === 1 ? html_entity_decode($value[1]) : '';
            }
        }

        return $http->asForm()->post($url, [
            ...$fields,
            self::PAGER.'ddlPageSize' => self::PAGE_SIZE,
            '__EVENTTARGET' => self::PAGER.$control,
            '__EVENTARGUMENT' => '',
        ])->throw()->body();
    }

    /**
     * @return array<string, list<string>>
     */
    private function rows(string $html): array
    {
        $rows = [];

        foreach (explode('<tr', $html) as $chunk) {
            $cells = explode('</td>', $chunk);

            if (count($cells) !== self::COLUMNS + 1) {
                continue;
            }

            array_pop($cells);
            $values = array_map(static function (string $cell): string {
                $start = strpos($cell, '<td');
                $text = html_entity_decode(strip_tags($start === false ? $cell : substr($cell, $start)), ENT_QUOTES | ENT_HTML5);

                return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
            }, $cells);

            $rows[$values[1]] = $values;
        }

        return $rows;
    }
}
