<?php

namespace App\Repository;

use Doctrine\DBAL\Connection;

/**
 * Read side of commission_subject and rates_source, which the rates updater fills.
 */
final class CommissionSubjectRepository
{
    private const FIELDS = 'category, subcategory, name, slug, percent, percent_fbs, percent_dbs, percent_edbs, percent_cc, percent_rfbs, percent_100, percent_300';

    /** @var array<string, array<string, ?string>>|null */
    private ?array $sources = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return list<array<string, ?string>>
     */
    public function byCategory(string $marketplace, string $category): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT '.self::FIELDS.' FROM commission_subject WHERE marketplace = ? AND category = ? ORDER BY subcategory, name',
            [$marketplace, $category],
        );
    }

    /**
     * @return array<string, ?string>|null
     */
    public function find(string $marketplace, string $category, string $slug): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::FIELDS.' FROM commission_subject WHERE marketplace = ? AND category = ? AND slug = ?',
            [$marketplace, $category, $slug],
        );

        return $row === false ? null : $row;
    }

    /**
     * Rate spread of a category: number of subjects and percent stats.
     *
     * @return array{count: int, avg: float, min: float, max: float}
     */
    public function categoryStats(string $marketplace, string $category): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT COUNT(*) AS cnt, AVG(percent) AS avg_percent, MIN(percent) AS min_percent, MAX(percent) AS max_percent
             FROM commission_subject WHERE marketplace = ? AND category = ?',
            [$marketplace, $category],
        );

        return [
            'count' => (int) ($row['cnt'] ?? 0),
            'avg' => (float) ($row['avg_percent'] ?? 0),
            'min' => (float) ($row['min_percent'] ?? 0),
            'max' => (float) ($row['max_percent'] ?? 0),
        ];
    }

    /**
     * Categories with the most subjects, for internal linking blocks.
     *
     * @return list<array{marketplace: string, category: string, count: int}>
     */
    public function topCategories(int $limit = 10): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT marketplace, category, COUNT(*) AS cnt FROM commission_subject
             GROUP BY marketplace, category ORDER BY cnt DESC, category ASC LIMIT '.(int) $limit,
        );

        return array_map(static fn (array $row): array => [
            'marketplace' => (string) $row['marketplace'],
            'category' => (string) $row['category'],
            'count' => (int) $row['cnt'],
        ], $rows);
    }

    /**
     * Subject names that have to be shown with their category or subcategory
     * to keep titles and H1 unique: names and slugs repeated within a marketplace.
     *
     * @return array<string, true>
     */
    public function ambiguousNames(string $marketplace): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT name FROM commission_subject WHERE marketplace = ? GROUP BY name HAVING COUNT(*) > 1
             UNION
             SELECT s.name FROM commission_subject s
             WHERE s.marketplace = ? AND s.slug IN (
                 SELECT slug FROM commission_subject WHERE marketplace = ? GROUP BY slug HAVING COUNT(*) > 1
             )',
            [$marketplace, $marketplace, $marketplace],
        );

        $names = [];
        foreach ($rows as $row) {
            $names[(string) $row['name']] = true;
        }

        return $names;
    }

    /**
     * @return list<array{marketplace: string, category: string, slug: string}>
     */
    public function slugs(): array
    {
        return $this->connection->fetchAllAssociative('SELECT marketplace, category, slug FROM commission_subject ORDER BY marketplace, category, name');
    }

    /**
     * @return array<string, array<string, ?string>> marketplace => valid_from, imported_at, source
     */
    public function sources(): array
    {
        if ($this->sources === null) {
            $this->sources = [];
            foreach ($this->connection->fetchAllAssociative('SELECT marketplace, valid_from, imported_at, source FROM rates_source') as $row) {
                $this->sources[$row['marketplace']] = $row;
            }
        }

        return $this->sources;
    }

    /** Day of the latest import, for sitemap lastmod and dateModified. */
    public function lastUpdate(): ?string
    {
        $dates = array_filter(array_map(fn (array $row) => $row['imported_at'], $this->sources()));

        return $dates ? substr(max($dates), 0, 10) : null;
    }
}
