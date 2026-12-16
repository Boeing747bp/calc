<?php

namespace App\Service;

/**
 * Static guides for marketplace sellers. The article body lives in
 * templates/guides/{slug}.html.twig, while metadata is kept here so the
 * listing, sitemap and meta tags stay in sync.
 */
final class GuideCatalog
{
    private const GUIDES = [
        'kak-poschitat-yunit-ekonomiku' => [
            'title' => 'Как посчитать юнит-экономику товара на Wildberries и Ozon',
            'description' => 'Формула юнит-экономики и пошаговый расчёт прибыли с продажи на Wildberries и Ozon: комиссия, логистика, выкуп, реклама, налог и НДС.',
            'h1' => 'Как посчитать юнит-экономику товара на Wildberries и Ozon',
            'lead' => 'Юнит-экономика показывает, сколько денег остаётся с продажи одной единицы товара после всех расходов. Разбираем формулу и порядок расчёта, который использует калькулятор.',
            'updated' => '2026-12-16',
            'read' => '6 мин чтения',
        ],
        'rashody-sellera-wb-ozon' => [
            'title' => 'Какие расходы учитывать селлеру на Wildberries и Ozon в 2026 году',
            'description' => 'Все расходы продавца на маркетплейсах: комиссия, логистика, обратная логистика и невыкупы, хранение, реклама, эквайринг, налог и НДС.',
            'h1' => 'Какие расходы учитывать селлеру на Wildberries и Ozon в 2026 году',
            'lead' => 'Комиссия — только часть затрат. Собрали статьи расходов, которые влияют на прибыль с продажи, и объяснили, что уже учтено в калькуляторе, а что стоит добавить в себестоимость.',
            'updated' => '2026-12-16',
            'read' => '5 мин чтения',
        ],
        'nds-na-usn-2026' => [
            'title' => 'НДС на УСН с 2026 года для селлеров: ставки 5% и 7%',
            'description' => 'Как считать НДС на УСН в 2026 году при работе с Wildberries и Ozon: порог дохода 20 млн ₽, ставки 5% и 7%, отличие от УСН «доходы минус расходы».',
            'h1' => 'НДС на УСН с 2026 года для селлеров: ставки 5% и 7%',
            'lead' => 'Если доход продавца превышает порог, на УСН появляется НДС. Разбираем, как он влияет на цену, налог и прибыль в расчёте юнит-экономики.',
            'updated' => '2026-12-16',
            'read' => '4 мин чтения',
        ],
        'fbo-ili-fbs' => [
            'title' => 'FBO или FBS: что выгоднее и как сравнить в калькуляторе',
            'description' => 'Чем отличаются схемы FBO и FBS на Wildberries и Ozon, как разная комиссия и логистика влияют на прибыль и как сравнить варианты в калькуляторе.',
            'h1' => 'FBO или FBS: что выгоднее и как сравнить в калькуляторе',
            'lead' => 'На FBO товар хранится на складе площадки, на FBS — у продавца. В статье — как выбрать схему и какие цифры подставить в калькулятор, чтобы сравнение было честным.',
            'updated' => '2026-12-16',
            'read' => '5 мин чтения',
        ],
    ];

    /**
     * @return array<string, array<string, string>>
     */
    public function all(): array
    {
        $guides = [];
        foreach (self::GUIDES as $slug => $guide) {
            $guides[$slug] = ['slug' => $slug] + $guide;
        }

        return $guides;
    }

    /**
     * @return array<string, string>|null
     */
    public function find(string $slug): ?array
    {
        if (!isset(self::GUIDES[$slug])) {
            return null;
        }

        return ['slug' => $slug] + self::GUIDES[$slug];
    }
}
