<?php
/**
 * SMCstylus_Webp – Cron job: converts the next files of the backlog (at most 300 per run).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Cron;

use SMCstylus\Webp\Model\Config;
use SMCstylus\Webp\Model\Drain as Model;

class Drain
{
    private const MAX_FILES = 300;

    /** @var Model */
    private Model $drain;
    /** @var Config */
    private Config $config;

    /**
     * @param Model $drain
     * @param Config $config
     */
    public function __construct(Model $drain, Config $config)
    {
        $this->drain = $drain;
        $this->config = $config;
    }

    /**
     * @return void
     */
    public function execute(): void
    {
        $this->drain->run($this->config->budgetSeconds(), self::MAX_FILES);
    }
}
