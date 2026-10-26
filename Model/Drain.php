<?php
/**
 * SMCstylus_Webp – Drains the conversion backlog: JPEG/PNG sources in pub/media become `<source>.webp` twins.
 *
 * Runs under MainCore's BoundedRun (one run at a time, wall-clock budget, a failing file never stops the batch).
 * The twin is written at `<media root>/<media path>.webp`, so the page pass finds it even when the source is a
 * symlink. The outcome of the last run is kept in the flag `smc_webp_state`.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Model;

use Magento\Framework\FlagManager;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\MainCore\Model\Fs\DiskFreeGuard;
use SMCstylus\MainCore\Model\Image\MediaPathGuard;
use SMCstylus\MainCore\Model\Image\WebpConverter;
use SMCstylus\MainCore\Model\Job\BoundedRun;
use SMCstylus\MainCore\Model\Job\RunSummary;

class Drain
{
    public const LOCK = 'smcstylus_webp_convert';
    public const FLAG = 'smc_webp_state';
    private const BATCH = 10;
    private const TMP_MAX_AGE = 3600;
    private const SOURCE_EXTENSION = '/\.(?:jpe?g|png)$/iD';

    /** @var BoundedRun */
    private BoundedRun $run;
    /** @var Backlog */
    private Backlog $backlog;
    /** @var Chain */
    private Chain $chain;
    /** @var Config */
    private Config $config;
    /** @var DiskFreeGuard */
    private DiskFreeGuard $disk;
    /** @var MediaPathGuard */
    private MediaPathGuard $guard;
    /** @var WebpConverter */
    private WebpConverter $converter;
    /** @var FlagManager */
    private FlagManager $flags;
    /** @var LoggerManager */
    private LoggerManager $loggers;

    /**
     * @param BoundedRun $run
     * @param Backlog $backlog
     * @param Chain $chain
     * @param Config $config
     * @param DiskFreeGuard $disk
     * @param MediaPathGuard $guard
     * @param WebpConverter $converter
     * @param FlagManager $flags
     * @param LoggerManager $loggers
     */
    public function __construct(
        BoundedRun $run,
        Backlog $backlog,
        Chain $chain,
        Config $config,
        DiskFreeGuard $disk,
        MediaPathGuard $guard,
        WebpConverter $converter,
        FlagManager $flags,
        LoggerManager $loggers
    ) {
        $this->run = $run;
        $this->backlog = $backlog;
        $this->chain = $chain;
        $this->config = $config;
        $this->disk = $disk;
        $this->guard = $guard;
        $this->converter = $converter;
        $this->flags = $flags;
        $this->loggers = $loggers;
    }

    /**
     * Convert queued files until the budget, the file limit or the queue runs out.
     *
     * stoppedBy: lock (another run owns it; nothing is touched), preflight (low disk), budget, limit, empty.
     * With $dryRun nothing is locked, converted or recorded; `claimed` is what a run would pick up now.
     *
     * @param int $budgetSeconds
     * @param int $limit Most files handled (converted or failed) in this run
     * @param bool $dryRun
     * @return RunSummary
     */
    public function run(int $budgetSeconds, int $limit, bool $dryRun = false): RunSummary
    {
        $limit = max(1, $limit);
        if ($dryRun) {
            return new RunSummary(count($this->preview($limit)), 0, 0, 'dry-run', 0.0);
        }
        $logger = $this->loggers->getForModule('SMCstylus_Webp');
        $root = $this->guard->mediaRoot();
        $previous = $this->flags->getFlagData(self::FLAG);
        $wasHalted = is_array($previous) && ($previous['haltReason'] ?? null) === 'disk';
        $wasBlocked = is_array($previous) && ($previous['haltReason'] ?? null) === 'no-cwebp';
        $binary = null;
        $binaryResolved = false;
        $quality = $this->config->quality();
        $handled = 0;
        $limited = false;
        $halt = null;
        $marked = null;
        $dirs = [];

        $claimBatch = function () use (&$handled, &$limited, $limit): array {
            $left = $limit - $handled;
            if ($left <= 0) {
                $limited = true;
                return [];
            }
            return $this->backlog->claim(min(self::BATCH, $left));
        };
        $blockedReason = null;
        $preflight = function () use (&$halt, &$blockedReason, $wasHalted, $wasBlocked, $root, $logger): bool {
            // encoder = cwebp only: with no usable cwebp nothing is converted (GD is never a stand-in)
            if ($this->chain->blocked()) {
                $halt = 'no-cwebp';
                $blockedReason = $this->chain->describe()['reason'];
                if (!$wasBlocked) {
                    $logger->warning('WebP conversion paused: ' . $blockedReason);
                }
                return false;
            }
            $min = $this->config->minFreeDiskMb();
            if ($this->disk->hasAtLeastMb($root, $min)) {
                $halt = null;
                return true;
            }
            $halt = 'disk';
            // cron starts a new process every minute: log the transition, not every run
            if (!$wasHalted) {
                $logger->warning('WebP conversion paused: less than ' . $min . ' MB free under pub/media.');
            }
            return false;
        };
        $process = function (array $row) use (&$handled, &$marked, &$dirs, &$binary, &$binaryResolved, $root, $quality): void {
            $handled++;
            $path = (string)$row['media_path'];
            $marked = null;
            if (!$this->guard->isValidRelative($path) || preg_match(self::SOURCE_EXTENSION, $path) !== 1) {
                $this->backlog->mark($path, 'refused', 'Not a jpg, jpeg or png under pub/media');
                return;
            }
            $source = $this->guard->confine($path);
            if ($source === null) {
                if (!is_file($root . '/' . $path)) {
                    $this->backlog->remove($path);
                } else {
                    $this->backlog->mark($path, 'refused', 'Source is outside the public media area');
                }
                return;
            }
            // A symlinked folder must not carry the twin out of pub/media or into a private root
            $realDir = realpath($root . '/' . dirname($path));
            if ($realDir === false || !$this->isPublicDirectory($realDir, $root)) {
                $this->backlog->mark($path, 'refused', 'Target folder is outside the public media area');
                return;
            }
            if ($this->hasFreshTwin($path)) {
                $this->backlog->mark($path, 'done', null, 'existing');
                return;
            }
            // written through the checked real folder, not the textual path
            $target = $realDir . '/' . basename($path) . '.webp';
            $dirs[$realDir] = true;
            if (!$binaryResolved) {
                // after the lock: a minute that finds the lock taken spawns nothing
                $binary = $this->chain->binary();
                $binaryResolved = true;
            }
            $result = $this->converter->convert($source, $target, $quality, $binary);
            $this->backlog->mark($path, $result);
            $marked = $path;
            if ($result->status === 'failed') {
                throw new \RuntimeException($result->error);
            }
        };
        $onFailure = function (array $row, \Throwable $e) use (&$marked, $logger): void {
            $path = (string)$row['media_path'];
            $logger->warning('WebP conversion of ' . $path . ' failed: ' . $e->getMessage());
            if ($marked !== $path) {
                $this->backlog->mark($path, 'failed', $e->getMessage());
            }
        };

        $summary = $this->run->execute(self::LOCK, $budgetSeconds, $claimBatch, $process, $preflight, $onFailure);
        if ($summary->stoppedBy === 'lock') {
            return $summary;
        }
        if ($summary->stoppedBy === 'empty' && $limited) {
            $summary = new RunSummary($summary->claimed, $summary->processed, $summary->failed, 'limit', $summary->seconds);
        }
        $this->saveState($summary, $halt, $this->sweepTmp(array_keys($dirs)), $binaryResolved, is_array($previous) ? $previous : [], $blockedReason);

        return $summary;
    }

    /**
     * Media paths a run would pick up now, oldest first.
     *
     * @param int $limit
     * @return string[]
     */
    public function preview(int $limit): array
    {
        return array_map(static fn (array $row): string => (string)$row['media_path'], $this->backlog->claim($limit));
    }

    /**
     * Whether `<path>.webp` is a non-empty file not older than its source. Checked on disk every time.
     *
     * @param string $mediaPath
     * @return bool
     */
    public function hasFreshTwin(string $mediaPath): bool
    {
        $source = $this->guard->mediaRoot() . '/' . $mediaPath;
        $twin = $source . '.webp';
        clearstatcache(true, $source);
        clearstatcache(true, $twin);
        $size = @filesize($twin);
        $sourceTime = @filemtime($source);
        return $size !== false && $size > 0 && $sourceTime !== false && (int)filemtime($twin) >= $sourceTime;
    }

    /**
     * Whether a real folder path is pub/media itself or inside it, not under a private root and has no hidden segment.
     *
     * @param string $realDir
     * @param string $root
     * @return bool
     */
    private function isPublicDirectory(string $realDir, string $root): bool
    {
        if ($realDir === $root) {
            return true;
        }
        if (!str_starts_with($realDir, $root . '/')) {
            return false;
        }
        $parts = explode('/', substr($realDir, strlen($root) + 1));
        if (in_array(strtolower($parts[0]), MediaPathGuard::PRIVATE_ROOTS, true)) {
            return false;
        }
        foreach ($parts as $part) {
            if ($part === '' || $part[0] === '.') {
                return false;
            }
        }
        return true;
    }

    /**
     * Delete encoder leftovers (`*.webp.tmp.<pid>.<8 hex>`, left by a killed process) older than an hour.
     *
     * @param string[] $dirs Real folder paths already checked by isPublicDirectory()
     * @return int Files deleted
     */
    private function sweepTmp(array $dirs): int
    {
        $deleted = 0;
        foreach ($dirs as $dir) {
            foreach (@scandir($dir) ?: [] as $name) {
                $file = $dir . '/' . $name;
                if (preg_match('/\.webp\.tmp\.\d+\.[0-9a-f]{8}$/D', $name) === 1 && is_file($file) && !is_link($file)
                    && (int)@filemtime($file) < time() - self::TMP_MAX_AGE && @unlink($file)
                ) {
                    $deleted++;
                }
            }
        }
        return $deleted;
    }

    /**
     * @param RunSummary $summary
     * @param string|null $halt
     * @param int $swept
     * @param bool $binaryResolved Whether this run asked the chain for a binary
     * @param array<string,mixed> $previous State of the previous run
     * @param string|null $haltDetail Why no cwebp was usable, when haltReason is no-cwebp
     * @return void
     */
    private function saveState(
        RunSummary $summary,
        ?string $halt,
        int $swept,
        bool $binaryResolved,
        array $previous,
        ?string $haltDetail = null
    ): void
    {
        // An empty or paused run must not probe the converters (cron runs every minute, `cwebp -version` is a
        // process): it keeps what the last run that converted something reported.
        if ($binaryResolved) {
            $info = $this->chain->describe();
            $encoder = $info['kind'];
            $version = $info['version'] !== null ? strtok($info['version'], "\r\n") : null;
            $binaryPath = $info['path'];
        } else {
            $encoder = $previous['encoder'] ?? null;
            $version = $previous['binaryVersion'] ?? null;
            $binaryPath = $previous['binaryPath'] ?? null;
        }
        $free = @disk_free_space($this->guard->mediaRoot());
        $this->flags->saveFlag(self::FLAG, [
            'encoder' => $encoder,
            'binaryVersion' => $version,
            'binaryPath' => $binaryPath,
            'lastRun' => gmdate('Y-m-d\TH:i:s\Z'),
            'claimed' => $summary->claimed,
            'processed' => $summary->processed,
            'failed' => $summary->failed,
            'stoppedBy' => $summary->stoppedBy,
            'seconds' => round($summary->seconds, 2),
            'diskFreeMb' => $free === false ? null : (int)floor($free / 1048576),
            'haltReason' => $halt,
            'tmpSwept' => $swept,
            'haltDetail' => $haltDetail,
        ]);
    }
}
