<?php
/**
 * SMCstylus_ProductAttachments – Rules list block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Adminhtml\Rule;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use SMCstylus\ProductAttachments\Model\RuleRepository;

class Index extends Template
{
    public function __construct(Context $context, private readonly RuleRepository $rules, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function rows(): array
    {
        return $this->rules->getList();
    }
}
