<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Model;

use Magento\Config\Model\Config\Backend\Serialized\ArraySerialized;
use Magento\Framework\Exception\LocalizedException;

class OptionRows extends ArraySerialized
{
    public function beforeSave()
    {
        $rows = (array) $this->getValue();
        unset($rows['__empty']);
        $ids = [];
        foreach ($rows as $key => $row) {
            $id = trim((string) ($row['option_id'] ?? ''));
            $sku = trim((string) ($row['sku'] ?? ''));
            if (!ctype_digit($id) || (int) $id < 1 || isset($ids[(int) $id]) ||
                $sku === '' || preg_match('/[~\x00-\x1F\x7F]/', $sku)) {
                throw new LocalizedException(__('Enter each numeric option ID once, with a valid OV25 SKU.'));
            }
            $ids[(int) $id] = true;
            $rows[$key] = ['option_id' => (string) (int) $id, 'sku' => $sku];
        }
        $this->setValue($rows);
        return parent::beforeSave();
    }
}
