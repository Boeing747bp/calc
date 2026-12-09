<?php

namespace App\Repository;

use App\Entity\CommissionRate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CommissionRate>
 */
class CommissionRateRepository extends ServiceEntityRepository
{
    /** @var list<CommissionRate>|null */
    private ?array $sorted = null;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CommissionRate::class);
    }

    /**
     * @return list<CommissionRate>
     */
    public function findAllSorted(): array
    {
        return $this->sorted ??= $this->findBy([], ['marketplace' => 'ASC', 'category' => 'ASC']);
    }

    /**
     * @return array<string, list<array{category: string, percent: string, percent_max: ?string}>>
     */
    public function groupedByMarketplace(): array
    {
        $grouped = ['wb' => [], 'ozon' => []];

        foreach ($this->findAllSorted() as $rate) {
            $grouped[$rate->getMarketplace()][] = [
                'category' => $rate->getCategory(),
                'percent' => $rate->getPercent(),
                'percent_max' => $rate->getPercentMax(),
            ];
        }

        return $grouped;
    }
}
