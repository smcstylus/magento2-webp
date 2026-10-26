<?php
/**
 * SMCstylus_Webp – Variant image JSON: adds `<key>_webp` next to the image URLs of configurable and swatch data.
 *
 * Covers the configurable product config (`images` per child) and the swatch media gallery. A key is added only
 * when the URL has a fresh WebP twin; every other key and value stays as Magento built it. Images seen without
 * a twin are queued for conversion, like the page pass does.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Plugin;

use Magento\ConfigurableProduct\Block\Product\View\Type\Configurable;
use Magento\Swatches\Helper\Data as SwatchHelper;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\Webp\Model\Backlog;
use SMCstylus\Webp\Model\Config;
use SMCstylus\Webp\Model\Twin;

class VariantImages
{
    /** Image URL keys that get a `_webp` sibling (configurable: thumb/img/full; swatch: small/medium/large). */
    private const URL_KEYS = ['thumb', 'img', 'full', 'small', 'medium', 'large'];

    /** @var Config */
    private Config $config;
    /** @var Twin */
    private Twin $twin;
    /** @var Backlog */
    private Backlog $backlog;
    /** @var LoggerManager */
    private LoggerManager $logger;

    /**
     * @param Config $config
     * @param Twin $twin
     * @param Backlog $backlog
     * @param LoggerManager $logger
     */
    public function __construct(Config $config, Twin $twin, Backlog $backlog, LoggerManager $logger)
    {
        $this->config = $config;
        $this->twin = $twin;
        $this->backlog = $backlog;
        $this->logger = $logger;
    }

    /**
     * Add the WebP keys to `images[childId][i]` of the configurable JSON config.
     *
     * @param Configurable $subject
     * @param mixed $result JSON string
     * @return mixed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGetJsonConfig(Configurable $subject, $result)
    {
        if (!is_string($result) || !$this->config->isEnabled()) {
            return $result;
        }
        try {
            $data = json_decode($result, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data) || !is_array($data['images'] ?? null)) {
                return $result;
            }
            foreach ($data['images'] as $childId => $images) {
                foreach (is_array($images) ? $images : [] as $i => $image) {
                    $data['images'][$childId][$i] = $this->withTwins($image);
                }
            }
            $encoded = json_encode($data, JSON_THROW_ON_ERROR);
            $this->queueMisses();
            return $encoded;
        } catch (\Throwable $e) {
            $this->logger->once('webp', 'warning', 'variant-json', 'Variant image JSON left as is: ' . $e->getMessage());
            return $result;
        } finally {
            $this->twin->reset();
        }
    }

    /**
     * Add the WebP keys to the swatch media gallery (base image and `gallery` items).
     *
     * @param SwatchHelper $subject
     * @param mixed $result
     * @return mixed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGetProductMediaGallery(SwatchHelper $subject, $result)
    {
        if (!is_array($result) || $result === [] || !$this->config->isEnabled()) {
            return $result;
        }
        try {
            $out = $this->withTwins($result);
            foreach (is_array($result['gallery'] ?? null) ? $result['gallery'] : [] as $id => $item) {
                $out['gallery'][$id] = $this->withTwins($item);
            }
            $this->queueMisses();
            return $out;
        } catch (\Throwable $e) {
            $this->logger->once('webp', 'warning', 'variant-json', 'Swatch gallery left as is: ' . $e->getMessage());
            return $result;
        } finally {
            $this->twin->reset();
        }
    }

    /**
     * The image data with a `<key>_webp` after each URL key that has a fresh twin.
     *
     * @param mixed $image
     * @return mixed
     */
    private function withTwins($image)
    {
        if (!is_array($image)) {
            return $image;
        }
        $out = [];
        foreach ($image as $key => $value) {
            $out[$key] = $value;
            if (in_array($key, self::URL_KEYS, true) && is_string($value) && !isset($image[$key . '_webp'])) {
                $twin = $this->twin->twinUrl($value);
                if ($twin !== null) {
                    $out[$key . '_webp'] = $twin;
                }
            }
        }
        return $out;
    }

    /**
     * Send the misses of this pass to the backlog. A database error never breaks the JSON.
     */
    private function queueMisses(): void
    {
        try {
            $misses = $this->twin->misses();
            if ($misses !== []) {
                $this->backlog->enqueue($misses);
            }
        } catch (\Throwable $e) {
            $this->logger->once('webp', 'warning', 'enqueue', 'Backlog enqueue skipped: ' . $e->getMessage());
        }
    }
}
