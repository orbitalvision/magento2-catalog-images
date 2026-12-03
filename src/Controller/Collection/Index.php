<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Controller\Collection;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;

class Index implements HttpGetActionInterface
{
    public function __construct(private PageFactory $pages)
    {
    }

    public function execute(): Page
    {
        return $this->pages->create();
    }
}
