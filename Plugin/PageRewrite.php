<?php
/**
 * SMCstylus_Webp – Page pass: wraps the `<img>` tags of a rendered storefront page that have a WebP twin.
 *
 * Runs on `Result\Page::renderResult` before the built-in full page cache stores the response, so a cached page
 * already holds the `<picture>` tags and a cache hit does no work. Only the part from `<body` on is rewritten.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Plugin;

use Magento\Framework\App\ResponseInterface;
use Magento\Framework\HTTP\PhpEnvironment\Response;
use Magento\Framework\View\Result\Page;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\Webp\Model\Backlog;
use SMCstylus\Webp\Model\Config;
use SMCstylus\Webp\Model\Html\Rewriter;
use SMCstylus\Webp\Model\Twin;

class PageRewrite
{
    /** Largest response body that is rewritten. */
    private const MAX_BYTES = 2097152;

    /** @var Config */
    private Config $config;
    /** @var Rewriter */
    private Rewriter $rewriter;
    /** @var Twin */
    private Twin $twin;
    /** @var Backlog */
    private Backlog $backlog;
    /** @var LoggerManager */
    private LoggerManager $logger;

    /**
     * @param Config $config
     * @param Rewriter $rewriter
     * @param Twin $twin
     * @param Backlog $backlog
     * @param LoggerManager $logger
     */
    public function __construct(Config $config, Rewriter $rewriter, Twin $twin, Backlog $backlog, LoggerManager $logger)
    {
        $this->config = $config;
        $this->rewriter = $rewriter;
        $this->twin = $twin;
        $this->backlog = $backlog;
        $this->logger = $logger;
    }

    /**
     * Rewrite the page body and queue the images seen without a twin.
     *
     * @param Page $subject
     * @param mixed $result
     * @param ResponseInterface $response
     * @return mixed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterRenderResult(Page $subject, $result, ResponseInterface $response)
    {
        if (!$response instanceof Response || !$this->config->isEnabled()) {
            return $result;
        }
        $html = (string)$response->getContent();
        $length = strlen($html);
        $body = $length > 0 && $length <= self::MAX_BYTES ? stripos($html, '<body') : false;
        if ($body === false) {
            return $result;
        }
        $tail = substr($html, $body);
        $rewritten = $this->rewriter->rewrite($tail);
        if ($rewritten !== $tail) {
            $response->setContent(substr($html, 0, $body) . $rewritten);
        }
        $this->queueMisses();

        return $result;
    }

    /**
     * Send the misses of this pass to the backlog, then forget them. A database error never breaks the page.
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
        } finally {
            $this->twin->reset();
        }
    }
}
