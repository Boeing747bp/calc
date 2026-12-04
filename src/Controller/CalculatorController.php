<?php

namespace App\Controller;

use App\Repository\CommissionRateRepository;
use App\Service\CategoryCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CalculatorController extends AbstractController
{
    private const MARKETPLACES = [
        'wb' => 'Wildberries',
        'ozon' => 'Ozon',
    ];

    #[Route('/', name: 'calculator')]
    public function index(Request $request, CommissionRateRepository $rates, CategoryCatalog $catalog): Response
    {
        return $this->render('calculator/index.html.twig', [
            'marketplaces' => self::MARKETPLACES,
            'rates' => $rates->groupedByMarketplace(),
            'catalog' => $catalog->grouped(),
            'input' => $this->inputFrom($request),
            'canonical' => $this->generateUrl('calculator', [], 0),
            'page' => [
                'title' => 'Калькулятор юнит-экономики Wildberries и Ozon',
                'description' => 'Калькулятор прибыли с продажи на Wildberries и Ozon: комиссия по разделу, логистика, хранение, реклама и налог. Результат сразу, расчёт можно скачать.',
                'h1' => 'Юнит-экономика товара',
                'lead' => 'В списке все разделы Wildberries на 4 декабря 2026 и основные категории Ozon с 28 августа 2026. У Wildberries в скобках вилка FBO по предметам раздела: в поле ставится нижняя граница, её можно поднять. У Ozon ставка для цены дороже 300 ₽. Готовый расчёт скачивается файлом на ваш компьютер.',
            ],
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
            $this->renderView('sitemap.xml.twig', ['urls' => $urls]),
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

        return [
            'marketplace' => (string) $source->get('marketplace', 'wb'),
            'category' => trim((string) $source->get('category', '')),
            'price' => $this->number($source->get('price', '')),
            'cost' => $this->number($source->get('cost', '0')),
            'commission_percent' => $this->number($source->get('commission_percent', '')),
            'logistics' => $this->number($source->get('logistics', '0')),
            'storage' => $this->number($source->get('storage', '0')),
            'ads_percent' => $this->number($source->get('ads_percent', '0')),
            'tax_percent' => $this->number($source->get('tax_percent', '6')),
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
            'cost' => '0',
            'commission_percent' => '',
            'logistics' => '0',
            'storage' => '0',
            'ads_percent' => '0',
            'tax_percent' => '6',
        ];
    }

    private function number(mixed $value): string
    {
        $normalized = str_replace([' ', ','], ['', '.'], trim((string) $value));

        return $normalized === '' ? '' : $normalized;
    }
}
