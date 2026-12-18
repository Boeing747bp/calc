<?php

namespace App\Rates;

/**
 * Wildberries commission by subject from an open dataset.
 *
 * Understands the iseller.pro JSON dataset (license: free use with an active link to iseller.pro)
 * and CSV tables with subject_id, subject, category, FBO, FBS, DBS, EDBS and C&C columns
 * such as sellerlab.io/wb/komissii.csv.
 */
final class WbRatesSource
{
    private const MONTHS = [
        'января' => 1, 'февраля' => 2, 'марта' => 3, 'апреля' => 4, 'мая' => 5, 'июня' => 6,
        'июля' => 7, 'августа' => 8, 'сентября' => 9, 'октября' => 10, 'ноября' => 11, 'декабря' => 12,
    ];

    public function __construct(private readonly Downloader $downloader)
    {
    }

    /**
     * @return array{source: string, valid_from: ?string, rows: list<array<string, mixed>>}
     */
    public function load(string $url): array
    {
        $body = $this->downloader->fetch($url);
        $body = preg_replace('/^\xEF\xBB\xBF/', '', $body) ?? $body;

        $parsed = str_starts_with(ltrim($body), '{') ? $this->fromJson($body) : $this->fromCsv($body);

        return ['source' => $url] + $parsed;
    }

    /**
     * @return array{valid_from: ?string, rows: list<array<string, mixed>>}
     */
    private function fromJson(string $body): array
    {
        $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_array($data['rows'] ?? null)) {
            throw new \RuntimeException('Unexpected Wildberries JSON: no "rows".');
        }

        $rows = [];
        foreach ($data['rows'] as $item) {
            $rows[] = $this->row(
                $item['category'] ?? '',
                $item['subject'] ?? '',
                $item['subject_id'] ?? null,
                $item['fbo_pct'] ?? null,
                $item['fbs_pct'] ?? null,
                $item['dbs_pct'] ?? null,
                $item['edbs_pct'] ?? null,
                $item['cc_pct'] ?? null,
            );
        }

        return ['valid_from' => $this->russianDate((string) ($data['updated'] ?? '')), 'rows' => array_values(array_filter($rows))];
    }

    /**
     * @return array{valid_from: ?string, rows: list<array<string, mixed>>}
     */
    private function fromCsv(string $body): array
    {
        $lines = preg_split('/\r\n|\n|\r/', trim($body)) ?: [];
        $header = array_shift($lines) ?? '';
        $delimiter = substr_count($header, ';') > substr_count($header, ',') ? ';' : ',';
        $columns = array_map(fn (string $name) => mb_strtolower(trim($name)), str_getcsv($header, $delimiter, '"', ''));

        $index = [
            'id' => $this->column($columns, ['subject_id']),
            'name' => $this->column($columns, ['subject', 'предмет']),
            'category' => $this->column($columns, ['category', 'категория']),
            'fbo' => $this->column($columns, ['fbo_pct', 'fbo %', 'fbo']),
            'fbs' => $this->column($columns, ['fbs_pct', 'fbs %', 'fbs']),
            'dbs' => $this->column($columns, ['dbs_pct', 'dbs %', 'dbs']),
            'edbs' => $this->column($columns, ['edbs_pct', 'edbs %', 'edbs']),
            'cc' => $this->column($columns, ['c&c_pct', 'c&c %', 'c&c', 'cc_pct', 'cc %', 'cc']),
        ];
        if (array_filter(array_intersect_key($index, array_flip(['id', 'name', 'category', 'fbo', 'fbs'])), static fn (?int $position) => $position === null) !== []) {
            throw new \RuntimeException('Unexpected Wildberries CSV header: '.$header);
        }
        $snapshot = $this->column($columns, ['снимок', 'updated', 'date']);

        $rows = [];
        $validFrom = null;
        $cell = static fn (array $cells, ?int $position): mixed => $position === null ? null : ($cells[$position] ?? null);
        foreach ($lines as $line) {
            $cells = str_getcsv($line, $delimiter, '"', '');
            $rows[] = $this->row(
                $cell($cells, $index['category']) ?? '',
                $cell($cells, $index['name']) ?? '',
                $cell($cells, $index['id']),
                $cell($cells, $index['fbo']),
                $cell($cells, $index['fbs']),
                $cell($cells, $index['dbs']),
                $cell($cells, $index['edbs']),
                $cell($cells, $index['cc']),
            );
            if ($snapshot !== null && $validFrom === null && preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', trim($cells[$snapshot] ?? ''), $m)) {
                $validFrom = $m[3].'-'.$m[2].'-'.$m[1];
            }
        }

        return ['valid_from' => $validFrom, 'rows' => array_values(array_filter($rows))];
    }

    /**
     * @param list<string> $columns
     * @param list<string> $names
     */
    private function column(array $columns, array $names): ?int
    {
        foreach ($names as $name) {
            $position = array_search($name, $columns, true);
            if ($position !== false) {
                return $position;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(
        mixed $category,
        mixed $name,
        mixed $id,
        mixed $fbo,
        mixed $fbs,
        mixed $dbs = null,
        mixed $edbs = null,
        mixed $cc = null,
    ): ?array {
        $category = trim((string) $category);
        $name = trim((string) $name);
        $percent = RatesNumber::percent($fbo);
        if ($category === '' || $name === '' || $percent === null) {
            return null;
        }

        return [
            'category' => $category,
            'subcategory' => null,
            'name' => $name,
            'external_id' => is_numeric($id) ? (int) $id : null,
            'percent' => $percent,
            'percent_fbs' => RatesNumber::percent($fbs),
            'percent_dbs' => RatesNumber::percent($dbs),
            'percent_edbs' => RatesNumber::percent($edbs),
            'percent_cc' => RatesNumber::percent($cc),
            'percent_rfbs' => null,
            'percent_100' => null,
            'percent_300' => null,
        ];
    }

    private function russianDate(string $text): ?string
    {
        if (!preg_match('/(\d{1,2})\s+([а-я]+)\s+(\d{4})/u', mb_strtolower($text), $m) || !isset(self::MONTHS[$m[2]])) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $m[3], self::MONTHS[$m[2]], $m[1]);
    }
}
