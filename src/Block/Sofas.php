<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Block;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Ov25\ImageResolver\Model\CatalogueVariants;
use Ov25\ImageResolver\Model\Library;
use Ov25\ImageResolver\Model\SkuImageResolver;

class Sofas extends Template implements IdentityInterface
{
    private ?array $sofas = null;

    public function __construct(
        Context $context,
        private CollectionFactory $collections,
        private CatalogueVariants $catalogue,
        private SkuImageResolver $imageResolver,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    private function products(): array
    {
        if ($this->imageResolver->account() === '') {
            return [];
        }
        return $this->sofas ??= $this->collections->create()->addStoreFilter()
            ->addAttributeToFilter('type_id', 'configurable')->addAttributeToFilter('status', 1)
            ->addAttributeToFilter('visibility', ['in' => [2, 4]])
            ->addAttributeToFilter('ov25_product_sku', ['notnull' => true])
            ->addAttributeToSelect(['name', 'url_key', 'ov25_product_sku', 'ov25_leg_sku'])
            ->addUrlRewrite()->setOrder('entity_id', 'ASC')->getItems();
    }

    public function getIdentities(): array
    {
        $tags = [Library::CACHE_TAG, 'cat_p'];
        foreach ($this->products() as $sofa) {
            $tags[] = 'cat_p_' . $sofa->getId();
        }
        return $tags;
    }

    public function selection(): array
    {
        $cards = $choices = $fabrics = [];
        $requested = $this->getRequest()->getParam('fabric');
        foreach ($this->products() as $sofa) {
            $variants = $this->catalogue->variants($sofa);
            if (!$variants) {
                continue;
            }
            foreach ($variants as $variant) {
                $fabrics[$variant['fabric']] = $variant['fabricLabel'];
            }
            $choices[] = [$sofa, $this->catalogue->selected($sofa, $variants)];
        }
        $filter = is_string($requested) && isset($fabrics[$requested]) ? $requested : null;
        foreach ($choices as [$sofa, $chosen]) {
            if ($filter !== null && $chosen['fabric'] !== $filter) {
                continue;
            }
            $cards[] = ['name' => $sofa->getName(), 'image' => $this->catalogue->image($sofa, $chosen),
                'url' => $this->catalogue->variantUrl($sofa, $chosen), 'variant' => $chosen];
        }
        return [$cards, $fabrics, $filter ?? array_key_first($fabrics)];
    }
}
