<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Model;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;

class CatalogueVariants
{
    public function __construct(
        private Library $library,
        private ResponsiveImage $images,
        private PriceCurrencyInterface $currency,
        private RequestInterface $request
    ) {
    }

    /** Each entry corresponds to a real Magento configurable child. */
    public function variants(Product $parent): array
    {
        $type = $parent->getTypeInstance();
        $attributes = $type->getConfigurableAttributesAsArray($parent);
        $fabricCodes = $this->library->codes('fabric');
        $legCodes = $this->library->codes('feet');
        $usesLegs = (bool) $parent->getData('ov25_leg_sku');
        $variants = [];
        foreach ($type->getUsedProducts($parent) as $child) {
            $fabricId = $child->getData('fabric');
            $legId = $child->getData('feet');
            $fabric = $fabricCodes[$fabricId] ?? null;
            $leg = $usesLegs ? ($legCodes[$legId] ?? null) : '';
            if (!$fabric || $leg === null || !$child->isSalable()) {
                continue;
            }
            $selected = [];
            foreach ($attributes as $attribute) {
                $selected[$attribute['attribute_id']] = $child->getData($attribute['attribute_code']);
            }
            $variants[] = [
                'fabric' => $fabric, 'leg' => $leg,
                'fabricLabel' => $child->getAttributeText('fabric'),
                'legLabel' => $usesLegs ? $child->getAttributeText('feet') : '',
                'attributes' => $selected, 'sku' => $child->getSku(),
                'price' => $this->currency->convertAndFormat((float) $child->getFinalPrice(), false)
            ];
        }
        return $variants;
    }

    public function selected(Product $parent, array $variants): array
    {
        $fabric = $this->request->getParam('fabric');
        $leg = $this->request->getParam('leg', $parent->getData('ov25_leg_sku') ?: '');
        $firstMatchingFabric = null;
        foreach ($variants as $variant) {
            if ($fabric !== null && $fabric !== $variant['fabric']) {
                continue;
            }
            $firstMatchingFabric ??= $variant;
            if ($variant['leg'] === $leg) {
                return $variant;
            }
        }
        return $firstMatchingFabric ?? $variants[0];
    }

    public function variantUrl(Product $parent, array $variant): string
    {
        $query = ['fabric' => $variant['fabric']];
        if ($variant['leg'] !== '') {
            $query['leg'] = $variant['leg'];
        }
        return $parent->getProductUrl() . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function image(Product $parent, array $variant): array
    {
        $skus = [$parent->getData('ov25_product_sku'), $variant['fabric']];
        if ($variant['leg'] !== '') {
            $skus[] = $variant['leg'];
        }
        return $this->images->forSkus($skus);
    }
}
