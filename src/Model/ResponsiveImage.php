<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Model;

use Psr\Log\LoggerInterface;

/** Resolve once per rendered image, then let the browser select its width from srcset. */
class ResponsiveImage
{
    public const WIDTHS = [250, 400, 720, 1080, 1450];

    public function __construct(private SkuImageResolver $resolver, private LoggerInterface $logger)
    {
    }

    /** @return array{skus: array, resolver: string, urls: array<int, string>, srcset: string} */
    public function forSkus(array $skus): array
    {
        $url = $this->resolver->url($skus);
        $base = null;
        try {
            $base = $this->resolver->lookup($url)['base'] ?? null;
        } catch (\Exception $error) {
            $this->logger->warning('OV25 image lookup temporarily unavailable', ['exception' => $error]);
        }

        // Keep a usable SKU-based image URL if the CDN redirect is temporarily unavailable.
        $prefix = $base === null ? $url . '&w=' : $base . '?w=';
        $urls = [];
        $candidates = [];
        foreach (self::WIDTHS as $width) {
            $urls[$width] = $prefix . $width;
            $candidates[] = $urls[$width] . ' ' . $width . 'w';
        }
        return ['skus' => $skus, 'resolver' => $url, 'urls' => $urls, 'srcset' => implode(', ', $candidates)];
    }
}
