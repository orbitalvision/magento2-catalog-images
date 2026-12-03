<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Setup\Patch\Data;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class AddImageMapping implements DataPatchInterface
{
    public function __construct(
        private ModuleDataSetupInterface $setup,
        private EavSetupFactory $eavSetupFactory
    ) {
    }

    public function apply(): self
    {
        $eav = $this->eavSetupFactory->create(['setup' => $this->setup]);
        foreach (['ov25_product_sku' => 'OV25 product SKU', 'ov25_leg_sku' => 'Default OV25 leg SKU (if rendered)'] as $code => $label) {
            $eav->addAttribute(Product::ENTITY, $code, [
                'type' => 'varchar', 'input' => 'text', 'label' => $label, 'group' => 'OV25 Imagery',
                'apply_to' => 'configurable', 'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
                'required' => false, 'user_defined' => true, 'visible' => true
            ]);
        }
        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }
    public function getAliases(): array
    {
        return [];
    }
}
