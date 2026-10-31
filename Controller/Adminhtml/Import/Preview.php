<?php
/**
 * SMCstylus_ProductAttachments – Import preview.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\Import;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\Transfer\Importer;

/** Stores the uploaded CSV / ZIP on the server and shows what an import would do. Writes no attachment. */
class Preview extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::import';
    /** Session key: list of the tokens of the uploads this admin previewed and has not applied or discarded (two tabs work). */
    public const SESSION_KEY = 'smcatt_import_tokens';
    public const MAX_STAGED = 5;

    public function __construct(
        Context $context,
        private readonly Importer $importer,
        private readonly Session $session,
        private readonly Escaper $escaper,
        private readonly LoggerManager $loggers
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $tokens = (array)$this->session->getData(self::SESSION_KEY);
        $new = null;
        try {
            $new = $this->importer->stage($_FILES['import'] ?? []);
            $tokens[] = $new;
            while (count($tokens) > self::MAX_STAGED) {
                $this->importer->discard((string)array_shift($tokens));
            }
            $this->session->setData(self::SESSION_KEY, array_values($tokens));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($this->escaper->escapeHtml($e->getMessage()));
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('CSV import preview failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('The file could not be read.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index', $new ? ['token' => $new] : []);
    }
}
