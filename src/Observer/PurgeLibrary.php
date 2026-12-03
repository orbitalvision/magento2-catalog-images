<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Observer;

use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Ov25\ImageResolver\Model\Library;

class PurgeLibrary implements ObserverInterface
{
    public function __construct(private ManagerInterface $events, private Library $library)
    {
    }
    public function execute(Observer $observer): void
    {
        $this->events->dispatch('clean_cache_by_tags', ['object' => $this->library]);
    }
}
