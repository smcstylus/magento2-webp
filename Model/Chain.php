<?php
/**
 * SMCstylus_Webp – Converter chain: which cwebp binary encodes, or GD when there is none.
 *
 * Order: a system cwebp, then the managed copy installed by `smcstylus:webp:install-cwebp` (only when its
 * SHA-256 is one of the pinned manifest binaries), or the custom binary of app/etc/env.php (only with its SHA-256;
 * when configured it replaces the managed one, and when its value is invalid it is refused and GD follows). A binary
 * that does not answer `-version` with exit 0 is skipped. No binary at all, or no process execution (proc_open
 * disabled), means GD. The setting `encoder` narrows this: `gd` never looks for a binary, `cwebp` never accepts GD
 * (see blocked()). The result is decided once per process.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Model;

use SMCstylus\MainCore\Model\Process\ManagedBinary;
use SMCstylus\MainCore\Model\Process\Runner;

class Chain
{
    public const KIND_GD = 'gd';
    public const MANAGED_DIR = BP . '/var/smcstylus/webp/bin';
    public const MANAGED_PATH = self::MANAGED_DIR . '/cwebp';
    private const SYSTEM = ['/usr/bin/cwebp', '/usr/local/bin/cwebp'];
    private const VERSION_TIMEOUT = 10;

    /** @var Config */
    private Config $config;
    /** @var ManagedBinary */
    private ManagedBinary $binaries;
    /** @var Runner */
    private Runner $runner;
    /** @var string[]|null Replaces the system list and the PATH lookup when set */
    private ?array $systemCandidates;
    /** @var array{kind:string,path:?string,version:?string,reason:string}|null */
    private ?array $resolved = null;
    /** @var array<string,?string> real path => trimmed -version output, null when it failed */
    private array $versions = [];

    /**
     * @param Config $config
     * @param ManagedBinary $binaries
     * @param Runner $runner
     * @param string[]|null $systemCandidates Absolute paths; null = the usual system paths plus every PATH folder
     */
    public function __construct(Config $config, ManagedBinary $binaries, Runner $runner, ?array $systemCandidates = null)
    {
        $this->config = $config;
        $this->binaries = $binaries;
        $this->runner = $runner;
        $this->systemCandidates = $systemCandidates;
    }

    /**
     * Absolute path of the cwebp to use; null means GD.
     *
     * @return string|null
     */
    public function binary(): ?string
    {
        return $this->describe()['path'];
    }

    /**
     * What is in use and why not the others.
     *
     * @return array{kind:string, path:?string, version:?string, reason:string}
     */
    public function describe(): array
    {
        return $this->resolved ??= $this->resolve();
    }

    /**
     * Whether the encoder setting is `cwebp` and no cwebp is usable: nothing may be converted then.
     *
     * @return bool
     */
    public function blocked(): bool
    {
        return $this->config->encoder() === 'cwebp' && $this->describe()['kind'] === self::KIND_GD;
    }

    /**
     * The pinned cwebp builds, in the order they are tried.
     *
     * @return array<int,array{version:string,url:string,tarballSha256:string,member:string,binarySha256:string}>
     */
    public function manifest(): array
    {
        $list = json_decode((string)@file_get_contents(__DIR__ . '/../etc/cwebp-manifest.json'), true);

        return is_array($list) ? array_values($list) : [];
    }

    /**
     * Forget the decision (after an install or a removal).
     *
     * @return void
     */
    public function reset(): void
    {
        $this->resolved = null;
        $this->versions = [];
    }

    /**
     * @return array{kind:string, path:?string, version:?string, reason:string}
     */
    private function resolve(): array
    {
        $mode = $this->config->encoder();
        if ($mode === 'gd') {
            // no binary is looked for, no process is asked
            return ['kind' => self::KIND_GD, 'path' => null, 'version' => null, 'reason' => 'encoder set to GD only'];
        }
        $found = $this->resolveBinary();
        if ($mode === 'cwebp' && $found['kind'] === self::KIND_GD) {
            $found['reason'] = 'encoder set to cwebp only, no usable cwebp: ' . $found['reason'];
        }

        return $found;
    }

    /**
     * @return array{kind:string, path:?string, version:?string, reason:string}
     */
    private function resolveBinary(): array
    {
        if (!$this->runner->isAvailable()) {
            // no binary can run without proc_open
            return ['kind' => self::KIND_GD, 'path' => null, 'version' => null, 'reason' => 'process execution disabled'];
        }
        $skipped = [];
        foreach ($this->systemList() as $candidate) {
            $hit = $this->binaries->locate([$candidate], null, null, null, null);
            if ($hit !== null && $this->answers($hit['path'], 'system', $skipped)) {
                return $this->found($hit, $skipped);
            }
        }

        $custom = $this->config->customCwebpPath();
        if ($this->config->customCwebpInvalid()) {
            // a configured but invalid custom value is refused; it does not fall back to the managed binary
            $skipped[] = 'custom: invalid env.php value';
        } elseif ($custom === null) {
            $hit = $this->managed($skipped);
            if ($hit !== null && $this->answers($hit['path'], 'managed', $skipped)) {
                return $this->found($hit, $skipped);
            }
        } else {
            $sha = $this->config->customCwebpSha256();
            if ($sha === null) {
                $skipped[] = 'custom: sha256 missing, binary refused';
            } else {
                $hit = $this->binaries->locate([], null, null, $custom, $sha);
                if ($hit === null) {
                    $skipped[] = is_file($custom) && hash_file('sha256', $custom) !== strtolower($sha)
                        ? 'custom: hash mismatch' : 'custom: not found, not executable or not allowed';
                } elseif ($this->answers($hit['path'], 'custom', $skipped)) {
                    return $this->found($hit, $skipped);
                }
            }
        }

        return [
            'kind' => self::KIND_GD,
            'path' => null,
            'version' => null,
            'reason' => $skipped === [] ? 'no cwebp binary found' : implode('; ', $skipped),
        ];
    }

    /**
     * The managed copy, trusted only when its hash equals one of the pinned binaries.
     *
     * @param string[] $skipped
     * @return array{path:string,kind:string}|null
     */
    private function managed(array &$skipped): ?array
    {
        if (!is_file(self::MANAGED_PATH)) {
            return null;
        }
        $hash = (string)hash_file('sha256', self::MANAGED_PATH);
        $pinned = array_values(array_filter(
            array_column($this->manifest(), 'binarySha256'),
            static fn ($sha): bool => is_string($sha) && hash_equals(strtolower($sha), $hash)
        ));
        $hit = $this->binaries->locate([], self::MANAGED_PATH, $pinned[0] ?? null, null, null);
        if ($hit === null) {
            $skipped[] = $pinned === [] ? 'managed: hash mismatch' : 'managed: not executable or not allowed';
        }

        return $hit;
    }

    /**
     * @param array{path:string,kind:string} $hit
     * @param string[] $skipped
     * @return array{kind:string, path:?string, version:?string, reason:string}
     */
    private function found(array $hit, array $skipped): array
    {
        return [
            'kind' => $hit['kind'],
            'path' => $hit['path'],
            'version' => $this->versions[$hit['path']],
            'reason' => implode('; ', $skipped),
        ];
    }

    /**
     * Whether the binary answers `-version` with exit 0 (asked once per path and process).
     *
     * @param string $path
     * @param string $label
     * @param string[] $skipped
     * @return bool
     */
    private function answers(string $path, string $label, array &$skipped): bool
    {
        if (!array_key_exists($path, $this->versions)) {
            $run = $this->runner->run([$path, '-version'], self::VERSION_TIMEOUT);
            $this->versions[$path] = $run['exit'] === 0 ? trim($run['stdout']) : null;
        }
        if ($this->versions[$path] === null) {
            $skipped[] = $label . ': ' . $path . ' failed -version';
        }

        return $this->versions[$path] !== null;
    }

    /**
     * @return string[]
     */
    private function systemList(): array
    {
        if ($this->systemCandidates !== null) {
            return array_values($this->systemCandidates);
        }
        $list = self::SYSTEM;
        foreach (explode(':', (string)getenv('PATH')) as $dir) {
            if ($dir !== '' && $dir[0] === '/') {
                $list[] = rtrim($dir, '/') . '/cwebp';
            }
        }

        return array_values(array_unique($list));
    }
}
