<?php

namespace App\Controller;

use App\Repository\CommissionRateRepository;
use App\Repository\CommissionSubjectRepository;
use App\Service\CategoryCatalog;
use App\Service\GuideCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

class CalculatorController extends AbstractController
{
    private const MARKETPLACES = [
        'wb' => 'Wildberries',
        'ozon' => 'Ozon',
    ];

    /** Date of the commission tables shown on the pages. */
    private const RATES_UPDATED = '2026-12-04';

    /** Special USN VAT rates without input VAT deduction. */
    private const VAT_RATES = ['0', '5', '7'];

    public function __construct(
        private readonly CommissionRateRepository $rates,
        private readonly CommissionSubjectRepository $subjects,
        private readonly CategoryCatalog $catalog,
        private readonly GuideCatalog $guides,
    ) {
    }

    #[Route('/', name: 'calculator')]
    public function index(Request $request): Response
    {
        $sources = $this->subjects->sources();

        return $this->renderCalculator($this->inputFrom($request), $this->generateUrl('calculator', [], 0), [
            'type' => 'home',
            'title' => 'WebNG Калькулятор — юнит-экономика Wildberries и Ozon',
            'description' => 'Посчитайте прибыль с одной продажи на Wildberries и Ozon: комиссия по разделу и предмету, логистика, выкуп, реклама, налог и НДС. Сразу видно маржу, цену безубыточности и цену под нужную маржу.',
            'h1' => 'Калькулятор юнит-экономики Wildberries и Ozon',
            'lead' => sprintf(
                'Введите цену и себестоимость — увидите, сколько денег останется с одной продажи после комиссии, логистики, рекламы и налога. В списке есть все разделы Wildberries%s и основные категории Ozon%s. Для Wildberries в скобках показана вилка FBO по предметам раздела: в поле подставляется нижняя граница, её можно поднять. Точную ставку своего предмета ищите на странице раздела. Расчёт считается прямо в браузере — его можно скачать в CSV или отправить ссылкой.',
                $this->dateSuffix($sources['wb']['valid_from'] ?? null, ' на '),
                $this->dateSuffix($sources['ozon']['valid_from'] ?? null, ' с '),
            ),
        ]);
    }

    #[Route('/privacy', name: 'privacy')]
    public function privacy(): Response
    {
        return $this->render('privacy.html.twig', [
            'canonical' => $this->generateUrl('privacy', [], 0),
            'page_type' => 'privacy',
            'page_marketplace' => '',
        ]);
    }

    #[Route('/kalkulyator-pribyli-wildberries', name: 'calculator_wb', defaults: ['marketplace' => 'wb'])]
    #[Route('/kalkulyator-pribyli-ozon', name: 'calculator_ozon', defaults: ['marketplace' => 'ozon'])]
    public function marketplaceCalculator(string $marketplace): Response
    {
        $pages = [
            'wb' => [
                'type' => 'marketplace',
                'code' => 'wb',
                'urlMarketplace' => 'wildberries',
                'label' => 'Wildberries',
                'category' => '',
                'title' => 'Калькулятор прибыли на Wildberries — рассчитать юнит-экономику',
                'description' => 'Рассчитайте прибыль с продажи товара на Wildberries: комиссия по предмету, логистика, выкуп, хранение, реклама, эквайринг и налог. Сразу видно маржу, цену безубыточности и цену под нужную маржу.',
                'h1' => 'Калькулятор прибыли на Wildberries',
                'lead' => 'Подставьте цену и себестоимость — калькулятор покажет, сколько останется с одной продажи после комиссии, логистики, рекламы, эквайринга и налога. Все разделы Wildberries уже в списке: ставка подтягивается сама, а точную ставку конкретного предмета можно посмотреть на странице раздела.',
                'landing' => true,
            ],
            'ozon' => [
                'type' => 'marketplace',
                'code' => 'ozon',
                'urlMarketplace' => 'ozon',
                'label' => 'Ozon',
                'category' => '',
                'title' => 'Калькулятор прибыли на Ozon — рассчитать юнит-экономику',
                'description' => 'Посчитайте прибыль с продажи на Ozon: комиссия по категории и типу товара с учётом цены, логистика, хранение, реклама, налог и НДС на УСН. Узнайте маржу, безубыточную цену и цену под цель.',
                'h1' => 'Калькулятор прибыли на Ozon',
                'lead' => 'Введите цену и себестоимость, чтобы увидеть чистую прибыль с одной продажи на Ozon. Комиссия зависит от категории, типа товара и цены, а логистика, хранение, реклама, эквайринг и налог считаются вместе с ней. Если подходите под программу Fashion, отметьте это галочкой — ставка станет 27%.',
                'landing' => true,
            ],
        ];
        $page = $pages[$marketplace];
        $route = $marketplace === 'wb' ? 'calculator_wb' : 'calculator_ozon';

        return $this->renderCalculator($this->blankInput($marketplace, ''), $this->generateUrl($route, [], 0), $page);
    }

    #[Route('/guides', name: 'guides')]
    public function guides(): Response
    {
        return $this->render('guides/index.html.twig', [
            'guides' => $this->guides->all(),
            'top_categories' => $this->topCategories(),
            'canonical' => $this->generateUrl('guides', [], 0),
            'page_type' => 'guides',
            'page_marketplace' => '',
        ]);
    }

    #[Route('/guides/{slug}', name: 'guide', requirements: ['slug' => '[a-z0-9-]+'])]
    public function guide(string $slug): Response
    {
        $guide = $this->guides->find($slug);
        if ($guide === null) {
            throw $this->createNotFoundException();
        }

        $others = $this->guides->all();
        unset($others[$slug]);

        return $this->render('guides/'.$slug.'.html.twig', [
            'guide' => $guide,
            'guides' => $others,
            'top_categories' => $this->topCategories(),
            'canonical' => $this->generateUrl('guide', ['slug' => $slug], 0),
            'page_type' => 'guide',
            'page_marketplace' => '',
        ]);
    }

    #[Route('/{marketplace}/{slug}', name: 'category', requirements: ['marketplace' => 'wildberries|ozon', 'slug' => '[a-z0-9-]+'])]
    public function category(string $marketplace, string $slug): Response
    {
        $page = $this->catalog->find($marketplace, $slug);
        if ($page === null) {
            throw $this->createNotFoundException();
        }

        return $this->renderCalculator(
            $this->blankInput($page['code'], $page['category']),
            $this->generateUrl('category', ['marketplace' => $marketplace, 'slug' => $slug], 0),
            $page,
            [
                'subjects' => $this->subjects->byCategory($page['code'], $page['category']),
                'stats' => $this->subjects->categoryStats($page['code'], $page['category']),
            ],
        );
    }

    #[Route('/{marketplace}/{slug}/{subject}', name: 'subject', requirements: ['marketplace' => 'wildberries|ozon', 'slug' => '[a-z0-9-]+', 'subject' => '[a-z0-9-]+'])]
    public function subject(string $marketplace, string $slug, string $subject): Response
    {
        $category = $this->catalog->find($marketplace, $slug);
        $row = $category !== null ? $this->subjects->find($category['code'], $category['category'], $subject) : null;
        if ($row === null) {
            throw $this->createNotFoundException();
        }

        $ambiguous = $this->subjects->ambiguousNames($category['code']);
        $page = $this->catalog->subjectPage($category, $row, isset($ambiguous[$row['name']]));
        $siblings = $this->subjects->byCategory($category['code'], $category['category']);
        if ($row['subcategory'] !== null) {
            $siblings = array_values(array_filter($siblings, fn (array $item) => $item['subcategory'] === $row['subcategory']));
        }

        return $this->renderCalculator(
            $this->blankInput($page['code'], $page['category']),
            $this->generateUrl('subject', ['marketplace' => $marketplace, 'slug' => $slug, 'subject' => $subject], 0),
            $page,
            [
                'subjects' => $siblings,
                'category_page' => $category,
                'stats' => $this->subjects->categoryStats($page['code'], $page['category']),
            ],
        );
    }

    #[Route('/sitemap.xml', name: 'sitemap')]
    #[Cache(maxage: 3600, public: true)]
    public function sitemap(): Response
    {
        $urls = [
            $this->generateUrl('calculator', [], 0),
            $this->generateUrl('calculator_wb', [], 0),
            $this->generateUrl('calculator_ozon', [], 0),
            $this->generateUrl('guides', [], 0),
        ];
        foreach ($this->guides->all() as $slug => $guide) {
            $urls[] = $this->generateUrl('guide', ['slug' => $slug], 0);
        }
        $slugs = [];
        foreach ($this->catalog->pages() as $page) {
            $urls[] = $this->generateUrl('category', [
                'marketplace' => $page['urlMarketplace'],
                'slug' => $page['slug'],
            ], 0);
            $slugs[$page['code']][$page['category']] = [$page['urlMarketplace'], $page['slug']];
        }
        foreach ($this->subjects->slugs() as $row) {
            if (!isset($slugs[$row['marketplace']][$row['category']])) {
                continue;
            }
            [$urlMarketplace, $categorySlug] = $slugs[$row['marketplace']][$row['category']];
            $urls[] = $this->generateUrl('subject', [
                'marketplace' => $urlMarketplace,
                'slug' => $categorySlug,
                'subject' => $row['slug'],
            ], 0);
        }

        return new Response(
            $this->renderView('sitemap.xml.twig', ['urls' => $urls, 'lastmod' => $this->ratesUpdated()]),
            200,
            ['Content-Type' => 'application/xml; charset=UTF-8'],
        );
    }

    #[Route('/robots.txt', name: 'robots')]
    public function robots(): Response
    {
        $lines = "User-agent: *\nAllow: /\n\nSitemap: ".$this->generateUrl('sitemap', [], 0)."\n";

        return new Response($lines, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * @param array<string, string> $input
     * @param array<string, mixed> $page
     * @param array<string, mixed> $extra
     */
    private function renderCalculator(array $input, string $canonical, array $page, array $extra = []): Response
    {
        return $this->render('calculator/index.html.twig', [
            'marketplaces' => self::MARKETPLACES,
            'rates' => $this->rates->groupedByMarketplace(),
            'catalog' => $this->catalog->grouped(),
            'input' => $input,
            'canonical' => $canonical,
            'rates_updated' => $this->ratesUpdated(),
            'rates_sources' => $this->subjects->sources(),
            'guides' => $this->guides->all(),
            'page' => $page,
            'page_type' => $page['type'] ?? 'home',
            'page_marketplace' => $page['code'] ?? '',
        ] + $extra);
    }

    private function ratesUpdated(): string
    {
        return $this->subjects->lastUpdate() ?? self::RATES_UPDATED;
    }

    /**
     * Top category pages for internal linking blocks.
     *
     * @return list<array<string, mixed>>
     */
    private function topCategories(): array
    {
        $byKey = [];
        foreach ($this->subjects->topCategories(20) as $row) {
            $byKey[$row['marketplace'].'|'.$row['category']] = $row['count'];
        }

        $result = [];
        foreach ($this->catalog->pages() as $page) {
            $key = $page['code'].'|'.$page['category'];
            if (!isset($byKey[$key])) {
                continue;
            }
            $result[] = $page + ['subjects_count' => $byKey[$key]];
        }
        usort($result, static fn (array $a, array $b): int => $b['subjects_count'] <=> $a['subjects_count']);

        return array_slice($result, 0, 8);
    }

    private function dateSuffix(?string $date, string $preposition): string
    {
        if ($date === null) {
            return '';
        }
        $months = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return $preposition.$day.' '.$months[$month - 1].' '.$year;
    }

    /**
     * @return array<string, string>
     */
    private function inputFrom(Request $request): array
    {
        $source = $request->query;
        $vat = (string) $source->get('vat_percent', '0');

        return [
            'marketplace' => $source->get('marketplace') === 'ozon' ? 'ozon' : 'wb',
            'category' => trim((string) $source->get('category', '')),
            'price' => $this->number($source->get('price', '')),
            'cost' => $this->number($source->get('cost', '')),
            'commission_percent' => $this->number($source->get('commission_percent', '')),
            'logistics' => $this->number($source->get('logistics', '0')),
            'reverse_logistics' => $this->number($source->get('reverse_logistics', '0')),
            'buyout_percent' => $this->number($source->get('buyout_percent', '100')),
            'storage' => $this->number($source->get('storage', '0')),
            'ads_percent' => $this->number($source->get('ads_percent', '0')),
            'acquiring_percent' => $this->number($source->get('acquiring_percent', '1.5')),
            'tax_mode' => $source->get('tax_mode') === 'income_expense' ? 'income_expense' : 'income',
            'tax_percent' => $this->number($source->get('tax_percent', '6')),
            'vat_percent' => in_array($vat, self::VAT_RATES, true) ? $vat : '0',
            'fashion' => $source->get('fashion') === '1' ? '1' : '',
            'target_margin' => $this->number($source->get('target_margin', '20')),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function blankInput(string $marketplace, string $category): array
    {
        return [
            'marketplace' => $marketplace,
            'category' => $category,
            'price' => '',
            'cost' => '',
            'commission_percent' => '',
            'logistics' => '0',
            'reverse_logistics' => '0',
            'buyout_percent' => '100',
            'storage' => '0',
            'ads_percent' => '0',
            'acquiring_percent' => '1.5',
            'tax_mode' => 'income',
            'tax_percent' => '6',
            'vat_percent' => '0',
            'fashion' => '',
            'target_margin' => '20',
        ];
    }

    private function number(mixed $value): string
    {
        $normalized = str_replace([' ', ','], ['', '.'], trim((string) $value));

        return preg_match('/^-?\d+(\.\d+)?$/', $normalized) === 1 ? $normalized : '';
    }
}
