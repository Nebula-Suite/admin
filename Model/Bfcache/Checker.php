<?php

declare(strict_types=1);

namespace Nebula\System\Model\Bfcache;

/**
 * Probes the storefront pages as a logged out visitor and as one carrying a session cookie.
 *
 * The cart is reported but never counts towards the admin notice: Magento marks it uncacheable
 * itself, so its no-store is not something a shop owner can fix. Neither does a page that does not
 * answer 200: an error page says nothing about the real one.
 */
class Checker
{
    private const NOT_COUNTED = ['cart'];

    private const VISITORS = [
        'logged out' => null,
        'session cookie' => 'PHPSESSID=nebula-bfcache-check; private_content_version=nebula-bfcache-check',
    ];

    public function __construct(
        private readonly PageUrlProviderInterface $urlProvider,
        private readonly HeaderFetcherInterface $fetcher,
        private readonly BlockerDetector $detector
    ) {
    }

    /**
     * @return list<PageResult>
     */
    public function check(): array
    {
        $results = [];
        foreach ($this->urlProvider->getUrls() as $page => $url) {
            foreach (self::VISITORS as $visitor => $cookie) {
                $response = $this->fetcher->fetch($url, $cookie);
                $headers = $response['headers'];
                $results[] = new PageResult(
                    $page,
                    $visitor,
                    $url,
                    $response['status'],
                    $headers['cache-control'] ?? '',
                    $headers['x-magento-cache-debug'] ?? '',
                    $this->detector->detect($headers),
                    $response['status'] === 200 && !in_array($page, self::NOT_COUNTED, true)
                );
            }
        }

        return $results;
    }

    /**
     * @param list<PageResult> $results
     * @return list<string> Blocker codes found on pages that count, without duplicates.
     */
    public function blockers(array $results): array
    {
        $codes = [];
        foreach ($results as $result) {
            if ($result->counts) {
                array_push($codes, ...$result->blockers);
            }
        }

        return array_values(array_unique($codes));
    }
}
