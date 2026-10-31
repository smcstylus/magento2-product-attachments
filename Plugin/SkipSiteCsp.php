<?php
/**
 * SMCstylus_ProductAttachments – CSP guard.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Plugin;

use Magento\Csp\Api\CspRendererInterface;
use Magento\Framework\App\Response\HttpInterface;
use SMCstylus\ProductAttachments\Model\Download\RouteFlag;

/** Downloads carry only their own Content-Security-Policy; the site policy is not rendered for them (GET, HEAD and 304 alike). */
class SkipSiteCsp
{
    public function __construct(private readonly RouteFlag $flag)
    {
    }

    public function aroundRender(CspRendererInterface $subject, callable $proceed, HttpInterface $response): void
    {
        if (!$this->flag->isMarked()) {
            $proceed($response);
        }
    }
}
