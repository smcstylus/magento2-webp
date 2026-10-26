<?php
/**
 * SMCstylus_Webp – Adopts the WebP files an older tool left next to the images (`x.webp` beside `x.jpg`).
 *
 * Phase 1 hard-links each valid legacy `x.webp` as the module's twin `x.jpg.webp` and records it in the backlog
 * (`done`, encoder `legacy`). Phase 2 (drop legacy) removes the old `x.webp` names once the twin is the same file,
 * but only under catalog/product/cache; files that cannot be adopted are only reported. Both phases can run as a
 * dry run that changes nothing.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Model;

use SMCstylus\MainCore\Model\Image\MediaPathGuard;

class Adopt
{
    public const DEFAULT_ROOTS = ['catalog/product/cache', 'wysiwyg', 'logo', 'smcstylus', 'amasty'];
    public const REMINDER = 'Run bin/magento cache:clean full_page and purge the CDN cache.';
    public const DROP_WARNING = 'Run only after Yireo (or any other WebP module) is disabled on every store.';
    /** The only folder whose legacy names may be removed: Magento generates it, content never links into it. */
    private const CACHE_ROOT = 'catalog/product/cache';
    private const PRODUCT_ROOT = 'catalog/product';
    /** Most directory entries looked at per root. */
    private const MAX_ENTRIES = 500000;
    private const SOURCE_EXTENSIONS = ['jpg', 'jpeg', 'png'];

    /** @var Backlog */
    private Backlog $backlog;
    /** @var MediaPathGuard */
    private MediaPathGuard $guard;

    /**
     * @param Backlog $backlog
     * @param MediaPathGuard $guard
     */
    public function __construct(Backlog $backlog, MediaPathGuard $guard)
    {
        $this->backlog = $backlog;
        $this->guard = $guard;
    }

    /**
     * Real path of a folder given relative to pub/media, null when it is not a folder inside it that files may be
     * published from (the folder name goes through the same rules as a file in it). catalog/product itself is
     * refused, only catalog/product/cache and below is accepted there: the originals are referenced by products.
     *
     * @param string $path
     * @return string|null
     */
    public function directory(string $path): ?string
    {
        $root = $this->guard->mediaRoot();
        $path = trim($path, '/');
        if ($root === '' || !$this->guard->isValidRelative($path . '/x.jpg')) {
            return null;
        }
        $real = realpath($root . '/' . $path);
        if ($real === false || !is_dir($real) || !$this->isPublicDirectory($real, $root)
            || $real === $root || !$this->guard->isValidRelative(substr($real, strlen($root) + 1) . '/x.jpg')
            || !$this->isAllowedFolder(substr($real, strlen($root) + 1))
        ) {
            return null;
        }
        return $real;
    }

    /**
     * Walk the folders (real paths from directory()) and adopt, or drop, the legacy WebP files in them.
     *
     * Categories (each a list of media paths of the legacy file): adopted, skipped-ambiguous (more than one
     * sibling), skipped-invalid (the entry ends with the reason), skipped-existing (the twin name is taken),
     * skipped-link-failed, error-backlog (linked, but the backlog write failed) in phase 1; in phase 2 dropped
     * (under catalog/product/cache only; the twin is the same file), kept-outside-cache (same, but elsewhere:
     * content may link to the name), skipped-ambiguous, skipped-invalid, skipped-not-adopted,
     * skipped-unlink-failed; stopped-entry-limit (folders where the walk gave up). Ambiguous and invalid legacy
     * files are only reported, never deleted. Files with no sibling image are not ours and are not listed. With
     * $dryRun the lists say what would happen.
     *
     * @param string[] $directories
     * @param bool $dropLegacy
     * @param bool $dryRun
     * @return array<string,string[]>
     */
    public function run(array $directories, bool $dropLegacy, bool $dryRun): array
    {
        $result = [];
        $root = $this->guard->mediaRoot();
        foreach ($directories as $start) {
            $seen = 0;
            $stack = [$start];
            while ($stack !== []) {
                $dir = array_pop($stack);
                // each folder is confined on its own: the walk never trusts a path it did not resolve itself
                $real = realpath($dir);
                if ($real === false || !$this->isPublicDirectory($real, $root)
                    || !$this->isAllowedFolder(substr($real, strlen($root) + 1))
                ) {
                    continue;
                }
                $names = @scandir($real);
                if ($names === false) {
                    continue;
                }
                $present = array_flip($names);
                foreach ($names as $name) {
                    if ($name === '.' || $name === '..') {
                        continue;
                    }
                    if (++$seen > self::MAX_ENTRIES) {
                        $result['stopped-entry-limit'][] = $start;
                        continue 3;
                    }
                    $file = $real . '/' . $name;
                    if (is_link($file)) {
                        continue;
                    }
                    if (is_dir($file)) {
                        $stack[] = $file;
                    } elseif (str_ends_with($name, '.webp') && strlen($name) > 5 && is_file($file)) {
                        [$category, $reason] = $this->handle($real, $name, $present, $dropLegacy, $dryRun);
                        if ($category !== null) {
                            $result[$category][] = substr($file, strlen($root) + 1) . ($reason !== null ? ' (' . $reason . ')' : '');
                        }
                    }
                }
            }
        }
        return $result;
    }

    /**
     * @param string $dir Real folder
     * @param string $name Legacy file name (`x.webp`)
     * @param array<string,int> $present Names in the folder (as keys)
     * @param bool $dropLegacy
     * @param bool $dryRun
     * @return array{0:?string,1:?string} Category (null when the file is not a legacy twin of an image) and reason
     */
    private function handle(string $dir, string $name, array $present, bool $dropLegacy, bool $dryRun): array
    {
        $stem = substr($name, 0, -5);
        // `x.png.webp` is a twin made by this module, not a legacy file
        if (preg_match('/\.(?:jpe?g|png)$/i', $stem) === 1) {
            return [null, null];
        }
        $legacy = $dir . '/' . $name;
        $siblings = [];
        foreach (self::SOURCE_EXTENSIONS as $ext) {
            $source = $dir . '/' . $stem . '.' . $ext;
            if (isset($present[$stem . '.' . $ext]) && is_file($source)
                && $this->guard->isValidRelative(substr($source, strlen($this->guard->mediaRoot()) + 1))
            ) {
                $siblings[$ext] = $source;
            }
        }
        if ($siblings === [] || !$this->guard->isValidRelative(substr($legacy, strlen($this->guard->mediaRoot()) + 1))) {
            return [null, null];
        }

        if ($dropLegacy) {
            $inCache = str_starts_with(substr($dir, strlen($this->guard->mediaRoot()) + 1) . '/', self::CACHE_ROOT . '/');
            foreach ($siblings as $source) {
                if ($this->isSameFile($legacy, $source . '.webp')) {
                    if (!$inCache) {
                        return ['kept-outside-cache', null];
                    }
                    return [$dryRun || @unlink($legacy) ? 'dropped' : 'skipped-unlink-failed', null];
                }
            }
        }
        if (count($siblings) > 1) {
            return ['skipped-ambiguous', null];
        }
        $source = (string)reset($siblings);
        $reason = $this->invalidReason($legacy, $source);
        if ($reason !== null) {
            return ['skipped-invalid', $reason];
        }
        if ($dropLegacy) {
            return ['skipped-not-adopted', null];
        }
        $twin = $source . '.webp';
        if (file_exists($twin) || is_link($twin)) {
            // an earlier run may have linked without recording it
            if (!$dryRun && $this->isSameFile($legacy, $twin) && !$this->record($source)) {
                return ['error-backlog', null];
            }
            return ['skipped-existing', null];
        }
        if ($dryRun) {
            return ['adopted', null];
        }
        // a hard link only: when it cannot be made (another device) nothing is copied
        if (!@link($legacy, $twin)) {
            return ['skipped-link-failed', null];
        }
        return [$this->record($source) ? 'adopted' : 'error-backlog', null];
    }

    /**
     * Backlog row `done`, encoder `legacy`; a database error is not allowed to stop the walk.
     *
     * @param string $source
     * @return bool
     */
    private function record(string $source): bool
    {
        try {
            $this->backlog->mark(substr($source, strlen($this->guard->mediaRoot()) + 1), 'done', null, 'legacy');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Whether two names are the same file: both regular (not links), same device and inode.
     *
     * @param string $legacy
     * @param string $twin
     * @return bool
     */
    private function isSameFile(string $legacy, string $twin): bool
    {
        $a = @lstat($legacy);
        $b = @lstat($twin);
        return $a !== false && $b !== false && !is_link($legacy) && !is_link($twin)
            && $a['ino'] === $b['ino'] && $a['dev'] === $b['dev'];
    }

    /**
     * Why a legacy file cannot be adopted, null when it can: RIFF....WEBP header, not empty, not older than the
     * source, smaller than it and the same width and height.
     *
     * @param string $legacy
     * @param string $source
     * @return string|null
     */
    private function invalidReason(string $legacy, string $source): ?string
    {
        clearstatcache(true, $legacy);
        clearstatcache(true, $source);
        $l = @stat($legacy);
        $s = @stat($source);
        if ($l === false || $s === false) {
            return 'unreadable';
        }
        if ($l['size'] <= 0) {
            return 'empty';
        }
        if ($l['mtime'] < $s['mtime']) {
            return 'older than the source';
        }
        if ($l['size'] >= $s['size']) {
            return 'not smaller than the source';
        }
        $handle = @fopen($legacy, 'rb');
        if ($handle === false) {
            return 'unreadable';
        }
        $head = (string)fread($handle, 12);
        fclose($handle);
        if (strlen($head) !== 12 || substr($head, 0, 4) !== 'RIFF' || substr($head, 8, 4) !== 'WEBP') {
            return 'not a WebP file';
        }
        $a = @getimagesize($legacy);
        $b = @getimagesize($source);
        return $a !== false && $b !== false && $a[0] === $b[0] && $a[1] === $b[1] ? null : 'dimensions differ';
    }

    /**
     * Whether a folder (relative to pub/media) may be scanned: inside catalog/product only catalog/product/cache
     * and below, because the originals there are referenced by products and must never be touched.
     *
     * @param string $relative
     * @return bool
     */
    private function isAllowedFolder(string $relative): bool
    {
        $relative = strtolower($relative) . '/';
        return !str_starts_with($relative, self::PRODUCT_ROOT . '/') || str_starts_with($relative, self::CACHE_ROOT . '/');
    }

    /**
     * Whether a real folder path is inside pub/media, not under a private root and has no hidden segment
     * (same rule as Drain::isPublicDirectory(); kept here so this class does not need the drain).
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
}
