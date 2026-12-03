<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Block\Adminhtml;

use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\DataObject;

class OptionRows extends AbstractFieldArray
{
    private OptionSelect $options;

    protected function _getElementHtml(AbstractElement $element)
    {
        $this->options = $this->getLayout()->createBlock(OptionSelect::class, '', [
            'data' => ['is_render_to_js_template' => true],
        ]);
        $attribute = $element->getFieldConfig()['id'];
        $this->options->setAttributeCode($attribute)->setClass('required-entry admin__control-select');
        $this->_isPreparedToRender = false;
        return parent::_getElementHtml($element);
    }

    protected function _prepareToRender()
    {
        $this->addColumn('option_id', ['label' => __('Magento option'), 'renderer' => $this->options]);
        $this->addColumn('sku', ['label' => __('OV25 SKU'), 'class' => 'required-entry admin__control-text']);
        $this->_addAfter = false;
        $this->_addButtonLabel = __('Add option SKU');
    }

    protected function _prepareArrayRow(DataObject $row)
    {
        $key = 'option_' . $this->options->calcOptionHash($row->getData('option_id'));
        $row->setData('option_extra_attrs', [$key => 'selected="selected"']);
    }
}
