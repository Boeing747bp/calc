<?php

namespace App\Service;

use App\Entity\CommissionRate;
use App\Repository\CommissionRateRepository;

final class CategoryCatalog
{
    private const URL_NAMES = [
        'wb' => 'wildberries',
        'ozon' => 'ozon',
    ];

    private const LABELS = [
        'wb' => 'Wildberries',
        'ozon' => 'Ozon',
    ];

    public function __construct(
        private readonly CommissionRateRepository $rates,
        private readonly CategorySlug $slugs,
    ) {
    }

    /**
     * @return array{wb: list<array<string, string|null>>, ozon: list<array<string, string|null>>}
     */
    public function grouped(): array
    {
        $grouped = ['wb' => [], 'ozon' => []];
        foreach ($this->pages() as $page) {
            $grouped[$page['code']][] = $page;
        }

        return $grouped;
    }

    /**
     * @return array<string, string|null>|null
     */
    public function find(string $urlMarketplace, string $slug): ?array
    {
        foreach ($this->pages() as $page) {
            if ($page['urlMarketplace'] === $urlMarketplace && $page['slug'] === $slug) {
                return $page;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, string|null>>
     */
    public function pages(): array
    {
        $used = ['wb' => [], 'ozon' => []];
        $pages = [];

        foreach ($this->rates->findBy([], ['marketplace' => 'ASC', 'category' => 'ASC']) as $rate) {
            $code = $rate->getMarketplace();
            if (!isset(self::URL_NAMES[$code])) {
                continue;
            }

            $slug = $this->uniqueSlug($used[$code], $this->slugs->slug($rate->getCategory()));
            $used[$code][$slug] = true;
            $pages[] = $this->page($rate, $slug);
        }

        return $pages;
    }

    /**
     * @param array<string, true> $used
     */
    private function uniqueSlug(array $used, string $slug): string
    {
        $candidate = $slug === '' ? 'kategoriya' : $slug;
        $suffix = 2;
        while (isset($used[$candidate])) {
            $candidate = $slug.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * @return array<string, string|null>
     */
    private function page(CommissionRate $rate, string $slug): array
    {
        $code = $rate->getMarketplace();
        $label = self::LABELS[$code];
        $low = $this->pretty($rate->getPercent());
        $high = $rate->getPercentMax() !== null ? $this->pretty($rate->getPercentMax()) : null;
        $range = $high !== null && $high !== $low ? $low.'–'.$high.'%' : $low.'%';
        $category = $rate->getCategory();

        if ($code === 'wb' && $high !== null && $high !== $low) {
            $lead = 'Комиссия Wildberries для раздела «'.$category.'» на FBO — от '.$low.'% до '.$high.'%. У предмета внутри раздела ставка своя. В калькуляторе стоит нижняя граница, её можно поднять.';
        } elseif ($code === 'ozon') {
            $lead = 'Комиссия Ozon для категории «'.$category.'» — '.$low.'% при цене выше 300 ₽. Ставка одинаковая для FBO и FBS. Логистика, хранение, реклама и налог в неё не входят.';
        } else {
            $lead = 'Комиссия '.$label.' для раздела «'.$category.'» — '.$range.'.';
        }

        return [
            'code' => $code,
            'urlMarketplace' => self::URL_NAMES[$code],
            'label' => $label,
            'category' => $category,
            'slug' => $slug,
            'percent' => $rate->getPercent(),
            'percent_max' => $rate->getPercentMax(),
            'rateLabel' => $range,
            'title' => 'Комиссия '.$label.': '.$category.' — '.$range,
            'description' => $lead,
            'h1' => 'Комиссия '.$label.': '.$category,
            'lead' => $lead,
        ];
    }

    private function pretty(string $value): string
    {
        $formatted = number_format((float) $value, 2, ',', '');

        return rtrim(rtrim($formatted, '0'), ',');
    }
}
