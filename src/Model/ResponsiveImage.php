<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Model;

/** Keep the public SKU URL in every responsive image candidate. */
class ResponsiveImage
{
    public const WIDTHS = [250, 400, 720, 1080, 1450];

    public function __construct(private SkuImageResolver $resolver)
    {
    }

    /** @return array{skus: array, resolver: string, urls: array<int, string>, srcset: string} */
    public function forSkus(array $skus): array
    {
        $url = $this->resolver->url($skus);
        $urls = [];
        $candidates = [];
        foreach (self::WIDTHS as $width) {
            $urls[$width] = $url . '&w=' . $width;
            $candidates[] = $urls[$width] . ' ' . $width . 'w';
        }
        return ['skus' => $skus, 'resolver' => $url, 'urls' => $urls, 'srcset' => implode(', ', $candidates)];
    }
}
