<?php

declare(strict_types=1);

namespace Nebula\System\Model\Bfcache;

use Magento\Framework\HTTP\Client\Curl;

/**
 * Fetches headers with Magento's curl client. Certificates are not verified: a shop on a local
 * .test domain has none that verifies, and only headers are read.
 */
class CurlHeaderFetcher implements HeaderFetcherInterface
{
    private const TIMEOUT_SECONDS = 15;

    public function __construct(private readonly Curl $curl)
    {
    }

    public function fetch(string $url, ?string $cookie = null): array
    {
        $this->curl->setOptions([
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_HTTPHEADER => $cookie === null ? [] : ['Cookie: ' . $cookie],
        ]);
        $this->curl->get($url);

        return [
            'status' => $this->curl->getStatus(),
            'headers' => array_change_key_case($this->curl->getHeaders(), CASE_LOWER),
        ];
    }
}
