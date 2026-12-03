<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Registry;
use Ov25\ImageResolver\Model\SkuImageResolver;

class ProductLayout implements ObserverInterface
{
    public function __construct(private Registry $registry, private SkuImageResolver $resolver)
    {
    }
    public function execute(Observer $observer): void
    {
        $product = $this->registry->registry('current_product');
        if ($observer->getFullActionName() === 'catalog_product_view' && $product
            && $this->resolver->account() !== '' && $product->getTypeId() === 'configurable' && $product->getData('ov25_product_sku')) {
            $observer->getLayout()->getUpdate()->addHandle('ov25_resolved_product');
        }
    }
}
