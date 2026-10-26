<?php
/**
 * SMCstylus_Webp – Configuration: read-only server status at the top of the section.
 *
 * Renders a field as a table of facts about this server (GD, proc_open, the cwebp variants, the encoder of the last
 * cron run, backlog, disk). It has no input and starts no process: everything comes from Model\Status::snapshot(),
 * which reads stored state only.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use SMCstylus\Webp\Model\Status;

class ServerStatus extends Field
{
    /** @var Status */
    private Status $status;

    /**
     * @param Context $context
     * @param Status $status
     * @param array $data
     */
    public function __construct(Context $context, Status $status, array $data = [])
    {
        $this->status = $status;
        parent::__construct($context, $data);
    }

    /**
     * A full-width row with the facts table; the field has no control.
     *
     * @param AbstractElement $element
     * @return string
     */
    public function render(AbstractElement $element)
    {
        try {
            $rows = $this->rows($this->status->snapshot());
        } catch (\Throwable $e) {
            $rows = [[(string)__('Server Status'), (string)__('Not available: %1', $e->getMessage())]];
        }
        $html = '<tr id="row_' . $this->escapeHtmlAttr($element->getHtmlId()) . '"><td colspan="4">'
            . '<table class="admin__table-secondary"><tbody>';
        foreach ($rows as [$label, $value]) {
            $html .= '<tr><th>' . $this->escapeHtml($label) . '</th><td>' . $this->escapeHtml($value) . '</td></tr>';
        }

        return $html . '</tbody></table></td></tr>';
    }

    /**
     * @param array<string,mixed> $s Status::snapshot()
     * @return array<int,array{0:string,1:string}>
     */
    private function rows(array $s): array
    {
        $yes = (string)__('Yes');
        $no = (string)__('No');
        $names = [
            'system' => (string)__('cwebp of the server'),
            'managed' => (string)__('cwebp downloaded by the module'),
            'custom' => (string)__('your own cwebp'),
            'gd' => (string)__('PHP GD'),
        ];
        $settings = [
            'auto' => (string)__('Automatic: cwebp, then PHP GD'),
            'cwebp' => (string)__('cwebp only'),
            'gd' => (string)__('PHP GD only'),
        ];
        $install = $s['managedInstall'];
        $system = match (true) {
            $s['encoder'] === null => (string)__('Not known yet: the first conversion run looks for it.'),
            $s['encoder'] === 'system' => trim(($s['binaryPath'] ?? '') . ' ' . ($s['binaryVersion'] !== null ? '(' . $s['binaryVersion'] . ')' : '')),
            default => (string)__('Not the converter of the last run.'),
        };
        $managed = $s['managedPresent']
            ? (string)__('Installed, version %1', (string)($install['version'] ?? '?'))
            : (string)__('Not installed');
        if ($install !== null && empty($install['ok'])) {
            $managed .= ' - ' . (string)__('the last download failed');
        }
        $custom = !$s['custom']['configured']
            ? (string)__('Not set')
            : ($s['custom']['valid'] ? (string)__('Set, valid') : (string)__('Set, but not valid: ignored'));
        if ($s['haltReason'] === 'no-cwebp') {
            $last = (string)__('Paused: %1', (string)$s['haltDetail']);
        } elseif ($s['encoder'] === null) {
            $last = (string)__('No conversion run yet');
        } else {
            $last = $names[$s['encoder']] ?? $s['encoder'];
            $last .= $s['binaryVersion'] !== null ? ' (' . $s['binaryVersion'] . ')' : '';
        }
        if ($s['counts'] === null) {
            $backlog = (string)__('Cannot be read: run bin/magento setup:upgrade.');
        } else {
            $backlog = (string)__('%1 waiting, %2 converted, %3 failed', $s['counts']['pending'], $s['counts']['done'], $s['counts']['failed']);
        }
        $disk = (string)__('%1 MB free, floor %2 MB', $s['diskFreeMb'] ?? '?', $s['diskFloorMb'])
            . ($s['diskLow'] ? ' - ' . (string)__('conversion is paused') : '');

        return [
            [(string)__('PHP GD with WebP support'), $s['gdWebp'] ? $yes : $no],
            [(string)__('Starting programs (proc_open)'), $s['processExecution'] ? (string)__('Available') : (string)__('Disabled')],
            [(string)__('Encoder setting'), $settings[$s['encoderSetting']] ?? $s['encoderSetting']],
            [(string)__('cwebp of the server'), $system],
            [(string)__('cwebp downloaded by the module'), $managed],
            [(string)__('Custom cwebp (app/etc/env.php)'), $custom],
            [(string)__('Encoder of the last cron run'), $last],
            [(string)__('Backlog'), $backlog],
            [(string)__('Free disk space'), $disk],
        ];
    }
}
