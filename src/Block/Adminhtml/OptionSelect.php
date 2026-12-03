<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Block\Adminhtml;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config;
use Magento\Framework\View\Element\Context;
use Magento\Framework\View\Element\Html\Select;

class OptionSelect extends Select
{
    public function __construct(Context $context, private Config $attributes, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function setInputName($name)
    {
        return $this->setName($name);
    }

    public function setInputId($id)
    {
        return $this->setId($id);
    }

    protected function _toHtml()
    {
        $options = $this->attributes->getAttribute(Product::ENTITY, $this->getAttributeCode())
            ->getSource()->getAllOptions(true);
        $this->setOptions($options);
        return parent::_toHtml();
    }
}
