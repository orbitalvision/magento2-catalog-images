<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Block;

use Magento\Catalog\Block\Product\AbstractProduct;
use Magento\Catalog\Block\Product\Context;
use Magento\Framework\DataObject\IdentityInterface;
use Ov25\ImageResolver\Model\CatalogueVariants;
use Ov25\ImageResolver\Model\Library;

class ProductPage extends AbstractProduct implements IdentityInterface
{
    public function __construct(
        Context $context,
        private Library $library,
        private CatalogueVariants $catalogue,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /** A storefront embed key enables the optional 3D gallery for mapped products. */
    public function configuratorUrl(string $productSku): ?string
    {
        $key = trim((string) $this->_scopeConfig->getValue('ov25_images/gallery/embed_key'));
        return $key === '' ? null : 'https://configurator.orbital.vision/' . rawurlencode($key)
            . '/sku:' . rawurlencode($productSku) . '?hexBgColor=F4F3F0&initialAzimuth=18&progressive=1&adaptive=1';
    }

    public function getIdentities(): array
    {
        return array_merge($this->getProduct()->getIdentities(), $this->library->getIdentities());
    }

    public function variants(): array
    {
        return $this->catalogue->variants($this->getProduct());
    }
    public function selected(array $variants): array
    {
        return $this->catalogue->selected($this->getProduct(), $variants);
    }
    /** Keep the selected leg when switching fabric, if that combination exists. */
    public function optionGroups(array $variants, array $current): array
    {
        $fabrics = [];
        $legs = [];
        foreach ($variants as $variant) {
            $fabric = $variant['fabric'];
            $leg = $variant['leg'];
            if (!isset($fabrics[$fabric]) || $leg === $current['leg']) {
                $fabrics[$fabric] = $this->choice($variant, $variant['fabricLabel'], $fabric === $current['fabric']);
            }
            if ($fabric === $current['fabric'] && $leg !== '') {
                $legs[$leg] = $this->choice($variant, $variant['legLabel'], $leg === $current['leg']);
            }
        }
        return array_filter(['Fabric' => $fabrics, 'Leg finish' => $legs]);
    }

    private function choice(array $variant, string $label, bool $selected): array
    {
        return [
            'url' => $this->catalogue->variantUrl($this->getProduct(), $variant),
            'label' => $label,
            'selected' => $selected,
        ];
    }

    public function image(array $variant): array
    {
        return $this->catalogue->image($this->getProduct(), $variant);
    }
}
