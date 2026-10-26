<?php
/**
 * SMCstylus_Webp – Module settings.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const ENABLED = 'smc_webp/general/enabled';
    private const QUALITY = 'smc_webp/general/quality';
    private const BUDGET_SECONDS = 'smc_webp/conversion/budget_seconds';
    private const MIN_FREE_DISK_MB = 'smc_webp/conversion/min_free_disk_mb';
    // deployment configuration (app/etc/env.php), never an admin setting: only shell access can set them
    private const CUSTOM_CWEBP_PATH = 'smcstylus/webp/custom_cwebp/path';
    private const CUSTOM_CWEBP_SHA256 = 'smcstylus/webp/custom_cwebp/sha256';
    private const ENCODER = 'smc_webp/conversion/encoder';
    public const ENCODERS = ['auto', 'cwebp', 'gd'];
    private const AJAX_BLOCKS = 'smc_webp/rewrite/ajax_blocks';

    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /** @var DeploymentConfig */
    private DeploymentConfig $deploymentConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param DeploymentConfig $deploymentConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig, DeploymentConfig $deploymentConfig)
    {
        $this->scopeConfig = $scopeConfig;
        $this->deploymentConfig = $deploymentConfig;
    }

    /**
     * Whether pages of the store view are rewritten to serve WebP.
     *
     * @param int|null $storeId
     */
    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * WebP quality, kept between 40 and 95.
     */
    public function quality(): int
    {
        return min(95, max(40, (int)$this->scopeConfig->getValue(self::QUALITY)));
    }

    /**
     * Seconds one cron run may spend converting, kept between 5 and 55.
     */
    public function budgetSeconds(): int
    {
        return min(55, max(5, (int)$this->scopeConfig->getValue(self::BUDGET_SECONDS)));
    }

    /**
     * Free disk space in MB below which conversion pauses.
     */
    public function minFreeDiskMb(): int
    {
        return max(0, (int)$this->scopeConfig->getValue(self::MIN_FREE_DISK_MB));
    }

    /**
     * Which encoders may convert: auto (cwebp, then GD), cwebp (only a cwebp binary) or gd (only PHP GD).
     */
    public function encoder(): string
    {
        $value = strtolower(trim((string)$this->scopeConfig->getValue(self::ENCODER)));

        return in_array($value, self::ENCODERS, true) ? $value : 'auto';
    }

    /**
     * Path of the cwebp binary that replaces the managed one, from app/etc/env.php. Null when empty or not an
     * absolute path.
     */
    public function customCwebpPath(): ?string
    {
        $path = $this->envText(self::CUSTOM_CWEBP_PATH);

        return $path !== null && $path[0] === '/' && !preg_match('/[\x00-\x1f\x7f]/', $path) ? $path : null;
    }

    /**
     * Expected SHA-256 of the custom cwebp binary, from app/etc/env.php, lower case. Null when empty or not 64
     * hexadecimal characters.
     */
    public function customCwebpSha256(): ?string
    {
        $hash = $this->envText(self::CUSTOM_CWEBP_SHA256);
        $hash = $hash === null ? null : strtolower($hash);

        return $hash !== null && preg_match('/^[0-9a-f]{64}$/', $hash) ? $hash : null;
    }

    /**
     * Whether env.php holds a custom cwebp value (of any type) that was dropped because it is not valid.
     */
    public function customCwebpInvalid(): bool
    {
        return ($this->envSet(self::CUSTOM_CWEBP_PATH) && $this->customCwebpPath() === null)
            || ($this->envSet(self::CUSTOM_CWEBP_SHA256) && $this->customCwebpSha256() === null);
    }

    /**
     * Layout block names whose AJAX HTML is rewritten too.
     *
     * @return string[]
     */
    public function ajaxBlocks(): array
    {
        $names = array_map('trim', explode(',', (string)$this->scopeConfig->getValue(self::AJAX_BLOCKS)));

        return array_values(array_filter($names, static fn (string $name): bool => $name !== ''));
    }

    /**
     * Whether the deployment configuration holds anything for the key: anything but null or an empty string, so a
     * value of the wrong type counts as set (and is then invalid).
     *
     * @param string $path
     */
    private function envSet(string $path): bool
    {
        $value = $this->deploymentConfig->get($path);

        return $value !== null && (!is_string($value) || trim($value) !== '');
    }

    /**
     * A trimmed text value of the deployment configuration, null when empty or not a string.
     *
     * @param string $path
     */
    private function envText(string $path): ?string
    {
        $value = $this->deploymentConfig->get($path);
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
