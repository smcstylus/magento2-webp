<?php
/**
 * SMCstylus_Webp – Wraps `<img>` tags that have a WebP twin in `<picture>`.
 *
 * One pass over the markup. Scripts, comments and existing `<picture>` elements are matched only to be skipped,
 * so nothing inside them is touched. The original tag is kept byte for byte inside the new `<picture>`.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Model\Html;

use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\Webp\Model\Twin;

class Rewriter
{
    /**
     * Every token that is not an `<img>` in element content is consumed and skipped with (*SKIP)(*F), so the callback
     * only sees `<img>` tags that are not inside a script, comment, picture, raw-text/inert element or an attribute
     * value of another tag. Containers are unrolled and possessive (no lazy dot, no per-iteration backtrack state)
     * so a script of over 1 MB stays within the PCRE limits; the last skipped alternative is any other tag,
     * quote-aware.
     */
    private const TOKEN = '/(?:'
        . '<(script|picture|style|textarea|title|xmp|iframe|noembed|noframes|noscript|template)\b'
        . '[^<]*+(?:<(?!\/\1\s*>)[^<]*+)*+<\/\1\s*>'
        . '|<!--[^-]*+(?:-(?!->)[^-]*+)*+-->'
        . '|<\/?(?!img\b)[a-z][^>"\']*+(?:(?:"[^"]*"|\'[^\']*\')[^>"\']*+)*+>'
        . ')(*SKIP)(*F)|<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/is';
    /** One attribute: name, then an optional double-quoted, single-quoted or bare value. */
    private const ATTRIBUTE = '/([^\s"\'<>\/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/';
    /** Longest `<img>` token that is rewritten. */
    private const MAX_TAG_BYTES = 4096;

    /** @var Twin */
    private Twin $twin;
    /** @var LoggerManager */
    private LoggerManager $logger;

    /**
     * @param Twin $twin
     * @param LoggerManager $logger
     */
    public function __construct(Twin $twin, LoggerManager $logger)
    {
        $this->twin = $twin;
        $this->logger = $logger;
    }

    /**
     * The markup with every eligible `<img>` wrapped in `<picture>`; the input itself on any failure.
     *
     * @param string $html
     * @return string
     */
    public function rewrite(string $html): string
    {
        try {
            $out = preg_replace_callback(self::TOKEN, fn (array $m): string => $this->token($m[0]), $html);
            if ($out === null) {
                $this->logger->once('webp', 'warning', 'rewriter', 'Rewrite skipped: ' . preg_last_error_msg());
                return $html;
            }
            return $out;
        } catch (\Throwable $e) {
            $this->logger->once('webp', 'warning', 'rewriter', 'Rewrite skipped: ' . $e->getMessage());
            return $html;
        }
    }

    /**
     * @param string $token
     * @return string
     */
    private function token(string $token): string
    {
        if (strlen($token) > self::MAX_TAG_BYTES || strpos($token, '<', 1) !== false) {
            return $token;
        }
        $src = $this->src($token);
        if ($src === null) {
            return $token;
        }
        $twin = $this->twin->twinUrl(html_entity_decode($src, ENT_QUOTES | ENT_HTML5));
        if ($twin === null) {
            return $token;
        }
        return '<picture><source type="image/webp" srcset="'
            . htmlspecialchars($twin, ENT_QUOTES | ENT_SUBSTITUTE) . '">'
            . $token . '</picture>';
    }

    /**
     * The `src` value of an `<img>` tag, or null when it has none, already has `srcset` / `sizes` or opts out of
     * WebP with a `data-no-webp` attribute or a `no-webp` class token.
     *
     * @param string $tag
     * @return string|null
     */
    private function src(string $tag): ?string
    {
        preg_match_all(self::ATTRIBUTE, substr($tag, 4, -1), $found, PREG_SET_ORDER);
        $src = null;
        $seenClass = false;
        foreach ($found as $attr) {
            $name = strtolower($attr[1]);
            if ($name === 'srcset' || $name === 'sizes' || $name === 'data-no-webp') {
                return null;
            }
            $value = ($attr[4] ?? '') !== '' ? $attr[4] : (($attr[3] ?? '') !== '' ? $attr[3] : ($attr[2] ?? ''));
            if ($name === 'src' && $src === null) {
                $src = $value;
            } elseif ($name === 'class' && !$seenClass) {
                $seenClass = true; // the first class attribute wins, like in the browser
                if (in_array('no-webp', preg_split('/\s+/', strtolower($value)) ?: [], true)) {
                    return null;
                }
            }
        }
        return $src === '' ? null : $src;
    }
}
