<?php

namespace App\Twig;

use App\Service\CategoryCatalog;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class RatesExtension extends AbstractExtension
{
    public function __construct(private readonly CategoryCatalog $catalog)
    {
    }

    public function getFilters(): array
    {
        return [new TwigFilter('group_by_subcategory', $this->groupBySubcategory(...))];
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('catalog_pretty', fn (string|float $value) => $this->catalog->pretty((string) $value))];
    }

    /**
     * @param list<array<string, ?string>> $subjects
     *
     * @return array<string, list<array<string, ?string>>>
     */
    private function groupBySubcategory(array $subjects): array
    {
        $groups = [];
        foreach ($subjects as $subject) {
            $groups[(string) $subject['subcategory']][] = $subject;
        }

        return $groups;
    }
}
