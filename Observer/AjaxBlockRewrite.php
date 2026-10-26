<?php
/**
 * SMCstylus_Webp – Rewrites the HTML of listed blocks rendered for AJAX requests (e.g. the product list that
 * Mageplaza AjaxLayer returns inside JSON), which the page pass never sees.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Observer;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Element\AbstractBlock;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\Webp\Model\Backlog;
use SMCstylus\Webp\Model\Config;
use SMCstylus\Webp\Model\Html\Rewriter;
use SMCstylus\Webp\Model\Twin;

class AjaxBlockRewrite implements ObserverInterface
{
    /** @var RequestInterface */
    private RequestInterface $request;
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
     * @param RequestInterface $request
     * @param Config $config
     * @param Rewriter $rewriter
     * @param Twin $twin
     * @param Backlog $backlog
     * @param LoggerManager $logger
     */
    public function __construct(
        RequestInterface $request,
        Config $config,
        Rewriter $rewriter,
        Twin $twin,
        Backlog $backlog,
        LoggerManager $logger
    ) {
        $this->request = $request;
        $this->config = $config;
        $this->rewriter = $rewriter;
        $this->twin = $twin;
        $this->backlog = $backlog;
        $this->logger = $logger;
    }

    /**
     * On `view_block_abstract_to_html_after`: AJAX request, listed block, store enabled → rewrite its HTML.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        if (!$this->request instanceof Http || !$this->request->isAjax()) {
            return;
        }
        $event = $observer->getEvent();
        $block = $event->getBlock();
        $transport = $event->getTransport();
        if (!$block instanceof AbstractBlock || $transport === null
            || !in_array($block->getNameInLayout(), $this->config->ajaxBlocks(), true)
            || !$this->config->isEnabled()
        ) {
            return;
        }
        $transport->setHtml($this->rewriter->rewrite((string)$transport->getHtml()));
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
