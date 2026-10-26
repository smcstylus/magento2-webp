<?php
/**
 * SMCstylus_Webp – bin/magento smcstylus:webp:convert [--path=<dir>]... [--seconds=120] [--limit=500]
 *                                                    [--retry-failed] [--dry-run]
 *
 * Queues the JPEG/PNG files of one or more folders under pub/media (--path, at most --limit files per run) and converts the backlog, the same
 * way cron does but with its own time and file limits.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Console\Command;

use SMCstylus\MainCore\Model\Image\MediaPathGuard;
use SMCstylus\Webp\Model\Backlog;
use SMCstylus\Webp\Model\Drain;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Convert extends Command
{
    /** Most directory entries looked at per --path. */
    private const MAX_ENTRIES = 100000;
    private const MAX_SECONDS = 3600;
    /** Candidates checked against the backlog in one query. */
    private const CHUNK = 500;
    private const SOURCE_EXTENSION = '/\.(?:jpe?g|png)$/iD';

    /** @var Drain */
    private Drain $drain;
    /** @var Backlog */
    private Backlog $backlog;
    /** @var MediaPathGuard */
    private MediaPathGuard $guard;

    /**
     * @param Drain $drain
     * @param Backlog $backlog
     * @param MediaPathGuard $guard
     */
    public function __construct(Drain $drain, Backlog $backlog, MediaPathGuard $guard)
    {
        $this->drain = $drain;
        $this->backlog = $backlog;
        $this->guard = $guard;
        parent::__construct();
    }

    /**
     * @inheritdoc
     */
    protected function configure()
    {
        $this->setName('smcstylus:webp:convert')
            ->setDescription('Queue folders of pub/media and convert the WebP backlog now')
            ->addOption('path', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Folder under pub/media to queue (repeatable)')
            ->addOption('seconds', null, InputOption::VALUE_REQUIRED, 'Time budget in seconds', '120')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Most files to convert', '500')
            ->addOption('retry-failed', null, InputOption::VALUE_NONE, 'Put failed, not-smaller and refused files back in the queue first')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'List what would be queued or converted, change nothing');
        parent::configure();
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dryRun = (bool)$input->getOption('dry-run');
        $seconds = min(self::MAX_SECONDS, max(1, (int)$input->getOption('seconds')));
        $limit = max(1, (int)$input->getOption('limit'));

        $found = [];
        $more = false;
        foreach ((array)$input->getOption('path') as $path) {
            if ($this->isMissing((string)$path)) {
                $output->writeln('<comment>Skipped, no such folder under pub/media: ' . $path . '</comment>');
                continue;
            }
            $dir = $this->directory((string)$path);
            if ($dir === null) {
                $output->writeln('<error>Not a folder inside the public media area: ' . $path . '</error>');

                return Command::FAILURE;
            }
            // With no room left the walk still looks for one more eligible file, so "more remain" is only said when true.
            $more = $this->walk($dir, $output, $found, max(0, $limit - count($found)));
            if ($more) {
                break;
            }
        }

        if ($dryRun) {
            if ($found !== []) {
                foreach ($found as $path) {
                    $output->writeln('would queue ' . $path);
                }
                $output->writeln(count($found) . ' file(s) would be queued.' . ($more ? ' More remain; run again.' : ''));

                return Command::SUCCESS;
            }
            $paths = $this->drain->preview($limit);
            foreach ($paths as $path) {
                $output->writeln('would convert ' . $path);
            }
            $output->writeln(count($paths) . ' file(s) would be converted.');

            return Command::SUCCESS;
        }

        if ($input->getOption('retry-failed')) {
            $output->writeln($this->backlog->retry() . ' failed, not-smaller or refused file(s) back in the queue.');
        }
        if ($found !== []) {
            $this->backlog->enqueue($found);
            $output->writeln(count($found) . ' file(s) queued.' . ($more ? ' More remain under the folder(s); run again to queue the next ' . $limit . '.' : ''));
        }
        $summary = $this->drain->run($seconds, $limit);
        if ($summary->stoppedBy === 'lock') {
            $output->writeln('another converter is running');

            return Command::SUCCESS;
        }
        $output->writeln(sprintf(
            'Handled %d, failed %d, stopped by %s after %.1f s.',
            $summary->processed + $summary->failed,
            $summary->failed,
            $summary->stoppedBy,
            $summary->seconds
        ));

        return Command::SUCCESS;
    }

    /**
     * Whether a well-formed folder name points at nothing at all (not even a dangling link): skipped with a warning,
     * unlike a name the guard refuses or something that exists but is not a public folder, which fail the command.
     *
     * @param string $path
     * @return bool
     */
    private function isMissing(string $path): bool
    {
        $root = $this->guard->mediaRoot();
        $path = rtrim($path, '/');
        return $root !== '' && $this->guard->isValidRelative($path . '/x.jpg')
            && !file_exists($root . '/' . $path) && !is_link($root . '/' . $path);
    }

    /**
     * Real path of a folder given relative to pub/media, null when it is not a folder inside it that files may be
     * published from (the folder name goes through the same rules as a file in it).
     *
     * @param string $path
     * @return string|null
     */
    private function directory(string $path): ?string
    {
        $root = $this->guard->mediaRoot();
        $path = trim($path, '/');
        if ($root === '' || !$this->guard->isValidRelative($path . '/x.jpg')) {
            return null;
        }
        $real = realpath($root . '/' . $path);
        if ($real === false || !is_dir($real) || !str_starts_with($real, $root . '/')
            || !$this->guard->isValidRelative(substr($real, strlen($root) + 1) . '/x.jpg')
        ) {
            return null;
        }
        return $real;
    }

    /**
     * Media paths of the jpg/jpeg/png files under a folder that the guard accepts, that have no fresh twin and whose
     * backlog row is not terminal (a file that was converted, or given up on, would fill the slots on every run).
     * Symlinked folders are not entered. The walk stops once it has found $room files and sees one more.
     *
     * @param string $dir
     * @param OutputInterface $output
     * @param string[] $found media paths collected so far, extended in place
     * @param int $room most files to add
     * @return bool true when the walk stopped early because more eligible files remain
     */
    private function walk(string $dir, OutputInterface $output, array &$found, int $room): bool
    {
        $prefix = strlen($this->guard->mediaRoot()) + 1;
        $added = 0;
        $seen = 0;
        $buffer = [];
        $flush = function () use (&$buffer, &$found, &$added, $room): bool {
            $skip = array_flip($this->backlog->terminalOf($buffer));
            foreach ($buffer as $path) {
                if (isset($skip[$path]) || in_array($path, $found, true)) {
                    continue;
                }
                if ($added >= $room) {
                    return true;
                }
                $found[] = $path;
                $added++;
            }
            $buffer = [];
            return false;
        };
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY,
            \RecursiveIteratorIterator::CATCH_GET_CHILD
        );
        foreach ($files as $file) {
            if (++$seen > self::MAX_ENTRIES) {
                $output->writeln('<comment>Stopped after ' . self::MAX_ENTRIES . ' entries under ' . $dir . '.</comment>');
                break;
            }
            $path = substr($file->getPathname(), $prefix);
            if (preg_match(self::SOURCE_EXTENSION, $path) === 1 && $file->isFile() && $this->guard->isValidRelative($path)
                && !$this->drain->hasFreshTwin($path)
            ) {
                $buffer[] = $path;
                if (count($buffer) >= self::CHUNK && $flush()) {
                    return true;
                }
            }
        }
        return $flush();
    }
}
