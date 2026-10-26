<?php
/**
 * SMCstylus_Webp – bin/magento smcstylus:webp:status
 *
 * Prints where the module stands: the converter in use, the managed cwebp, GD, the store views it is on, the
 * backlog, the last run, free disk space and the rasters and twins per folder of the product image cache.
 * Read-only. It is the one place besides cron and install-cwebp that runs `cwebp -version`.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Console\Command;

use SMCstylus\Webp\Model\Chain;
use SMCstylus\Webp\Model\Status as StatusModel;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Status extends Command
{
    /** @var StatusModel */
    private StatusModel $status;
    /** @var Chain */
    private Chain $chain;

    /**
     * @param StatusModel $status
     * @param Chain $chain
     */
    public function __construct(StatusModel $status, Chain $chain)
    {
        $this->status = $status;
        $this->chain = $chain;
        parent::__construct();
    }

    /**
     * @inheritdoc
     */
    protected function configure()
    {
        $this->setName('smcstylus:webp:status')
            ->setDescription('Show the converter in use, the backlog, the last run, the disk and the product image cache');
        parent::configure();
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $s = $this->status->snapshot();
        $c = $this->chain->describe();

        $output->writeln(sprintf(
            'Converter: %s%s%s',
            $c['kind'],
            $c['path'] !== null ? ' ' . $c['path'] : '',
            $c['version'] !== null ? ' (' . strtok($c['version'], "\r\n") . ')' : ''
        ));
        if ($c['reason'] !== '') {
            $output->writeln('  not used: ' . $c['reason']);
        }
        $output->writeln('Encoder setting: ' . $s['encoderSetting']);
        if ($s['haltReason'] === 'no-cwebp') {
            $output->writeln('  conversion paused: ' . ($s['haltDetail'] ?? 'no usable cwebp'));
        }
        $output->writeln('Last run encoder: ' . ($s['encoder'] ?? 'none yet'));
        $install = $s['managedInstall'];
        $output->writeln(sprintf(
            'Managed cwebp: file %s; last install %s',
            $s['managedPresent'] ? 'present' : 'absent',
            $install === null ? 'never run' : (!empty($install['ok'])
                ? 'ok, ' . ($install['version'] ?? '?') . ' on ' . ($install['at'] ?? '?')
                : 'failed on ' . ($install['at'] ?? '?') . ' (' . $this->attempts($install) . ')')
        ));
        $output->writeln('GD WebP: ' . ($s['gdWebp'] ? 'yes' : 'no'));
        $output->writeln('Process execution: ' . ($s['processExecution'] ? 'available' : 'disabled'));

        foreach ($s['stores'] as $store) {
            $output->writeln(sprintf('Store view %s: %s', $store['code'], $store['enabled'] ? 'enabled' : 'disabled'));
        }

        if ($s['counts'] === null) {
            $output->writeln('Backlog: unreadable (run setup:upgrade?)');
        } else {
            $output->writeln('Backlog: ' . implode(', ', array_map(
                static fn (string $status, int $n): string => $status . ' ' . $n,
                array_keys($s['counts']),
                $s['counts']
            )));
            $output->writeln(sprintf('Bytes saved: %d (%.1f MB)', (int)$s['bytesSaved'], (int)$s['bytesSaved'] / 1048576));
        }

        if ($s['lastRun'] === null) {
            $output->writeln('Last run: never');
        } else {
            $output->writeln(sprintf(
                'Last run: %s, claimed %d, processed %d, failed %d, stopped by %s after %s s',
                $s['lastRun'],
                $s['claimed'],
                $s['processed'],
                $s['failed'],
                $s['stoppedBy'] ?? '?',
                $s['seconds'] ?? '?'
            ));
        }
        $output->writeln(sprintf(
            'Disk: %s MB free, floor %d MB%s',
            $s['diskFreeMb'] ?? 'unknown',
            $s['diskFloorMb'],
            $s['haltReason'] === 'disk' ? ' - conversion paused: low disk' : ''
        ));
        $output->writeln('Stale temporary files removed by the last run: ' . $s['tmpSwept']);

        $cache = $this->status->cacheFolders();
        $output->writeln('Product image cache (rasters / twins / legacy x.webp):');
        foreach ($cache['dirs'] as $dir => $n) {
            $output->writeln(sprintf('  %s: %d / %d / %d', $dir, $n['rasters'], $n['twins'], $n['legacy']));
        }
        if ($cache['dirs'] === []) {
            $output->writeln('  (empty)');
        }
        if ($cache['truncated']) {
            $output->writeln('<comment>Counting stopped early (too many entries).</comment>');
        }

        return Command::SUCCESS;
    }

    /**
     * @param array<string,mixed> $install
     * @return string
     */
    private function attempts(array $install): string
    {
        $list = [];
        foreach ((array)($install['attempts'] ?? []) as $version => $reason) {
            $list[] = $version . ': ' . $reason;
        }

        return $list === [] ? 'no detail' : implode('; ', $list);
    }
}
