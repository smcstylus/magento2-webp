<?php
/**
 * SMCstylus_Webp – Drops the admin settings of the custom cwebp binary (1.0.0), inert since 1.0.1.
 *
 * The custom binary now comes only from app/etc/env.php; an old value saved in the admin is never read, so the
 * rows are removed instead of lingering in core_config_data.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class RemoveAdminCustomCwebpSettings implements DataPatchInterface
{
    /** @var ModuleDataSetupInterface */
    private ModuleDataSetupInterface $setup;

    /**
     * @param ModuleDataSetupInterface $setup
     */
    public function __construct(ModuleDataSetupInterface $setup)
    {
        $this->setup = $setup;
    }

    /**
     * @inheritdoc
     */
    public function apply(): self
    {
        $this->setup->getConnection()->delete(
            $this->setup->getTable('core_config_data'),
            ['path IN (?)' => ['smc_webp/converter/custom_cwebp_path', 'smc_webp/converter/custom_cwebp_sha256']]
        );

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
