<?php
/**
 * SMCstylus_Webp – Status of the module for the About page and `smcstylus:webp:status`.
 *
 * snapshot() starts no process: it reads the stored outcome of the last conversion run and of the last
 * cwebp install, the encoder setting, the custom cwebp of env.php (configured, valid), the backlog counters, the PHP GD capabilities and the free disk space. The converter that
 * is in use right now is Chain::describe(), which may run `cwebp -version`; only the command asks for it.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Model;

use Magento\Framework\FlagManager;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Model\Image\MediaPathGuard;
use SMCstylus\MainCore\Model\Process\Runner;

class Status
{
    public const INSTALL_FLAG = 'smc_webp_cwebp';
    private const CACHE_ROOT = 'catalog/product/cache';
    private const MAX_ENTRIES = 200000;

    /** @var Config */
    private Config $config;
    /** @var Backlog */
    private Backlog $backlog;
    /** @var Runner */
    private Runner $runner;
    /** @var FlagManager */
    private FlagManager $flags;
    /** @var MediaPathGuard */
    private MediaPathGuard $guard;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;

    /**
     * @param Config $config
     * @param Backlog $backlog
     * @param Runner $runner
     * @param FlagManager $flags
     * @param MediaPathGuard $guard
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        Config $config,
        Backlog $backlog,
        Runner $runner,
        FlagManager $flags,
        MediaPathGuard $guard,
        StoreManagerInterface $storeManager
    ) {
        $this->config = $config;
        $this->backlog = $backlog;
        $this->runner = $runner;
        $this->flags = $flags;
        $this->guard = $guard;
        $this->storeManager = $storeManager;
    }

    /**
     * Where the module stands, without starting a process.
     *
     * stores: id, code, name, enabled per store view. encoder: what the last conversion run used (system, managed,
     * custom, gd; null before the first run). managedInstall: the outcome of the last install-cwebp (null when it
     * never ran), reported next to managedPresent, the file on disk, because a failed reinstall leaves a working
     * binary in place. counts and bytesSaved are null when the backlog table cannot be read.
     *
     * @return array{
     *   stores: array<int,array{id:int,code:string,name:string,enabled:bool}>,
     *   gdWebp: bool, processExecution: bool, encoder: ?string, binaryVersion: ?string,
     *   managedInstall: ?array, managedPresent: bool,
     *   counts: ?array<string,int>, bytesSaved: ?int,
     *   lastRun: ?string, claimed: int, processed: int, failed: int, stoppedBy: ?string, seconds: ?float,
     *   haltReason: ?string, haltDetail: ?string, tmpSwept: int, binaryPath: ?string, encoderSetting: string,
     *   custom: array{configured: bool, valid: bool},
     *   diskFreeMb: ?int, diskFloorMb: int, diskLow: bool
     * }
     */
    public function snapshot(): array
    {
        $stores = [];
        foreach ($this->storeManager->getStores() as $store) {
            $stores[] = [
                'id' => (int)$store->getId(),
                'code' => (string)$store->getCode(),
                'name' => (string)$store->getName(),
                'enabled' => $this->config->isEnabled((int)$store->getId()),
            ];
        }
        try {
            $counts = $this->backlog->counts();
            $saved = $this->backlog->bytesSaved();
        } catch (\Throwable $e) {
            $counts = null;
            $saved = null;
        }
        $state = $this->flags->getFlagData(Drain::FLAG);
        $state = is_array($state) ? $state : [];
        $install = $this->flags->getFlagData(self::INSTALL_FLAG);
        $free = @disk_free_space($this->guard->mediaRoot() ?: BP . '/pub/media');
        $freeMb = $free === false ? null : (int)floor($free / 1048576);
        $floor = $this->config->minFreeDiskMb();

        return [
            'stores' => $stores,
            'gdWebp' => function_exists('imagetypes') && (imagetypes() & IMG_WEBP) !== 0,
            'processExecution' => $this->runner->isAvailable(),
            'encoder' => $this->text($state['encoder'] ?? null),
            'binaryVersion' => $this->text($state['binaryVersion'] ?? null),
            'binaryPath' => $this->text($state['binaryPath'] ?? null),
            'encoderSetting' => $this->config->encoder(),
            'custom' => [
                'configured' => $this->config->customCwebpPath() !== null || $this->config->customCwebpInvalid(),
                'valid' => $this->config->customCwebpPath() !== null && $this->config->customCwebpSha256() !== null,
            ],
            'managedInstall' => is_array($install) ? $install : null,
            'managedPresent' => is_file(Chain::MANAGED_PATH),
            'counts' => $counts,
            'bytesSaved' => $saved,
            'lastRun' => $this->text($state['lastRun'] ?? null),
            'claimed' => (int)($state['claimed'] ?? 0),
            'processed' => (int)($state['processed'] ?? 0),
            'failed' => (int)($state['failed'] ?? 0),
            'stoppedBy' => $this->text($state['stoppedBy'] ?? null),
            'seconds' => isset($state['seconds']) ? (float)$state['seconds'] : null,
            'haltReason' => $this->text($state['haltReason'] ?? null),
            'haltDetail' => $this->text($state['haltDetail'] ?? null),
            'tmpSwept' => (int)($state['tmpSwept'] ?? 0),
            'diskFreeMb' => $freeMb,
            'diskFloorMb' => $floor,
            'diskLow' => $freeMb === null || $freeMb < $floor,
        ];
    }

    /**
     * Rasters and twins per top-level folder of the product image cache (one per image-resize configuration hash).
     * Walks the disk, so only the command uses it. Symlinked folders are not entered.
     *
     * @param int $maxEntries Most directory entries looked at
     * @return array{dirs: array<string,array{rasters:int,twins:int,legacy:int}>, truncated: bool}
     */
    public function cacheFolders(int $maxEntries = self::MAX_ENTRIES): array
    {
        $root = $this->guard->mediaRoot();
        $base = $root === '' ? false : realpath($root . '/' . self::CACHE_ROOT);
        $dirs = [];
        if ($base === false || !is_dir($base)) {
            return ['dirs' => $dirs, 'truncated' => false];
        }
        $seen = 0;
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY,
            \RecursiveIteratorIterator::CATCH_GET_CHILD
        );
        foreach ($files as $file) {
            if (++$seen > $maxEntries) {
                return ['dirs' => $dirs, 'truncated' => true];
            }
            $relative = substr($file->getPathname(), strlen($base) + 1);
            $folder = strstr($relative, '/', true);
            if ($folder === false || !$file->isFile()) {
                continue;
            }
            $dirs[$folder] ??= ['rasters' => 0, 'twins' => 0, 'legacy' => 0];
            if (preg_match('/\.(?:jpe?g|png)\.webp$/iD', $relative) === 1) {
                $dirs[$folder]['twins']++;
            } elseif (preg_match('/\.webp$/iD', $relative) === 1) {
                $dirs[$folder]['legacy']++;
            } elseif (preg_match('/\.(?:jpe?g|png)$/iD', $relative) === 1) {
                $dirs[$folder]['rasters']++;
            }
        }
        ksort($dirs);

        return ['dirs' => $dirs, 'truncated' => false];
    }

    /**
     * @param mixed $value
     * @return string|null
     */
    private function text($value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
