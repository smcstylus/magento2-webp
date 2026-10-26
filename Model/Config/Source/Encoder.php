<?php
/**
 * SMCstylus_Webp – Options of the Encoder setting.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Encoder implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'auto', 'label' => __('Automatic: cwebp, then PHP GD')],
            ['value' => 'cwebp', 'label' => __('cwebp only')],
            ['value' => 'gd', 'label' => __('PHP GD only')],
        ];
    }
}
