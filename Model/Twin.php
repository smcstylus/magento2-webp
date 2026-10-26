<?php
/**
 * SMCstylus_Webp – Maps an image URL of the storefront to its WebP twin.
 *
 * Read-only: a twin is `<source>.webp` next to the source in pub/media. A source without a fresh twin is
 * remembered as a miss, so the page pass can queue it for conversion.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Model;

use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Model\Image\MediaPathGuard;

class Twin
{
    /** Most misses kept per request. */
    private const MAX_MISSES = 50;
    private const SOURCE_EXTENSION = '/\.(?:jpe?g|png)$/iD';

    /** @var MediaPathGuard */
    private MediaPathGuard $guard;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var string[]|null URL prefixes under which pub/media is served, longest first */
    private ?array $prefixes = null;
    /** @var string|null */
    private ?string $mediaRoot = null;
    /** @var array<string,bool> */
    private array $fresh = [];
    /** @var array<string,true> */
    private array $misses = [];

    /**
     * @param MediaPathGuard $guard
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(MediaPathGuard $guard, StoreManagerInterface $storeManager)
    {
        $this->guard = $guard;
        $this->storeManager = $storeManager;
    }

    /**
     * Path relative to pub/media of a jpg/jpeg/png URL served from the media directory of this store, or null.
     *
     * @param string $url
     * @return string|null
     */
    public function urlToMediaPath(string $url): ?string
    {
        if ($url === '' || strpbrk($url, '?#') !== false) {
            return null;
        }
        foreach ($this->prefixes() as $prefix) {
            if (!str_starts_with($url, $prefix)) {
                continue;
            }
            $path = rawurldecode(substr($url, strlen($prefix)));
            return preg_match(self::SOURCE_EXTENSION, $path) === 1 && $this->guard->isValidRelative($path)
                ? $path
                : null;
        }
        return null;
    }

    /**
     * The URL of the twin (the URL plus `.webp`) when a fresh one exists; otherwise null, and the source is
     * remembered as a miss when it exists.
     *
     * @param string $url
     * @return string|null
     */
    public function twinUrl(string $url): ?string
    {
        $path = $this->urlToMediaPath($url);
        if ($path === null) {
            return null;
        }
        if ($this->freshTwin($path)) {
            return $url . '.webp';
        }
        // A missing source cannot be converted: not a miss
        if (count($this->misses) < self::MAX_MISSES && is_file($this->root() . '/' . $path)) {
            $this->misses[$path] = true;
        }
        return null;
    }

    /**
     * Whether `<path>.webp` is a non-empty file not older than its source. Memoised per path.
     *
     * @param string $mediaPath
     * @return bool
     */
    public function freshTwin(string $mediaPath): bool
    {
        if (isset($this->fresh[$mediaPath])) {
            return $this->fresh[$mediaPath];
        }
        $source = $this->root() . '/' . $mediaPath;
        $twin = $source . '.webp';
        $fresh = false;
        if (is_file($twin) && (int)filesize($twin) > 0) {
            $sourceTime = @filemtime($source);
            $fresh = $sourceTime !== false && (int)filemtime($twin) >= $sourceTime;
        }
        return $this->fresh[$mediaPath] = $fresh;
    }

    /**
     * Media paths seen without a fresh twin, unique, at most 50.
     *
     * @return string[]
     */
    public function misses(): array
    {
        return array_map('strval', array_keys($this->misses));
    }

    /**
     * Forget the misses and what was learned about the files.
     */
    public function reset(): void
    {
        $this->misses = [];
        $this->fresh = [];
    }

    /**
     * Real path of pub/media, read once.
     */
    private function root(): string
    {
        return $this->mediaRoot ??= $this->guard->mediaRoot();
    }

    /**
     * The URL starts that mean "pub/media": the media base URLs of the current store (secure and not, with and
     * without the scheme), their path, and /pub/media/.
     *
     * @return string[]
     */
    private function prefixes(): array
    {
        if ($this->prefixes !== null) {
            return $this->prefixes;
        }
        $list = ['/pub/media/'];
        try {
            $store = $this->storeManager->getStore();
            foreach ([false, true] as $secure) {
                $base = (string)$store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA, $secure);
                $path = (string)parse_url($base, PHP_URL_PATH);
                if (!str_starts_with($base, 'http')) {
                    continue;
                }
                array_push($list, $base, (string)preg_replace('#^https?:#i', '', $base), rtrim($path, '/') . '/');
            }
        } catch (\Throwable) {
            // no current store: only the relative forms
            $list[] = '/media/';
        }
        $list = array_values(array_unique(array_filter($list, static fn (string $p): bool => $p !== '/')));
        usort($list, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $this->prefixes = $list;
    }
}
