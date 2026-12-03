<?php

declare(strict_types=1);

namespace Ov25\ImageResolver\Controller\Adminhtml\Fabric;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Ov25\ImageResolver\Model\FabricRollout;
use Ov25\ImageResolver\Model\Import\FabricCsv;
use Psr\Log\LoggerInterface;

class Apply extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = Index::ADMIN_RESOURCE;

    public function __construct(Context $context, private FabricRollout $rollout, private FabricCsv $csv, private LoggerInterface $logger)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        try {
            $rows = $this->getRequest()->getPostValue('mode') === 'csv'
                ? $this->csvRows() : [$this->getRequest()->getPostValue()];
            foreach ($rows as $row) {
                $values = [];
                foreach (FabricCsv::COLUMNS as $column) {
                    $value = $row[$column] ?? ($column === 'price_adjustment' ? '0' : '');
                    if (!is_string($value)) {
                        throw new LocalizedException(__('Invalid fabric field.'));
                    }
                    $values[] = trim($value);
                }
                [$label, $sku, $reference, $price] = $values;
                // The form selects a Magento option. Imports identify their reference by SKU.
                if (isset($row['reference_fabric_id'])) {
                    $reference = filter_var($row['reference_fabric_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($reference === false) {
                        throw new LocalizedException(__('Choose a reference fabric.'));
                    }
                }
                $result = $this->rollout->apply($label, $sku, $reference, $price === '' ? '0' : $price);
                $this->messageManager->addSuccessMessage(__(
                    '%1 (%2). %3 Created %4 variations across %5 sofas. %6 existing variations kept. %7 sofas outside the reference selection.',
                    $label,
                    $sku,
                    $result['option'] ? __('Magento fabric option created.') : __('Magento fabric option reused.'),
                    $result['created'],
                    $result['parents'],
                    $result['existing'],
                    $result['skipped']
                ));
            }
        } catch (LocalizedException $error) {
            $this->messageManager->addErrorMessage($error->getMessage());
        } catch (\Throwable $error) {
            $this->logger->error('Fabric rollout failed', ['exception' => $error]);
            $this->messageManager->addErrorMessage(__('Magento could not finish applying this fabric. Check the application log, then retry the same fabric.'));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }

    private function csvRows(): array
    {
        $file = $this->getRequest()->getFiles('fabric_csv');
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new LocalizedException(__('Choose a fabric CSV to import.'));
        }
        return $this->csv->read($file['tmp_name']);
    }
}
