<?php
/**
 * SMCstylus_ProductAttachments – Import apply.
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

/** Applies the previewed upload (read from the server, never from the request), or throws it away (discard=1). */
class Apply extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::import';
    public const REPORT_KEY = 'smcatt_import_report';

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
        // the token comes from the preview's hidden field and must be one this session staged: exactly that upload is applied
        $token = (string)$this->getRequest()->getParam('token');
        $tokens = (array)$this->session->getData(Preview::SESSION_KEY);
        try {
            if ($token === '' || !in_array($token, $tokens, true)) {
                throw new LocalizedException(__('There is no previewed upload. Upload the file again.'));
            }
            $this->session->setData(Preview::SESSION_KEY, array_values(array_diff($tokens, [$token])));
            if ($this->getRequest()->getParam('discard')) {
                $this->importer->discard($token);
                $this->messageManager->addNoticeMessage(__('The upload was discarded. Nothing was changed.'));
            } else {
                $this->session->setData(self::REPORT_KEY, $this->importer->apply($token));
            }
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($this->escaper->escapeHtml($e->getMessage()));
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('CSV import apply failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('The import failed. Nothing more was written.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
