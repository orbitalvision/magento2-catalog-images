<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject\IdentityInterface;

class Library implements IdentityInterface
{
    public const CACHE_TAG = 'ov25_image_library';
    public function __construct(private ScopeConfigInterface $config)
    {
    }

    /** Magento option ID => resolver SKU. A row is shared by all eligible products. */
    public function codes(string $attribute): array
    {
        $raw = $this->config->getValue('ov25_images/library/' . $attribute);
        return $raw ? array_column(json_decode($raw, true, 512, JSON_THROW_ON_ERROR), 'sku', 'option_id') : [];
    }

    public function getIdentities(): array
    {
        return [self::CACHE_TAG];
    }
}
