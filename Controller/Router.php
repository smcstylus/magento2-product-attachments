<?php
/**
 * SMCstylus_ProductAttachments – Download router.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller;

use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use SMCstylus\ProductAttachments\Model\Download\RouteFlag;

/** Maps smcfile/get/<token>/<name> to the download controller; every other path passes through. */
class Router implements RouterInterface
{
    public const PATH = '#^/?smcfile/get/([0-9a-f]{32})/[^/]+/?$#';

    public function __construct(private readonly ActionFactory $actionFactory, private readonly RouteFlag $flag)
    {
    }

    public function match(RequestInterface $request): ?ActionInterface
    {
        if (!preg_match(self::PATH, (string)$request->getPathInfo(), $m)) {
            return null;
        }
        $this->flag->mark();
        $request->setModuleName('smcfile')->setControllerName('get')->setActionName('index')->setParams(['token' => $m[1]]);

        return $this->actionFactory->create(Get\Index::class);
    }
}
