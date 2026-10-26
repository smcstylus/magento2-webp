<?php
/**
 * SMCstylus_Webp – View model for templates (theme, Blog, MegaMenu) that print their own images.
 *
 * Its `<picture>` output is left alone by the page pass, so nothing is wrapped twice. Misses recorded here are
 * queued by the page pass of the same request.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use SMCstylus\Webp\Model\Config;
use SMCstylus\Webp\Model\Html\Rewriter;
use SMCstylus\Webp\Model\Twin;

class Picture implements ArgumentInterface
{
    /** @var Config */
    private Config $config;
    /** @var Twin */
    private Twin $twin;
    /** @var Rewriter */
    private Rewriter $rewriter;

    /**
     * @param Config $config
     * @param Twin $twin
     * @param Rewriter $rewriter
     */
    public function __construct(Config $config, Twin $twin, Rewriter $rewriter)
    {
        $this->config = $config;
        $this->twin = $twin;
        $this->rewriter = $rewriter;
    }

    /**
     * Whether WebP is served on the current store view.
     */
    public function isEnabled(): bool
    {
        return $this->config->isEnabled();
    }

    /**
     * URL of the fresh WebP twin of an image URL; null when disabled or there is none.
     *
     * @param string $url
     * @return string|null
     */
    public function twinUrl(string $url): ?string
    {
        return $this->isEnabled() ? $this->twin->twinUrl($url) : null;
    }

    /**
     * The `<img>` tag wrapped in `<picture>` when it has a twin; the tag unchanged otherwise or when disabled.
     *
     * @param string $imgTag
     * @return string
     */
    public function picture(string $imgTag): string
    {
        return $this->isEnabled() ? $this->rewriter->rewrite($imgTag) : $imgTag;
    }
}
