<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Model\Import;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ProductFactory;

/** Sample merchandising rules for the new simple products and their parent links. */
class VariationWriter
{
    public function __construct(private ProductFactory $productFactory, private ProductRepositoryInterface $products)
    {
    }
    public function attach(array $plan, string $label, int $optionId): array
    {
        $parent = $plan['parent'];
        $added = [];
        foreach ($plan['new'] as $line) {
            $template = $line['template'];
            $name = $parent->getName() . ' / ' . $label;
            $child = $this->productFactory->create();
            if ($line['leg']) {
                $child->setData('feet', $line['leg']);
                $name .= ' / ' . $template->getAttributeText('feet');
            }
            $child->setStoreId(0)->setTypeId('simple')->setSku($line['sku'])->setName($name)
                ->setAttributeSetId($template->getAttributeSetId())->setWebsiteIds($template->getWebsiteIds())
                ->setWeight($template->getWeight())->setTaxClassId($template->getTaxClassId())
                ->setPrice($line['price'])->setData('fabric', $optionId)->setVisibility(1)->setStatus(1)
                ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1]);
            $added[] = (int) $this->products->save($child)->getId();
        }
        $parent->getExtensionAttributes()->setConfigurableProductLinks(array_merge($plan['links'], $added));
        $this->products->save($parent);
        return $added;
    }
}
