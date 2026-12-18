<?php

namespace App\Service;

use App\Repository\CommissionSubjectRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Builds public/llms.txt: a plain-text map of the site for language models.
 */
final class LlmsTxt
{
    /** Fallback for the "updated" date when the database has no import history yet. */
    private const RATES_UPDATED = '2026-12-04';

    public function __construct(
        private readonly CategoryCatalog $catalog,
        private readonly GuideCatalog $guides,
        private readonly CommissionSubjectRepository $subjects,
        private readonly UrlGeneratorInterface $router,
        private readonly string $siteUrl,
    ) {
    }

    public function build(): string
    {
        $base = rtrim($this->siteUrl, '/');
        $url = fn (string $route, array $params = []): string => $base.$this->router->generate($route, $params, UrlGeneratorInterface::ABSOLUTE_PATH);
        $sources = $this->subjects->sources();
        $updated = $this->subjects->lastUpdate() ?? self::RATES_UPDATED;

        $lines = [
            '# WebNG Калькулятор',
            '',
            '> Бесплатный онлайн-калькулятор юнит-экономики для селлеров Wildberries и Ozon. Считает прибыль с одной продажи, маржу, цену безубыточности и цену под нужную маржу с учётом комиссии, логистики, выкупа, хранения, рекламы, эквайринга, УСН и НДС.',
            '',
            'Расчёт выполняется в браузере без регистрации. Комиссии взяты из открытых тарифов площадок и обновляются автоматически. В калькуляторе есть разбивка по схемам продаж: FBO, FBS, DBS, EDBS и C&C для Wildberries, FBO, FBS и RFBS для Ozon.',
            '',
            '## Основные страницы',
            '',
            '- [Главная страница]('.$url('calculator').'): калькулятор юнит-экономики Wildberries и Ozon',
            '- [Калькулятор прибыли Wildberries]('.$url('calculator_wb').'): расчёт прибыли с продажи на Wildberries',
            '- [Калькулятор прибыли Ozon]('.$url('calculator_ozon').'): расчёт прибыли с продажи на Ozon',
            '- [Статьи и инструкции]('.$url('guides').'): гайды по юнит-экономике, расходам, налогам и схемам продаж',
            '- [Политика конфиденциальности]('.$url('privacy').')',
            '',
            '## Статьи',
            '',
        ];

        foreach ($this->guides->all() as $guide) {
            $lines[] = sprintf('- [%s](%s)', $this->markdownText($guide['title']), $url('guide', ['slug' => $guide['slug']]));
            $lines[] = '  '.$this->markdownText($guide['description']);
        }

        foreach (['wb' => 'Wildberries', 'ozon' => 'Ozon'] as $code => $label) {
            $pages = $this->catalog->grouped()[$code] ?? [];
            if ($pages === []) {
                continue;
            }
            $lines[] = '';
            $lines[] = sprintf('## Комиссии %s по разделам', $label);
            $lines[] = '';
            foreach ($pages as $page) {
                $lines[] = sprintf(
                    '- [%s](%s): комиссия %s',
                    $this->markdownText($page['category']),
                    $url('category', ['marketplace' => $page['urlMarketplace'], 'slug' => $page['slug']]),
                    $page['rateLabel'],
                );
            }
        }

        $lines[] = '';
        $lines[] = '## Служебные файлы';
        $lines[] = '';
        $lines[] = '- [Карта сайта]('.$url('sitemap').'): полный список страниц, включая предметы Wildberries и типы товаров Ozon';
        $lines[] = '';
        $lines[] = '## Источники и актуальность';
        $lines[] = '';
        $lines[] = '- Комиссии Wildberries и Ozon обновлены '.$updated;
        foreach ($sources as $marketplace => $source) {
            $name = $marketplace === 'wb' ? 'Wildberries' : 'Ozon';
            $date = $source['valid_from'] ? ' от '.$source['valid_from'] : '';
            $lines[] = '- '.$name.$date.': [таблица тарифов]('.$source['source'].')';
        }
        $lines[] = '';

        return implode("\n", $lines);
    }

    private function markdownText(string $text): string
    {
        return str_replace(['[', ']'], ['\[', '\]'], str_replace(["\r", "\n"], ' ', $text));
    }
}
