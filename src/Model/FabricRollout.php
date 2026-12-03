<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Model;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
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
        private FabricOptions $options,
        private VariationPlanner $planner,
        private VariationWriter $variations,
        private ResourceConnection $resource,
        private ReinitableConfigInterface $config,
        private TypeListInterface $cache,
        private ManagerInterface $events,
        private LockManagerInterface $locks,
        private IndexerRegistry $indexes
    ) {
    }

    public function referenceOptions(): array
    {
        return $this->options->referenceLabels($this->library->codes('fabric'));
    }

    public function apply(string $label, string $sku, int|string $reference, string $adjustment): array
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

    private function applyLocked(string $label, string $sku, int|string $reference, float $adjustment): array
    {
        $mappings = $this->library->codes('fabric');
        $referenceId = is_int($reference) ? $reference : array_search($reference, $mappings, true);
        if ($referenceId === false || ($mappings[$referenceId] ?? null) === $sku) {
            throw new LocalizedException(__('Choose an existing, different reference fabric.'));
        }
        $optionId = $this->options->existingId($label, $sku, $mappings);
        if ((int) $referenceId === $optionId) {
            throw new LocalizedException(__('Choose an existing, different reference fabric.'));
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
            $optionId ??= $this->options->create($label);
            foreach ($plan['parents'] as $parent) {
                $newIds = $this->variations->attach($parent, $label, $optionId);
                $created += count($newIds);
                $affected = array_merge($affected, $newIds);
            }
            $this->options->saveMapping($mappings, $optionId, $sku);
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
