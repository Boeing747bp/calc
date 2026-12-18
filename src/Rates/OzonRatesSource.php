<?php

namespace App\Rates;

/**
 * Ozon commission by product type from the official "Таблица категорий для расчёта вознаграждения".
 */
final class OzonRatesSource
{
    /** The knowledge base page links the current table; it is often behind an anti-bot check. */
    public const INDEX_PAGE = 'https://seller-edu.ozon.ru/commissions-tariffs/commissions-tariffs-ozon/full-list';

    private const LINK_PATTERN = '#https://cdn\.ozone\.ru/s3/ozon-disk-api/Seller-edu/files/commissions-tariffs/commissions/[^"\'\s<>)]+\.xlsx#i';

    public function __construct(
        private readonly Downloader $downloader,
        private readonly XlsxReader $xlsx,
    ) {
    }

    /**
     * Newest table link found on the knowledge base page, or null when the page cannot be read.
     */
    public function discover(): ?string
    {
        try {
            $html = $this->downloader->fetch(self::INDEX_PAGE, 30);
        } catch (\RuntimeException) {
            return null;
        }

        $best = null;
        $bestDate = '';
        preg_match_all(self::LINK_PATTERN, $html, $matches);
        foreach (array_unique($matches[0]) as $url) {
            $name = mb_strtolower(rawurldecode(basename($url)));
            if (!preg_match('/(вознагра|voznagra)/u', $name) || preg_match('/(селект|select)/u', $name)) {
                continue;
            }
            $date = $this->dateFromName($url) ?? '';
            if ($best === null || $date > $bestDate) {
                $best = $url;
                $bestDate = $date;
            }
        }

        return $best;
    }

    /**
     * @return array{source: string, valid_from: ?string, rows: list<array<string, mixed>>}
     */
    public function load(string $location): array
    {
        $isUrl = preg_match('#^https?://#', $location) === 1;
        $path = $isUrl ? $this->downloader->fetchToFile($location) : $location;
        if (!is_file($path)) {
            throw new \RuntimeException('File not found: '.$location);
        }

        try {
            $rows = $this->parse($path);
        } finally {
            if ($isUrl) {
                @unlink($path);
            }
        }

        return ['source' => $location, 'valid_from' => $this->dateFromName($location), 'rows' => $rows];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parse(string $path): array
    {
        $groups = null;
        $columns = null;
        $rows = [];

        foreach ($this->xlsx->rows($path) as $cells) {
            if ($columns === null) {
                if (in_array('FBO', $cells, true)) {
                    $groups = $cells;
                } elseif (in_array('Основная категория', $cells, true)) {
                    $columns = $this->columns($groups ?? [], $cells);
                }
                continue;
            }

            $category = $cells[$columns['category']] ?? '';
            $name = $cells[$columns['name']] ?? '';
            $percent = RatesNumber::percent($cells[$columns['fbo'][2]] ?? '', true);
            if ($category === '' || $name === '' || $percent === null) {
                continue;
            }

            $rows[] = [
                'category' => $category,
                'subcategory' => ($cells[$columns['subcategory']] ?? '') ?: null,
                'name' => $name,
                'external_id' => null,
                'percent' => $percent,
                'percent_fbs' => $columns['fbs'] ? RatesNumber::percent($cells[$columns['fbs'][2]] ?? '', true) : null,
                'percent_dbs' => null,
                'percent_edbs' => null,
                'percent_cc' => null,
                'percent_rfbs' => $columns['rfbs'] ? RatesNumber::percent($cells[$columns['rfbs']] ?? '', true) : null,
                'percent_100' => RatesNumber::percent($cells[$columns['fbo'][0]] ?? '', true),
                'percent_300' => RatesNumber::percent($cells[$columns['fbo'][1]] ?? '', true),
            ];
        }

        if ($columns === null) {
            throw new \RuntimeException('No header with "Основная категория" in the Ozon table.');
        }

        return $rows;
    }

    /**
     * Locates the columns by their titles: the schemes are merged cells in the first header row,
     * price tiers are in the second one, and Ozon adds schemes from time to time.
     *
     * @param array<string, string> $groups
     * @param array<string, string> $titles
     *
     * @return array{category: string, subcategory: string, name: string, fbo: list<string>, fbs: ?list<string>, rfbs: ?string}
     */
    private function columns(array $groups, array $titles): array
    {
        $find = static fn (string $title): ?string => array_search($title, $titles, true) ?: null;
        $category = $find('Основная категория');
        $subcategory = $find('Категория');
        $name = $find('Тип товара');
        $fbo = $this->tiers($groups, $titles, 'FBO');
        if ($category === null || $subcategory === null || $name === null || $fbo === null) {
            throw new \RuntimeException('Unexpected Ozon table header.');
        }

        return [
            'category' => $category,
            'subcategory' => $subcategory,
            'name' => $name,
            'fbo' => $fbo,
            'fbs' => $this->tiers($groups, $titles, 'FBS'),
            'rfbs' => $this->schemeColumn($groups, 'RFBS'),
        ];
    }

    /**
     * First column of a merged scheme group: RFBS has a single rate without price tiers.
     *
     * @param array<string, string> $groups
     */
    private function schemeColumn(array $groups, string $scheme): ?string
    {
        foreach ($groups as $column => $title) {
            $normalized = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
            if ($normalized === $scheme) {
                return $column;
            }
        }

        return null;
    }

    /**
     * @param array<string, string> $groups
     * @param array<string, string> $titles
     *
     * @return list<string>|null columns for "до 100", "свыше 100 до 300" and "свыше 300"
     */
    private function tiers(array $groups, array $titles, string $scheme): ?array
    {
        $start = array_search($scheme, $groups, true);
        if ($start === false) {
            return null;
        }

        $starts = array_map([$this, 'columnNumber'], array_keys(array_filter($groups, fn ($value) => $value !== '')));
        sort($starts);
        $from = $this->columnNumber($start);
        $to = PHP_INT_MAX;
        foreach ($starts as $number) {
            if ($number > $from) {
                $to = $number;
                break;
            }
        }

        $found = [null, null, null];
        foreach ($titles as $column => $title) {
            $number = $this->columnNumber($column);
            if ($number < $from || $number >= $to) {
                continue;
            }
            $title = mb_strtolower(preg_replace('/\s+/u', ' ', $title) ?? '');
            if (str_contains($title, 'до 100') && !str_contains($title, 'свыше')) {
                $found[0] = $column;
            } elseif (str_contains($title, 'до 300')) {
                $found[1] = $column;
            } elseif (str_contains($title, 'свыше 300')) {
                $found[2] = $column;
            }
        }

        return in_array(null, $found, true) ? null : $found;
    }

    private function columnNumber(string $column): int
    {
        $number = 0;
        foreach (str_split(strtoupper($column)) as $letter) {
            $number = $number * 26 + ord($letter) - 64;
        }

        return $number;
    }

    /** "..._07102026_1791447755.xlsx" means the table is in force from 7 October 2026. */
    private function dateFromName(string $location): ?string
    {
        $name = rawurldecode(basename($location));
        if (!preg_match('/_(\d{2})(\d{2})(20\d{2})(?:[-_.]|$)/', $name, $m) || !checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }

        return $m[3].'-'.$m[2].'-'.$m[1];
    }
}
