<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Model;

use Magento\Catalog\Api\ProductAttributeOptionManagementInterface;
use Magento\Eav\Api\Data\AttributeOptionInterfaceFactory;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Exception\LocalizedException;

/** Match Magento's shared fabric options to the SKUs used by OV25. */
class FabricOptions
{
    public function __construct(
        private ProductAttributeOptionManagementInterface $options,
        private AttributeOptionInterfaceFactory $optionFactory,
        private WriterInterface $writer
    ) {
    }

    /** @return array<int, string> Magento option ID to the label shown in the reference selector. */
    public function referenceLabels(array $mappings): array
    {
        $labels = [];
        foreach ($this->options->getItems('fabric') as $option) {
            $id = (int) $option->getValue();
            if ($id) {
                $labels[$id] = isset($mappings[$id])
                    ? sprintf('%s (%s)', $option->getLabel(), $mappings[$id])
                    : (string) $option->getLabel();
            }
        }
        return $labels;
    }

    public function existingId(string $label, string $sku, array $mappings): ?int
    {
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
        return $optionId;
    }

    public function create(string $label): int
    {
        $option = $this->optionFactory->create()->setLabel($label)->setSortOrder(100)->setIsDefault(false);
        $id = (int) $this->options->add('fabric', $option);
        if (!$id) {
            throw new LocalizedException(__('Magento could not create the fabric option.'));
        }
        return $id;
    }

    public function saveMapping(array $mappings, int $optionId, string $sku): void
    {
        if (($mappings[$optionId] ?? null) === $sku) {
            return;
        }
        $mappings[$optionId] = $sku;
        $rows = [];
        foreach ($mappings as $id => $code) {
            $rows['option_' . $id] = ['option_id' => (string) $id, 'sku' => $code];
        }
        $this->writer->save('ov25_images/library/fabric', json_encode($rows, JSON_THROW_ON_ERROR));
    }
}
