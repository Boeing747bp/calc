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

        foreach ($this->rates->findAllSorted() as $rate) {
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

    /**
     * @param array<string, string|null> $category page of the parent category
     * @param array<string, string|null> $subject  row of commission_subject
     *
     * @param bool $disambiguate add the category path when the name or slug is repeated within the marketplace
     *
     * @return array<string, string|null>
     */
    public function subjectPage(array $category, array $subject, bool $disambiguate = false): array
    {
        $label = $category['label'];
        $name = $subject['name'];
        $percent = $this->pretty($subject['percent']);
        $fbs = $subject['percent_fbs'] !== null ? $this->pretty($subject['percent_fbs']) : null;
        $place = $category['category'];
        if ($subject['subcategory'] && $subject['subcategory'] !== $category['category']) {
            $place .= ' → '.$subject['subcategory'];
        }
        $heading = $disambiguate ? $name.' ('.$place.')' : $name;

        if ($category['code'] === 'ozon') {
            $nested = $subject['subcategory'] && $subject['subcategory'] !== $category['category'];
            $path = $category['category'].($nested ? ' → '.$subject['subcategory'] : '');
            $tiers = $subject['percent_100'] !== null && $subject['percent_300'] !== null
                ? $this->pretty($subject['percent_100']).'% до 100 ₽, '.$this->pretty($subject['percent_300']).'% от 101 до 300 ₽ и '.$percent.'% дороже 300 ₽'
                : $percent.'%';
            $lead = 'Комиссия Ozon для типа товара «'.$name.'» ('.$path.') на FBO: '.$tiers.'.'
                .($fbs !== null && $fbs !== $percent ? ' На FBS при цене выше 300 ₽ — '.$fbs.'%.' : ' На FBS ставка такая же.');
            $rateLabel = $percent.'%';
        } else {
            $lead = 'Комиссия Wildberries для предмета «'.$name.'» из раздела «'.$category['category'].'» — '.$percent.'% на FBO (склад WB)'
                .($fbs !== null ? ' и '.$fbs.'% на FBS (свой склад).' : '.');
            $rateLabel = $percent.'%';
        }

        return [
            'code' => $category['code'],
            'urlMarketplace' => $category['urlMarketplace'],
            'label' => $label,
            'category' => $category['category'],
            'categorySlug' => $category['slug'],
            'subject' => $name,
            'subcategory' => $subject['subcategory'],
            'slug' => $category['slug'],
            'subjectSlug' => $subject['slug'],
            'percent' => $subject['percent'],
            'percent_fbs' => $subject['percent_fbs'],
            'percent_100' => $subject['percent_100'],
            'percent_300' => $subject['percent_300'],
            'rateLabel' => $rateLabel,
            'title' => 'Комиссия '.$label.': '.$heading.' — '.$rateLabel,
            'description' => $lead.' Калькулятор прибыли с учётом логистики, рекламы и налога.',
            'h1' => 'Комиссия '.$label.': '.$heading,
            'lead' => $lead,
        ];
    }

    public function pretty(string $value): string
    {
        $formatted = number_format((float) $value, 2, ',', '');

        return rtrim(rtrim($formatted, '0'), ',');
    }
}
