<?php

namespace App\Rates;

use App\Service\CategorySlug;
use Doctrine\DBAL\Connection;

/**
 * Replaces the subjects of one marketplace and rebuilds its category rates from them.
 */
final class RatesImporter
{
    /** A table smaller than this is treated as broken: the real ones have 7–9 thousand rows. */
    private const MIN_ROWS = 3000;

    private const MIN_CATEGORIES = 15;

    /** Refuse an import that loses more than this share of the rows already in the database. */
    private const MAX_DROP = 0.3;

    private const INSERT_BATCH = 500;

    public function __construct(
        private readonly Connection $connection,
        private readonly CategorySlug $slugs,
    ) {
    }

    /**
     * @param array{source: string, valid_from: ?string, rows: list<array<string, mixed>>} $data
     *
     * @return array{status: string, rows: int, categories: int}
     */
    public function import(string $marketplace, array $data, bool $force = false, bool $dryRun = false): array
    {
        $rows = $this->withSlugs($data['rows']);
        $categories = $this->categoryRates($marketplace, $rows);
        $this->validate($marketplace, $rows, $categories, $force);

        $checksum = sha1(json_encode([$rows, $data['valid_from']], JSON_THROW_ON_ERROR));
        $previous = $this->connection->fetchAssociative('SELECT checksum FROM rates_source WHERE marketplace = ?', [$marketplace]);
        $summary = ['rows' => count($rows), 'categories' => count($categories)];

        if ($previous !== false && $previous['checksum'] === $checksum && !$force) {
            return ['status' => 'unchanged'] + $summary;
        }
        if ($dryRun) {
            return ['status' => 'dry-run'] + $summary;
        }

        $this->connection->transactional(function (Connection $db) use ($marketplace, $rows, $categories, $data, $checksum): void {
            $db->executeStatement('DELETE FROM commission_subject WHERE marketplace = ?', [$marketplace]);
            foreach (array_chunk($rows, self::INSERT_BATCH) as $chunk) {
                $this->insertSubjects($db, $marketplace, $chunk);
            }

            $db->executeStatement('DELETE FROM commission_rate WHERE marketplace = ?', [$marketplace]);
            foreach ($categories as $category => [$percent, $percentMax]) {
                $db->insert('commission_rate', [
                    'marketplace' => $marketplace,
                    'category' => $category,
                    'percent' => $percent,
                    'percent_max' => $percentMax,
                ]);
            }

            $db->executeStatement('DELETE FROM rates_source WHERE marketplace = ?', [$marketplace]);
            $db->insert('rates_source', [
                'marketplace' => $marketplace,
                'source' => mb_substr($data['source'], 0, 500),
                'valid_from' => $data['valid_from'],
                'imported_at' => date('Y-m-d H:i:s'),
                'checksum' => $checksum,
                'row_count' => count($rows),
            ]);
        });

        return ['status' => 'updated'] + $summary;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function withSlugs(array $rows): array
    {
        foreach ($rows as &$row) {
            $row['category'] = mb_substr($row['category'], 0, 120);
            $row['subcategory'] = $row['subcategory'] !== null ? mb_substr($row['subcategory'], 0, 160) : null;
            $row['name'] = mb_substr($row['name'], 0, 190);
        }
        unset($row);

        usort($rows, fn (array $a, array $b) => [$a['category'], $a['name'], (string) $a['subcategory']] <=> [$b['category'], $b['name'], (string) $b['subcategory']]);

        $used = [];
        foreach ($rows as &$row) {
            $base = mb_substr($this->slugs->slug($row['name']) ?: 'tovar', 0, 120);
            $slug = $base;
            if (isset($used[$row['category']][$slug]) && $row['subcategory'] !== null) {
                $slug = mb_substr($base.'-'.$this->slugs->slug($row['subcategory']), 0, 150);
            }
            $candidate = $slug;
            for ($suffix = 2; isset($used[$row['category']][$candidate]); $suffix++) {
                $candidate = $slug.'-'.$suffix;
            }
            $used[$row['category']][$candidate] = true;
            $row['slug'] = $candidate;
        }
        unset($row);

        return $rows;
    }

    /**
     * Wildberries categories show the FBO range of their subjects; an Ozon category shows the rate
     * most of its types have, because the calculator puts this number into the commission field.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, array{0: string, 1: ?string}>
     */
    private function categoryRates(string $marketplace, array $rows): array
    {
        $percents = [];
        foreach ($rows as $row) {
            $percents[$row['category']][] = $row['percent'];
        }

        $rates = [];
        foreach ($percents as $category => $values) {
            if ($marketplace === 'wb') {
                $low = min($values);
                $high = max($values);
                $rates[$category] = [$this->decimal($low), $high > $low ? $this->decimal($high) : null];
                continue;
            }

            $counts = array_count_values(array_map(fn (float $value) => $this->decimal($value), $values));
            uksort($counts, fn (string $a, string $b) => [$counts[$b], (float) $b] <=> [$counts[$a], (float) $a]);
            $rates[$category] = [(string) array_key_first($counts), null];
        }

        return $rates;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $categories
     */
    private function validate(string $marketplace, array $rows, array $categories, bool $force): void
    {
        if (count($rows) < self::MIN_ROWS || count($categories) < self::MIN_CATEGORIES) {
            throw new \RuntimeException(sprintf('%s: only %d rows in %d categories, the source looks broken.', $marketplace, count($rows), count($categories)));
        }

        $previous = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM commission_subject WHERE marketplace = ?', [$marketplace]);
        if (!$force && $previous > 0 && count($rows) < $previous * (1 - self::MAX_DROP)) {
            throw new \RuntimeException(sprintf('%s: %d rows instead of %d. Run with --force if this is expected.', $marketplace, count($rows), $previous));
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function insertSubjects(Connection $db, string $marketplace, array $rows): void
    {
        $columns = ['marketplace', 'category', 'subcategory', 'name', 'slug', 'external_id', 'percent', 'percent_fbs', 'percent_dbs', 'percent_edbs', 'percent_cc', 'percent_rfbs', 'percent_100', 'percent_300'];
        $placeholders = '('.implode(', ', array_fill(0, count($columns), '?')).')';
        $params = [];
        foreach ($rows as $row) {
            array_push(
                $params,
                $marketplace,
                $row['category'],
                $row['subcategory'],
                $row['name'],
                $row['slug'],
                $row['external_id'],
                $this->decimal($row['percent']),
                $this->decimalOrNull($row['percent_fbs']),
                $this->decimalOrNull($row['percent_dbs'] ?? null),
                $this->decimalOrNull($row['percent_edbs'] ?? null),
                $this->decimalOrNull($row['percent_cc'] ?? null),
                $this->decimalOrNull($row['percent_rfbs'] ?? null),
                $this->decimalOrNull($row['percent_100']),
                $this->decimalOrNull($row['percent_300']),
            );
        }

        $db->executeStatement(
            'INSERT INTO commission_subject ('.implode(', ', $columns).') VALUES '.implode(', ', array_fill(0, count($rows), $placeholders)),
            $params,
        );
    }

    private function decimal(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private function decimalOrNull(?float $value): ?string
    {
        return $value === null ? null : $this->decimal($value);
    }
}
