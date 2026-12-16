<?php

namespace App\Rates;

final class Downloader
{
    private const USER_AGENT = 'Mozilla/5.0 (compatible; calc.webng.pro rates updater)';

    /**
     * @param int $timeout limit for the whole request: anti-bot pages may trickle bytes forever
     */
    public function fetch(string $url, int $timeout = 120): string
    {
        if (!function_exists('curl_init')) {
            return $this->fetchWithStreams($url, $timeout);
        }

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout,
            // A stalled connection must fail fast: cdn.ozone.ru accepts the connection and sends nothing.
            CURLOPT_LOW_SPEED_LIMIT => 1000,
            CURLOPT_LOW_SPEED_TIME => 15,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => ['Accept: */*'],
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);

        if (!is_string($body) || $status !== 200) {
            throw new \RuntimeException(sprintf('Download failed (%s): %s', $error ?: 'HTTP '.$status, $url));
        }

        return $body;
    }

    /** Saves the response to a temporary file the caller has to delete. */
    public function fetchToFile(string $url, int $timeout = 300): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rates');
        file_put_contents($path, $this->fetch($url, $timeout));

        return $path;
    }

    private function fetchWithStreams(string $url, int $timeout): string
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => 'User-Agent: '.self::USER_AGENT."\r\nAccept: */*\r\n",
                'timeout' => $timeout,
                'follow_location' => 1,
                'max_redirects' => 5,
                'ignore_errors' => true,
            ],
        ]);

        $body = @file_get_contents($url, false, $context);
        $headers = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);

        $status = 0;
        foreach ($headers as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $match)) {
                $status = (int) $match[1];
            }
        }
        if ($body === false || $status !== 200) {
            throw new \RuntimeException(sprintf('Download failed (HTTP %s): %s', $status ?: 'no response', $url));
        }

        return $body;
    }
}
