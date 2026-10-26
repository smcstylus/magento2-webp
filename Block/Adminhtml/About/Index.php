<?php
/**
 * SMCstylus_Webp – About page block.
 *
 * What the module does and how it stands on this store: store views it is on, the converter, the backlog,
 * the last run and the disk. Nothing here starts a process. Everything else comes from SMCstylus_MainCore.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Block\Adminhtml\About;

use Magento\Backend\Block\Template\Context;
use SMCstylus\MainCore\Block\Adminhtml\AbstractAbout;
use SMCstylus\MainCore\Helper\ModuleMeta;
use SMCstylus\MainCore\Model\PluginFeed;
use SMCstylus\Webp\Model\Status;

class Index extends AbstractAbout
{
    /** A run older than this while images wait looks like a cron that does not run. */
    private const STALE_SECONDS = 1800;

    /** @var Status */
    private Status $status;

    /**
     * @param Context $context
     * @param ModuleMeta $moduleMeta
     * @param PluginFeed $pluginFeed
     * @param Status $status
     * @param array $data
     */
    public function __construct(
        Context $context,
        ModuleMeta $moduleMeta,
        PluginFeed $pluginFeed,
        Status $status,
        array $data = []
    ) {
        $this->status = $status;
        parent::__construct($context, $moduleMeta, $pluginFeed, $data);
    }

    /**
     * @inheritdoc
     */
    public function getModuleSystemName(): string
    {
        return 'SMCstylus_Webp';
    }

    /**
     * @inheritdoc
     */
    public function getIconClass(): string
    {
        return 'ri-image-line';
    }

    /**
     * @inheritdoc
     */
    public function getHelpUrl(): ?string
    {
        return $this->getUrl('smcwebp/help/index');
    }

    /**
     * @inheritdoc
     */
    public function getConfigUrl(): ?string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_webp']);
    }

    /**
     * @inheritdoc
     */
    public function getCapabilityGroups(): array
    {
        return [
            [
                'label' => (string)__('On this store'),
                'items' => $this->statusItems(),
            ],
            [
                'label' => (string)__('What it does'),
                'items' => [
                    ['icon' => 'ri-image-line', 'title' => (string)__('WebP through a picture element'), 'text' => (string)__('Every jpg and png image under pub/media on a page gets a WebP source; the original img stays as it was, so older browsers and crawlers see the same page.')],
                    ['icon' => 'ri-speed-line', 'title' => (string)__('Nothing is converted while a page is built'), 'text' => (string)__('A background job writes the WebP copy next to the image. A page uses it only once it exists, so pages are never slowed down.')],
                    ['icon' => 'ri-store-2-line', 'title' => (string)__('Per store view'), 'text' => (string)__('One switch for each store view; off leaves the page as it would be without the module.')],
                    ['icon' => 'ri-cpu-line', 'title' => (string)__('Three converters'), 'text' => (string)__('The cwebp on the server, a cwebp the module downloads and checks, or PHP GD, in that order.')],
                    ['icon' => 'ri-file-copy-2-line', 'title' => (string)__('Adopts existing WebP files'), 'text' => (string)__('The WebP files an older module left next to the images are linked as they are, without encoding them again.')],
                    ['icon' => 'ri-shield-check-line', 'title' => (string)__('Safe by construction'), 'text' => (string)__('Only jpg and png files outside the private media folders, with limits on size, time and disk; the original file is never changed.')],
                    ['icon' => 'ri-eye-off-line', 'title' => (string)__('Per-image opt-out'), 'text' => (string)__('An img with the class no-webp or the attribute data-no-webp is left alone.')],
                ],
            ],
        ];
    }

    /**
     * @inheritdoc
     */
    public function getSetupSteps(): array
    {
        return [
            ['title' => (string)__('Pick the converter'), 'text' => (string)__('Nothing to do when the server has cwebp. Otherwise run bin/magento smcstylus:webp:install-cwebp to download a checked copy; PHP GD is used when neither is available.')],
            ['title' => (string)__('Adopt existing WebP files'), 'text' => (string)__('If an older WebP module left x.webp files next to the images, run bin/magento smcstylus:webp:adopt --dry-run, then without --dry-run. No file is copied.')],
            ['title' => (string)__('Convert the important folders'), 'text' => (string)__('Run bin/magento smcstylus:webp:convert --path=wysiwyg --path=logo. Other images are queued as pages show them and converted by cron.')],
            ['title' => (string)__('Turn it on per store view'), 'text' => (string)__('Set Serve Images as WebP to Yes on one store view, clean the page cache and look at the page source.'), 'url' => $this->getConfigUrl(), 'link' => (string)__('Open the configuration')],
            ['title' => (string)__('Watch the first days'), 'text' => (string)__('This page shows the backlog and the last run; bin/magento smcstylus:webp:status shows more, and the log is var/log/smcstylus_webp.log.')],
        ];
    }

    /**
     * Status cards for this store, from the stored state: no process is started.
     *
     * @return array<int,array{icon:string,title:string,text:string}>
     */
    private function statusItems(): array
    {
        $s = $this->status->snapshot();
        $items = [];

        $on = array_values(array_filter($s['stores'], static fn (array $store): bool => $store['enabled']));
        $items[] = $on === []
            ? ['icon' => 'ri-toggle-line', 'title' => (string)__('WebP is off on every store view'), 'text' => (string)__('Pages are served exactly as they would be without the module. Turn it on per store view in the configuration.')]
            : ['icon' => 'ri-toggle-fill', 'title' => (string)__('WebP is on for %1 of %2 store views', count($on), count($s['stores'])), 'text' => implode(', ', array_column($on, 'code'))];

        $items[] = $this->converterItem($s);
        $items[] = $this->downloadItem($s);
        $items[] = [
            'icon' => 'ri-terminal-box-line',
            'title' => (string)($s['gdWebp'] ? __('PHP GD can write WebP') : __('PHP GD cannot write WebP')),
            'text' => (string)(match (true) {
                !$s['gdWebp'] && !$s['processExecution'] => __('Nothing can convert images here: enable GD with WebP support or proc_open.'),
                $s['processExecution'] => __('Programs can be started, so cwebp can be used.'),
                default => __('Starting programs is disabled in PHP, so only GD is used.'),
            }),
        ];

        if ($s['counts'] === null) {
            $items[] = ['icon' => 'ri-list-check-2', 'title' => (string)__('The conversion backlog cannot be read'), 'text' => (string)__('Run bin/magento setup:upgrade to create its table.')];
        } else {
            $items[] = [
                'icon' => 'ri-list-check-2',
                'title' => (string)__('%1 waiting, %2 converted', $s['counts']['pending'], $s['counts']['done']),
                'text' => (string)__('%1 failed, %2 left as they are because the WebP was not smaller, %3 refused. %4 saved so far.', $s['counts']['failed'], $s['counts']['not_smaller'], $s['counts']['refused'], sprintf('%.1f MB', (int)$s['bytesSaved'] / 1048576)),
            ];
        }

        $items[] = $this->runItem($s);
        $items[] = $this->diskItem($s);

        return $items;
    }

    /**
     * @param array $s
     * @return array{icon:string,title:string,text:string}
     */
    private function converterItem(array $s): array
    {
        if ($s['encoder'] === null) {
            return ['icon' => 'ri-cpu-line', 'title' => (string)__('Converter: not chosen yet'), 'text' => (string)__('The first conversion run of the cron job chooses it.')];
        }
        $names = [
            'system' => __('cwebp of the server'),
            'managed' => __('cwebp downloaded by the module'),
            'custom' => __('your own cwebp'),
            'gd' => __('PHP GD'),
        ];

        return [
            'icon' => 'ri-cpu-line',
            'title' => (string)__('Converter in use: %1', (string)($names[$s['encoder']] ?? $s['encoder'])),
            'text' => $s['binaryVersion'] ?? (string)__('Slower than cwebp, but needs nothing installed.'),
        ];
    }

    /**
     * The downloaded cwebp and the outcome of its last install, apart from the converter in use.
     *
     * @param array $s
     * @return array{icon:string,title:string,text:string}
     */
    private function downloadItem(array $s): array
    {
        $install = $s['managedInstall'];
        if ($install !== null && empty($install['ok'])) {
            $reasons = [];
            foreach ((array)($install['attempts'] ?? []) as $version => $reason) {
                $reasons[] = $version . ': ' . $reason;
            }
            $text = $reasons === [] ? (string)__('No reason was recorded.') : implode('; ', $reasons);

            return [
                'icon' => 'ri-error-warning-line',
                'title' => (string)__('The last cwebp download failed'),
                'text' => $text . ($s['managedPresent'] ? ' ' . __('The copy installed before is still in place.') : ''),
            ];
        }
        if ($s['managedPresent']) {
            return [
                'icon' => 'ri-download-cloud-2-line',
                'title' => (string)__('A downloaded cwebp is in place'),
                'text' => (string)($install['version'] ?? ''),
            ];
        }

        return [
            'icon' => 'ri-download-cloud-2-line',
            'title' => (string)__('No downloaded cwebp'),
            'text' => (string)__('Optional: bin/magento smcstylus:webp:install-cwebp downloads a checked copy.'),
        ];
    }

    /**
     * @param array $s
     * @return array{icon:string,title:string,text:string}
     */
    private function runItem(array $s): array
    {
        if ($s['lastRun'] === null) {
            return ['icon' => 'ri-time-line', 'title' => (string)__('The conversion job has not run yet'), 'text' => (string)__('Cron converts the waiting images every minute; check that the Magento cron runs.')];
        }
        $reasons = [
            'empty' => __('nothing left to do'),
            'budget' => __('the time limit'),
            'limit' => __('the file limit'),
            'preflight' => __('low disk space'),
            'lock' => __('another run'),
        ];
        $text = (string)__(
            '%1 converted, %2 failed, stopped by %3 after %4 s.',
            $s['processed'],
            $s['failed'],
            (string)($reasons[(string)$s['stoppedBy']] ?? $s['stoppedBy']),
            $s['seconds'] ?? 0
        );
        if ($s['haltReason'] === 'no-cwebp') {
            $text .= ' ' . __('Paused: the encoder is set to cwebp only and no cwebp is usable (%1).', (string)$s['haltDetail']);
        }
        $age = time() - (int)strtotime($s['lastRun']);
        if ($age > self::STALE_SECONDS && ($s['counts']['pending'] ?? 0) > 0) {
            $text .= ' ' . __('That was more than 30 minutes ago while images wait: is the cron running?');
        }

        return ['icon' => 'ri-time-line', 'title' => (string)__('Last conversion run: %1', $s['lastRun']), 'text' => $text];
    }

    /**
     * @param array $s
     * @return array{icon:string,title:string,text:string}
     */
    private function diskItem(array $s): array
    {
        if ($s['haltReason'] === 'disk' || ($s['diskFreeMb'] !== null && $s['diskLow'])) {
            return [
                'icon' => 'ri-pause-circle-line',
                'title' => (string)__('Conversion paused: low disk space'),
                'text' => (string)__('%1 MB free under pub/media; conversion resumes above %2 MB.', $s['diskFreeMb'] ?? 0, $s['diskFloorMb']),
            ];
        }

        return [
            'icon' => 'ri-hard-drive-2-line',
            'title' => $s['diskFreeMb'] === null ? (string)__('Free disk space is unknown') : (string)__('%1 MB free on the media disk', $s['diskFreeMb']),
            'text' => (string)__('Conversion pauses below %1 MB.', $s['diskFloorMb']),
        ];
    }
}
