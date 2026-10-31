<?php
/**
 * SMCstylus_ProductAttachments – Agent classifier.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Download;

class AgentClassifier
{
    /** @return string browser|bot|unknown; command line clients count as bots */
    public function classify(string $userAgent): string
    {
        if (trim($userAgent) === '') {
            return 'unknown';
        }
        if (preg_match('/bot\b|bot\/|crawl|spider|slurp|curl|wget|python|java\/|libwww|httpclient|go-http|headless|facebookexternalhit/i', $userAgent)) {
            return 'bot';
        }

        return preg_match('/^(Mozilla|Opera)\//', $userAgent) ? 'browser' : 'unknown';
    }
}
