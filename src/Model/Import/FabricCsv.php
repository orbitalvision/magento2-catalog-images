<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Model\Import;

use Magento\Framework\Exception\LocalizedException;

class FabricCsv
{
    public const COLUMNS = ['fabric_name', 'fabric_sku', 'reference_fabric_sku', 'price_adjustment'];

    public function read(string $filename): array
    {
        $stream = fopen($filename, 'rb');
        try {
            $header = fgetcsv($stream, 0, ',', '"', '');
            if ($header) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            }
            if (!$header || count($header) !== count(self::COLUMNS) || array_diff(self::COLUMNS, $header)) {
                throw new LocalizedException(__('Use the four headers from the example fabric CSV.'));
            }
            $rows = [];
            while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== count($header)) {
                    throw new LocalizedException(__('Check the column count on fabric CSV record %1.', count($rows) + 2));
                }
                $rows[] = array_combine($header, $values);
            }
            if (!$rows) {
                throw new LocalizedException(__('Add at least one fabric row to the CSV.'));
            }
            return $rows;
        } finally {
            fclose($stream);
        }
    }
}
