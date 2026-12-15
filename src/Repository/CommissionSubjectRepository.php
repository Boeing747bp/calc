<?php

namespace App\Repository;

use Doctrine\DBAL\Connection;

/**
 * Read side of commission_subject and rates_source, which the rates updater fills.
 */
final class CommissionSubjectRepository
{
    private const FIELDS = 'category, subcategory, name, slug, percent, percent_fbs, percent_100, percent_300';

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
