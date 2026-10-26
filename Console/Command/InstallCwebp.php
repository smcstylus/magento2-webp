<?php
/**
 * SMCstylus_Webp – bin/magento smcstylus:webp:install-cwebp [--remove] [--candidate=<version>]
 *
 * Downloads a pinned cwebp build (etc/cwebp-manifest.json), verifies it and keeps it only when it encodes a
 * generated test image. The outcome is stored in the flag `smc_webp_cwebp`.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Console\Command;

use Magento\Framework\FlagManager;
use SMCstylus\MainCore\Model\Image\WebpConverter;
use SMCstylus\MainCore\Model\Process\ManagedBinary;
use SMCstylus\MainCore\Model\Process\Runner;
use SMCstylus\Webp\Model\Chain;
use SMCstylus\Webp\Model\Status;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class InstallCwebp extends Command
{
    private const SELF_TEST_QUALITY = 80;

    /** @var Chain */
    private Chain $chain;
    /** @var ManagedBinary */
    private ManagedBinary $binaries;
    /** @var Runner */
    private Runner $runner;
    /** @var WebpConverter */
    private WebpConverter $converter;
    /** @var FlagManager */
    private FlagManager $flags;

    /**
     * @param Chain $chain
     * @param ManagedBinary $binaries
     * @param Runner $runner
     * @param WebpConverter $converter
     * @param FlagManager $flags
     */
    public function __construct(
        Chain $chain,
        ManagedBinary $binaries,
        Runner $runner,
        WebpConverter $converter,
        FlagManager $flags
    ) {
        $this->chain = $chain;
        $this->binaries = $binaries;
        $this->runner = $runner;
        $this->converter = $converter;
        $this->flags = $flags;
        parent::__construct();
    }

    /**
     * @inheritdoc
     */
    protected function configure()
    {
        $this->setName('smcstylus:webp:install-cwebp')
            ->setDescription('Download, verify and self-test the pinned cwebp binary into var/smcstylus/webp/bin')
            ->addOption('remove', null, InputOption::VALUE_NONE, 'Delete the managed cwebp and clear its status')
            ->addOption('candidate', null, InputOption::VALUE_REQUIRED, 'Only try this libwebp version from the manifest');
        parent::configure();
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('remove')) {
            $removed = !file_exists(Chain::MANAGED_PATH) || @unlink(Chain::MANAGED_PATH);
            $this->flags->deleteFlag(Status::INSTALL_FLAG);
            $this->chain->reset();
            $output->writeln($removed ? 'Managed cwebp removed.' : '<error>Could not delete ' . Chain::MANAGED_PATH . '</error>');

            return $removed ? Command::SUCCESS : Command::FAILURE;
        }

        if (!$this->runner->isAvailable()) {
            $output->writeln('<error>Process execution is disabled (proc_open), so a downloaded cwebp could not run. Nothing was downloaded.</error>');

            return Command::FAILURE;
        }
        $candidates = $this->chain->manifest();
        $version = $input->getOption('candidate');
        if ($version !== null) {
            $candidates = array_values(array_filter(
                $candidates,
                static fn (array $c): bool => ($c['version'] ?? null) === $version
            ));
            if ($candidates === []) {
                $output->writeln('<error>No manifest candidate ' . $version . '.</error>');

                return Command::FAILURE;
            }
        }

        $result = $this->binaries->install($candidates, Chain::MANAGED_DIR, fn (string $path): ?string => $this->selfTest($path));
        $this->flags->saveFlag(Status::INSTALL_FLAG, [
            'ok' => $result->ok,
            'version' => $result->version,
            'path' => $result->path,
            'attempts' => $result->attempts,
            'at' => gmdate('c'),
        ]);
        $this->chain->reset();
        foreach ($result->attempts as $candidate => $reason) {
            $output->writeln(sprintf('  %s: %s', $candidate, $reason));
        }
        if (!$result->ok) {
            $output->writeln('<error>No cwebp was installed.</error>');

            return Command::FAILURE;
        }
        $output->writeln(sprintf('Installed cwebp %s at %s', $result->version, $result->path));

        return Command::SUCCESS;
    }

    /**
     * `-version`, then a 16x16 PNG converted with this binary.
     *
     * @param string $binary
     * @return string|null null when the binary works, otherwise the reason
     */
    private function selfTest(string $binary): ?string
    {
        $run = $this->runner->run([$binary, '-version'], 10);
        if ($run['exit'] !== 0) {
            return 'self-test: -version exit ' . $run['exit'];
        }
        $dir = BP . '/var/smcstylus/tmp';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return 'self-test: cannot create var/smcstylus/tmp';
        }
        $png = $dir . '/wst_' . bin2hex(random_bytes(6)) . '.png';
        $webp = $png . '.webp';
        try {
            $im = imagecreatetruecolor(16, 16);
            if ($im === false) {
                return 'self-test: GD cannot create an image';
            }
            for ($i = 0; $i < 16; $i++) {
                imagesetpixel($im, $i, $i, imagecolorallocate($im, 255, 255 - $i * 12, $i * 16));
            }
            $written = imagepng($im, $png);
            if (!$written) {
                return 'self-test: cannot write the test PNG';
            }
            $result = $this->converter->convert($png, $webp, self::SELF_TEST_QUALITY, $binary);

            return in_array($result->status, ['done', 'not_smaller'], true)
                ? null
                : 'self-test: convert ' . $result->status . ($result->error !== '' ? ' (' . $result->error . ')' : '');
        } finally {
            foreach ([$png, $webp] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }
    }
}
