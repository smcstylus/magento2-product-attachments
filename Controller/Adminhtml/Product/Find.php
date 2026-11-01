<?php
/**
 * SMCstylus_ProductAttachments – Find files for the product form.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\Product;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\MainCore\Model\Db\LikeEscape;
use SMCstylus\ProductAttachments\Model\ProductFiles;

/** Existing files by label or code, for the product form picker. */
class Find extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::files';

    public function __construct(Context $context, private readonly JsonFactory $json, private readonly ResourceConnection $resource)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $q = trim((string)$this->getRequest()->getParam('q'));
        $rows = [];
        if (mb_strlen($q) >= 2) {
            $like = LikeEscape::contains($q);
            $db = $this->resource->getConnection();
            $sel = $db->select()->from(['a' => $this->resource->getTableName('smcstylus_attachment')], ['id' => 'attachment_id', 'code', 'type', 'ext', 'size'])
                ->joinLeft(['s' => $this->resource->getTableName('smcstylus_attachment_store')], 's.attachment_id = a.attachment_id AND s.store_id = 0', ['label'])
                ->where('a.code LIKE ? OR s.label LIKE ?', $like)->order('a.attachment_id DESC')->limit(15);
            foreach ($db->fetchAll($sel) as $r) {
                $rows[] = ['id' => (int)$r['id'], 'label' => (string)($r['label'] ?: $r['code']), 'code' => (string)$r['code'],
                    'ext' => $r['type'] === 'link' ? 'link' : (string)$r['ext'],
                    'size' => $r['type'] === 'link' ? '' : ProductFiles::humanSize((int)$r['size']), 'active' => true, 'position' => 0];
            }
        }

        return $this->json->create()->setData($rows);
    }
}
