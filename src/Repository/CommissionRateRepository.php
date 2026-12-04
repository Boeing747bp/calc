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
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CommissionRate::class);
    }

    /**
     * @return array<string, list<array{category: string, percent: string, percent_max: ?string}>>
     */
    public function groupedByMarketplace(): array
    {
        $grouped = ['wb' => [], 'ozon' => []];

        foreach ($this->findBy([], ['marketplace' => 'ASC', 'category' => 'ASC']) as $rate) {
            $grouped[$rate->getMarketplace()][] = [
                'category' => $rate->getCategory(),
                'percent' => $rate->getPercent(),
                'percent_max' => $rate->getPercentMax(),
            ];
        }

        return $grouped;
    }
}
