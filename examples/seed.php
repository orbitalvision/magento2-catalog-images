<?php

declare(strict_types=1);

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Helper\Product\Options\Factory as OptionsFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\Source\Table;
use Magento\Eav\Setup\EavSetup;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\Storage\WriterInterface;

// Run from the root of a disposable Magento installation.
$bootstrap = getcwd() . '/app/bootstrap.php';
if (PHP_SAPI !== 'cli' || !is_file($bootstrap)) {
    throw new RuntimeException('Run this script with PHP CLI from the Magento root.');
}
require $bootstrap;
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(Magento\Framework\App\State::class)->setAreaCode('adminhtml');
if ($om->get(Magento\Catalog\Model\ResourceModel\Product\CollectionFactory::class)->create()->getSize()) {
    throw new RuntimeException('The optional sample data requires an empty product catalogue.');
}
$setup = $om->get(EavSetup::class);
$eav = $om->get(EavConfig::class);
$repo = $om->get(ProductRepositoryInterface::class);
$website = $om->get(Magento\Store\Model\StoreManagerInterface::class)->getWebsite('base')->getId();
$set = $setup->getAttributeSetId(Product::ENTITY, 'Default');
$labels = [
    'fabric' => ['ChamBrick' => 'Chambray · Brick'],
    'feet' => ['NatNon' => 'Natural oak', 'EbonyNon' => 'Ebony'],
];
$options = $definitions = [];
foreach ($labels as $code => $values) {
    if (!$setup->getAttributeId(Product::ENTITY, $code)) {
        $setup->addAttribute(Product::ENTITY, $code, [
            'type' => 'int', 'label' => $code === 'fabric' ? 'Fabric' : 'Leg finish',
            'input' => 'select', 'source' => Table::class, 'global' => 1, 'user_defined' => 1,
            'required' => false, 'group' => 'General', 'is_configurable' => true,
            'option' => ['values' => array_values($values)],
        ]);
        $eav->clear();
    }
    $attr = $eav->getAttribute(Product::ENTITY, $code);
    $ids = array_column($attr->getSource()->getAllOptions(false), 'value', 'label');
    $entries = [];
    foreach ($values as $sku => $label) {
        $id = $ids[$label] ?? throw new RuntimeException("Missing option $label");
        $options[$code][$sku] = $id;
        $entries[] = ['label' => $label, 'attribute_id' => $attr->getId(), 'value_index' => $id];
    }
    $definitions[$code] = ['attribute_id' => $attr->getId(), 'code' => $code,
        'label' => $attr->getDefaultFrontendLabel(), 'position' => count($definitions), 'values' => $entries];
}
$product = function (string $sku, string $name, string $type) use ($om, $website, $set): Product {
    return $om->create(Product::class)->setSku($sku)->setName($name)->setTypeId($type)
        ->setAttributeSetId($set)->setWebsiteIds([$website])->setStatus(1)->setTaxClassId(0);
};
// Illustrative prices in the installation's base currency.
$models = ['Nori' => 3775.50, 'Nell' => 3955.50, 'Neve' => 3775.50];
foreach ($models as $model => $price) {
    $sku = $model . '-LrgSofa';
    $name = $model . ' Large Sofa';
    $legs = $model === 'Nori' ? array_keys($labels['feet']) : [''];
    $children = [];
    foreach ($options['fabric'] as $fabric => $id) {
        foreach ($legs as $leg) {
            $parts = array_filter([$sku, $fabric, $leg]);
            $child = $product(implode('~', $parts), implode(' / ', array_filter([$name, $labels['fabric'][$fabric], $labels['feet'][$leg] ?? ''])), 'simple');
            $child->setData('fabric', $id)->setPrice($price)
                ->setWeight(50)->setVisibility(1)->setStockData(['use_config_manage_stock' => 1, 'qty' => 100, 'is_in_stock' => 1]);
            if ($leg) {
                $child->setData('feet', $options['feet'][$leg]);
            }
            $children[] = (int) $repo->save($child)->getId();
        }
    }
    $parent = $product($sku, $name, 'configurable')->setVisibility(4)->setUrlKey(strtolower($model) . '-large-sofa')
        ->setData('ov25_product_sku', $sku)
        ->setData('ov25_leg_sku', $model === 'Nori' ? 'NatNon' : null)
        ->setStockData(['use_config_manage_stock' => 1, 'is_in_stock' => 1]);
    $ext = $parent->getExtensionAttributes();
    $ext->setConfigurableProductLinks(array_values(array_unique(array_merge($ext->getConfigurableProductLinks() ?? [], $children))));
    $attrs = $model === 'Nori' ? $definitions : ['fabric' => $definitions['fabric']];
    $ext->setConfigurableProductOptions($om->get(OptionsFactory::class)->create(array_values($attrs)));
    $parent->setExtensionAttributes($ext);
    $repo->save($parent);
    echo "$name: " . count($children) . " associated children\n";
}
$config = $om->get(Magento\Framework\App\Config\ScopeConfigInterface::class);
$writer = $om->get(WriterInterface::class);
foreach ($options as $code => $rows) {
    $path = 'ov25_images/library/' . $code;
    if ($config->getValue($path) !== null) {
        continue;
    }
    $mapped = [];
    foreach ($rows as $sku => $id) {
        $mapped[$sku] = ['option_id' => (string) $id, 'sku' => $sku];
    }
    $writer->save($path, json_encode($mapped, JSON_THROW_ON_ERROR));
}
$writer->save('ov25_images/resolver/account', 'arlo-and-jacob');
echo "Sample fabric, legs and resolver account configured. Reindex and clean the cache.\n";
