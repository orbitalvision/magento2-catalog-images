<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Client\CurlFactory;

/** The public resolver accepts SKU segments and returns a redirect to the current asset. */
class SkuImageResolver
{
    private const RESOLVER_HOST = 'https://images.orbital.vision';
    private const CDN_HOST = 'cdn.orbital.vision';

    public function __construct(private ScopeConfigInterface $config, private CurlFactory $http)
    {
    }

    public function account(): string
    {
        return trim((string) $this->config->getValue('ov25_images/resolver/account'));
    }

    public function url(array $skus): string
    {
        $account = $this->account();
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $account)) {
            throw new LocalizedException(__('Set the OV25 account slug in Stores → Configuration → Catalog → OV25 Images.'));
        }
        $key = implode('~', array_map('rawurlencode', $skus));
        return self::RESOLVER_HOST . '/' . $account . '/' . $key . '.webp?match=sku';
    }

    /**
     * Inspect the current asset for import validation. Use url() for storefront links.
     * @return array{base: string, match: string}|null
     */
    public function lookup(string $resolverUrl): ?array
    {
        $client = $this->http->create();
        $client->setTimeout(5);
        $client->setOption(CURLOPT_NOBODY, true);
        $client->setOption(CURLOPT_FOLLOWLOCATION, false);
        $client->get($resolverUrl . '&w=400');

        $headers = array_change_key_case($client->getHeaders());
        $location = parse_url((string) ($headers['location'] ?? ''));
        if ($client->getStatus() !== 307 || ($location['scheme'] ?? '') !== 'https'
            || ($location['host'] ?? '') !== self::CDN_HOST || !str_starts_with($location['path'] ?? '', '/rs/')) {
            return null;
        }
        return [
            'base' => 'https://' . self::CDN_HOST . $location['path'],
            'match' => $headers['x-org-auto-cutout-match'] ?? '',
        ];
    }

    public function verifyVariation(array $skus): void
    {
        if (!$this->lookup($this->url($skus))) {
            throw new LocalizedException(__('OV25 could not resolve %1.', implode(' / ', $skus)));
        }
    }

    public function verifyFabric(string $sku): void
    {
        // A product-qualified request can return a fallback when its fabric is unknown.
        $result = $this->lookup($this->url([$sku]));
        if (($result['match'] ?? null) !== 'variants') {
            throw new LocalizedException(__('OV25 could not verify %1. Check the fabric SKU and its available images.', $sku));
        }
    }
}
