<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Model;

use Magento\Catalog\Api\ProductAttributeOptionManagementInterface;
use Magento\Eav\Api\Data\AttributeOptionInterfaceFactory;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Lock\LockManagerInterface;
use Ov25\ImageResolver\Model\Import\VariationPlanner;
use Ov25\ImageResolver\Model\Import\VariationWriter;

class FabricRollout
{
    public function __construct(
        private Library $library,
        private SkuImageResolver $resolver,
        private ProductAttributeOptionManagementInterface $options,
        private AttributeOptionInterfaceFactory $optionFactory,
        private VariationPlanner $planner,
        private VariationWriter $variations,
        private ResourceConnection $resource,
        private WriterInterface $writer,
        private ReinitableConfigInterface $config,
        private TypeListInterface $cache,
        private ManagerInterface $events,
        private LockManagerInterface $locks,
        private IndexerRegistry $indexes
    ) {
    }

    public function referenceOptions(): array
    {
        $codes = $this->library->codes('fabric');
        $references = [];
        foreach ($this->options->getItems('fabric') as $option) {
            $sku = $codes[$option->getValue()] ?? null;
            if ($sku) {
                $references[$sku] = $option->getLabel();
            }
        }
        return $references;
    }

    public function apply(string $label, string $sku, string $reference, string $adjustment): array
    {
        if ($label === '' || mb_strlen($label) > 180 || $sku === '' || strlen($sku) > 64
            || preg_match('/[~\x00-\x1F\x7F]/', $sku) || !preg_match('/^-?\d{1,8}(?:\.\d{1,2})?$/D', $adjustment)) {
            throw new LocalizedException(__('Enter a fabric name, an OV25 SKU and a signed price adjustment with up to two decimal places.'));
        }
        if (!$this->locks->lock('ov25_fabric_rollout', 0)) {
            throw new LocalizedException(__('Another fabric is being applied. Try again when it finishes.'));
        }
        try {
            return $this->applyLocked($label, $sku, $reference, (float) $adjustment);
        } finally {
            $this->locks->unlock('ov25_fabric_rollout');
        }
    }

    private function applyLocked(string $label, string $sku, string $reference, float $adjustment): array
    {
        $mappings = $this->library->codes('fabric');
        $referenceId = array_search($reference, $mappings, true);
        if ($referenceId === false || $reference === $sku) {
            throw new LocalizedException(__('Choose an existing, different reference fabric.'));
        }
        $optionId = null;
        foreach ($this->options->getItems('fabric') as $option) {
            if ($option->getValue() && mb_strtolower((string) $option->getLabel()) === mb_strtolower($label)) {
                $optionId = (int) $option->getValue();
                break;
            }
        }
        $mappedId = array_search($sku, $mappings, true);
        if (($mappedId !== false && (int) $mappedId !== $optionId)
            || (isset($mappings[$optionId]) && $mappings[$optionId] !== $sku)) {
            throw new LocalizedException(__('This fabric name or SKU already belongs to a different mapping.'));
        }
        $this->resolver->verifyFabric($sku);
        $plan = $this->planner->plan((int) $referenceId, $optionId, $sku, $adjustment);
        if (!$plan['parents'] && !$plan['existing']) {
            throw new LocalizedException(__('No enabled OV25 sofa has an eligible variation in the reference fabric.'));
        }
        $affected = $plan['affected'];
        $created = 0;
        $db = $this->resource->getConnection();
        $db->beginTransaction();
        try {
            $createdOption = $optionId === null;
            if ($createdOption) {
                $option = $this->optionFactory->create()->setLabel($label)->setSortOrder(100)->setIsDefault(false);
                $optionId = (int) $this->options->add('fabric', $option);
                if (!$optionId) {
                    throw new LocalizedException(__('Magento could not create the fabric option.'));
                }
            }
            foreach ($plan['parents'] as $parent) {
                $newIds = $this->variations->attach($parent, $label, $optionId);
                $created += count($newIds);
                $affected = array_merge($affected, $newIds);
            }
            if ($mappedId === false) {
                $mappings[$optionId] = $sku;
                $rows = [];
                foreach ($mappings as $id => $code) {
                    $rows['option_' . $id] = ['option_id' => (string) $id, 'sku' => $code];
                }
                $this->writer->save('ov25_images/library/fabric', json_encode($rows, JSON_THROW_ON_ERROR));
            }
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->getTransactionLevel()) {
                $db->rollBack();
            }
            throw $error;
        }
        // Scheduled indexers may run after the warmer. Index this fabric before purging its pages.
        $affected = array_values(array_unique($affected));
        foreach (['cataloginventory_stock', 'catalog_product_price'] as $index) {
            $this->indexes->get($index)->reindexList($affected);
        }
        $this->cache->cleanType('config');
        $this->config->reinit();
        $this->events->dispatch('clean_cache_by_tags', ['object' => $this->library]);
        return [
            'option' => $createdOption,
            'parents' => count($plan['parents']),
            'created' => $created,
            'existing' => $plan['existing'],
            'skipped' => $plan['skipped'],
        ];
    }

}
