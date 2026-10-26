<?php
/**
 * SMCstylus_Webp – bin/magento smcstylus:webp:adopt [--path=<dir>]... [--drop-legacy] [--dry-run] [-v]
 *
 * Phase 1 (default) hard-links the WebP files an older tool left next to the images (`x.webp` beside `x.jpg`) as
 * the module's twins (`x.jpg.webp`). Phase 2 (--drop-legacy), run after the page cache and the CDN were purged,
 * removes the old `x.webp` names under catalog/product/cache only (content may link to the others) and never
 * deletes files it cannot adopt. Run only after Yireo (or any other WebP module) is disabled on every store.
 * Without --path the usual media folders are used.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Console\Command;

use SMCstylus\Webp\Model\Adopt as AdoptModel;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Adopt extends Command
{
    private const PHASE_1 = ['adopted', 'skipped-ambiguous', 'skipped-invalid', 'skipped-existing', 'skipped-link-failed', 'error-backlog'];
    private const PHASE_2 = ['dropped', 'kept-outside-cache', 'skipped-ambiguous', 'skipped-invalid', 'skipped-not-adopted', 'skipped-unlink-failed'];

    /** @var AdoptModel */
    private AdoptModel $adopt;

    /**
     * @param AdoptModel $adopt
     */
    public function __construct(AdoptModel $adopt)
    {
        $this->adopt = $adopt;
        parent::__construct();
    }

    /**
     * @inheritdoc
     */
    protected function configure()
    {
        $this->setName('smcstylus:webp:adopt')
            ->setDescription('Adopt the old x.webp files as x.jpg.webp twins (hard links); with --drop-legacy remove the old names in the product image cache')
            ->addOption('path', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Folder under pub/media to scan (repeatable; default: the usual media folders)')
            ->addOption('drop-legacy', null, InputOption::VALUE_NONE, 'Phase 2: remove the old x.webp names under catalog/product/cache that are now the same file as their twin (elsewhere they are only reported). ' . AdoptModel::DROP_WARNING)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Report what would happen, change nothing');
        parent::configure();
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dryRun = (bool)$input->getOption('dry-run');
        $drop = (bool)$input->getOption('drop-legacy');
        $given = (array)$input->getOption('path');

        $dirs = [];
        // the default folders may be missing on a given shop; a folder named with --path must be valid
        foreach ($given !== [] ? $given : AdoptModel::DEFAULT_ROOTS as $path) {
            $dir = $this->adopt->directory((string)$path);
            if ($dir !== null) {
                $dirs[$dir] = true;
            } elseif ($given !== []) {
                $output->writeln('<error>Not a folder inside the public media area (catalog/product is only accepted as catalog/product/cache or below): ' . $path . '</error>');

                return Command::FAILURE;
            }
        }

        $found = $this->adopt->run(array_keys($dirs), $drop, $dryRun);
        foreach (($drop ? self::PHASE_2 : self::PHASE_1) as $category) {
            $paths = $found[$category] ?? [];
            $output->writeln(sprintf('%s%s: %d', $dryRun ? '(dry run) ' : '', $category, count($paths)));
            if ($output->isVerbose()) {
                foreach ($paths as $path) {
                    $output->writeln('  ' . $category . ' ' . $path);
                }
            }
        }
        foreach ($found['stopped-entry-limit'] ?? [] as $dir) {
            $output->writeln('<comment>Stopped early (too many entries) under ' . $dir . '.</comment>');
        }
        if ($drop) {
            $output->writeln(AdoptModel::DROP_WARNING);
        }
        $output->writeln(AdoptModel::REMINDER);

        return Command::SUCCESS;
    }
}
