<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Ov25\ImageResolver\Model\FabricRollout;

class FabricForm extends Template
{
    public function __construct(Context $context, private FabricRollout $rollout, array $data = [])
    {
        parent::__construct($context, $data);
    }
    public function references(): array
    {
        return $this->rollout->referenceOptions();
    }
}
