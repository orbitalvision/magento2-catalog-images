<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Model\Import;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Exception\LocalizedException;
use Ov25\ImageResolver\Model\Library;
use Ov25\ImageResolver\Model\SkuImageResolver;

/** Validate every eligible combination before creating the fabric option or any child products. */
class VariationPlanner
{
    public function __construct(
        private Library $library,
        private SkuImageResolver $resolver,
        private CollectionFactory $collections,
        private ProductRepositoryInterface $products
    ) {
    }
    public function plan(int $referenceId, ?int $optionId, string $sku, float $adjustment): array
    {
        $plans = [];
        $affected = [];
        $existing = $skipped = 0;
        $legCodes = $this->library->codes('feet');
        $parents = $this->collections->create()->setStoreId(0)->addAttributeToFilter('type_id', 'configurable')
            ->addAttributeToFilter('status', 1)->addAttributeToFilter('ov25_product_sku', ['notnull' => true]);
        foreach ($parents->getAllIds() as $id) {
            $parent = $this->products->getById($id, true, 0, true);
            $type = $parent->getTypeInstance();
            $axes = array_column($type->getConfigurableAttributesAsArray($parent), 'attribute_code');
            $usesLegs = in_array('feet', $axes, true);
            if (!in_array('fabric', $axes, true) || array_diff($axes, ['fabric', 'feet'])
                || $usesLegs !== (bool) $parent->getData('ov25_leg_sku')) {
                ++$skipped;
                continue;
            }
            $allIds = array_values($type->getChildrenIds($id)[0] ?? []);
            $reference = [];
            $present = [];
            foreach ($allIds as $childId) {
                $child = $this->products->getById($childId, false, 0, true);
                $leg = $usesLegs ? (int) $child->getData('feet') : 0;
                $fabric = (int) $child->getData('fabric');
                if ($fabric === $optionId) {
                    $present[$leg] = (int) $childId;
                }
                if ($fabric === $referenceId && (int) $child->getStatus() === 1) {
                    $reference[$leg] = $child;
                }
            }
            if (!$reference) {
                ++$skipped;
                continue;
            }
            $affected[] = (int) $id;
            $new = [];
            foreach ($reference as $leg => $template) {
                if ($usesLegs && !isset($legCodes[$leg])) {
                    throw new LocalizedException(__('Map the leg finish for %1 before adding this fabric.', $template->getSku()));
                }
                $suffix = $usesLegs ? [$sku, $legCodes[$leg]] : [$sku];
                $this->resolver->verifyVariation(array_merge([$parent->getData('ov25_product_sku')], $suffix));
                if (isset($present[$leg])) {
                    $affected[] = $present[$leg];
                    ++$existing;
                    continue;
                }
                $childSku = implode('~', array_merge([$parent->getSku()], $suffix));
                $price = round((float) $template->getPrice() + $adjustment, 2);
                if (strlen($childSku) > 64 || $price < 0 || $this->collections->create()->addAttributeToFilter('sku', $childSku)->getSize()) {
                    throw new LocalizedException(__('Check the generated SKU and price for %1. The SKU must be unique and at most 64 characters, and the price must be zero or greater.', $childSku));
                }
                $new[] = ['sku' => $childSku, 'template' => $template, 'leg' => $leg, 'price' => $price];
            }
            if ($new) {
                $plans[] = ['parent' => $parent, 'new' => $new, 'links' => $allIds];
            }
        }
        return ['parents' => $plans, 'existing' => $existing, 'skipped' => $skipped, 'affected' => $affected];
    }

}
