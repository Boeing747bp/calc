<?php

namespace App\Controller;

use App\Repository\CommissionRateRepository;
use App\Service\CategoryCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

#[Cache(maxage: 3600, public: true)]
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

    #[Route('/', name: 'calculator')]
    public function index(Request $request, CommissionRateRepository $rates, CategoryCatalog $catalog): Response
    {
        return $this->render('calculator/index.html.twig', [
            'marketplaces' => self::MARKETPLACES,
            'rates' => $rates->groupedByMarketplace(),
            'catalog' => $catalog->grouped(),
            'input' => $this->inputFrom($request),
            'canonical' => $this->generateUrl('calculator', [], 0),
            'rates_updated' => self::RATES_UPDATED,
            'page' => [
                'title' => 'Калькулятор юнит-экономики Wildberries и Ozon',
                'description' => 'Калькулятор прибыли с продажи на Wildberries и Ozon: комиссия по разделу, логистика, хранение, реклама, налог и НДС. Цена безубыточности и цена под нужную маржу.',
                'h1' => 'Юнит-экономика товара',
                'lead' => 'В списке все разделы Wildberries на 4 декабря 2026 и основные категории Ozon с 28 августа 2026. У Wildberries в скобках вилка FBO по предметам раздела: в поле ставится нижняя граница, её можно поднять. У Ozon ставка зависит от цены: до 100 ₽, до 300 ₽ и дороже. Расчёт можно скачать или отправить ссылкой.',
            ],
        ]);
    }

    #[Route('/privacy', name: 'privacy')]
    public function privacy(): Response
    {
        return $this->render('privacy.html.twig', [
            'canonical' => $this->generateUrl('privacy', [], 0),
        ]);
    }

    #[Route('/{marketplace}/{slug}', name: 'category', requirements: ['marketplace' => 'wildberries|ozon', 'slug' => '[a-z0-9-]+'])]
    public function category(
        string $marketplace,
        string $slug,
        CommissionRateRepository $rates,
        CategoryCatalog $catalog,
    ): Response {
        $page = $catalog->find($marketplace, $slug);
        if ($page === null) {
            throw $this->createNotFoundException();
        }

        return $this->render('calculator/index.html.twig', [
            'marketplaces' => self::MARKETPLACES,
            'rates' => $rates->groupedByMarketplace(),
            'catalog' => $catalog->grouped(),
            'input' => $this->blankInput($page['code'], $page['category']),
            'canonical' => $this->generateUrl('category', ['marketplace' => $marketplace, 'slug' => $slug], 0),
            'rates_updated' => self::RATES_UPDATED,
            'page' => $page,
        ]);
    }

    #[Route('/sitemap.xml', name: 'sitemap')]
    public function sitemap(CategoryCatalog $catalog): Response
    {
        $urls = [$this->generateUrl('calculator', [], 0)];
        foreach ($catalog->pages() as $page) {
            $urls[] = $this->generateUrl('category', [
                'marketplace' => $page['urlMarketplace'],
                'slug' => $page['slug'],
            ], 0);
        }

        return new Response(
            $this->renderView('sitemap.xml.twig', ['urls' => $urls, 'lastmod' => self::RATES_UPDATED]),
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
