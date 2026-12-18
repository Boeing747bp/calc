<?php

namespace App\Service;

use App\Repository\CommissionSubjectRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Submits changed URLs to IndexNow (Bing, Yandex and other participating engines).
 *
 * @see https://www.indexnow.org/documentation
 */
final class IndexNow
{
    private const ENDPOINT = 'https://api.indexnow.org/indexnow';
    private const BATCH_SIZE = 10000;
    private const USER_AGENT = 'Mozilla/5.0 (compatible; calc.webng.pro indexnow)';

    public function __construct(
        private readonly CategoryCatalog $catalog,
        private readonly GuideCatalog $guides,
        private readonly CommissionSubjectRepository $subjects,
        private readonly UrlGeneratorInterface $router,
        private readonly string $siteUrl,
        private readonly string $key,
    ) {
    }

    public function enabled(): bool
    {
        return trim($this->key) !== '' && trim($this->siteUrl) !== '';
    }

    /**
     * Main pages, guides and category pages; with $all every subject and product type too.
     *
     * @return list<string>
     */
    public function urls(bool $all = false): array
    {
        $paths = [
            $this->router->generate('calculator', [], UrlGeneratorInterface::ABSOLUTE_PATH),
            $this->router->generate('calculator_wb', [], UrlGeneratorInterface::ABSOLUTE_PATH),
            $this->router->generate('calculator_ozon', [], UrlGeneratorInterface::ABSOLUTE_PATH),
            $this->router->generate('guides', [], UrlGeneratorInterface::ABSOLUTE_PATH),
        ];

        foreach ($this->guides->all() as $guide) {
            $paths[] = $this->router->generate('guide', ['slug' => $guide['slug']], UrlGeneratorInterface::ABSOLUTE_PATH);
        }

        $slugs = [];
        foreach ($this->catalog->pages() as $page) {
            $paths[] = $this->router->generate('category', [
                'marketplace' => $page['urlMarketplace'],
                'slug' => $page['slug'],
            ], UrlGeneratorInterface::ABSOLUTE_PATH);
            $slugs[$page['code']][$page['category']] = [$page['urlMarketplace'], $page['slug']];
        }

        if ($all) {
            foreach ($this->subjects->slugs() as $row) {
                if (!isset($slugs[$row['marketplace']][$row['category']])) {
                    continue;
                }
                [$urlMarketplace, $categorySlug] = $slugs[$row['marketplace']][$row['category']];
                $paths[] = $this->router->generate('subject', [
                    'marketplace' => $urlMarketplace,
                    'slug' => $categorySlug,
                    'subject' => $row['slug'],
                ], UrlGeneratorInterface::ABSOLUTE_PATH);
            }
        }

        $base = rtrim($this->siteUrl, '/');

        return array_map(static fn (string $path): string => $base.'/'.ltrim($path, '/'), $paths);
    }

    /**
     * @param list<string> $urls
     *
     * @return list<array{status: int, count: int, error: ?string}> one result per batch
     */
    public function submit(array $urls): array
    {
        if (!$this->enabled()) {
            throw new \RuntimeException('INDEXNOW_KEY or SITE_URL is not configured.');
        }

        $urls = array_values(array_unique($urls));
        if ($urls === []) {
            return [];
        }

        $base = rtrim($this->siteUrl, '/');
        $results = [];
        foreach (array_chunk($urls, self::BATCH_SIZE) as $batch) {
            $results[] = $this->send([
                'host' => (string) parse_url($base, PHP_URL_HOST),
                'key' => trim($this->key),
                'keyLocation' => $base.'/'.trim($this->key).'.txt',
                'urlList' => $batch,
            ], count($batch));
        }

        return $results;
    }

    /**
     * @param array{host: string, key: string, keyLocation: string, urlList: list<string>} $payload
     *
     * @return array{status: int, count: int, error: ?string}
     */
    private function send(array $payload, int $count): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($body === false) {
            return ['status' => 0, 'count' => $count, 'error' => 'Cannot encode the IndexNow request.'];
        }

        $curl = curl_init(self::ENDPOINT);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
        ]);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        $ok = $status === 200 || $status === 202;
        if (!$ok && $error === '' && is_string($response) && $response !== '') {
            $error = trim($response);
        }

        return [
            'status' => $status,
            'count' => $count,
            'error' => $ok ? null : ($error ?: 'HTTP '.$status),
        ];
    }
}
