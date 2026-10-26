<?php
/**
 * SMCstylus_Webp – Conversion backlog: work queue, negative cache and statistics.
 *
 * One row per media path (keyed by the sha1 of the path). `pending` rows are the work queue; `done`,
 * `not_smaller` and `refused` rows remember the outcome so a source is not converted again until it changes;
 * `failed` rows are retried 3 times with a 1 h backoff.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Model;

use Magento\Framework\App\ResourceConnection;
use SMCstylus\MainCore\Model\Image\ConvertResult;
use SMCstylus\MainCore\Model\Image\MediaPathGuard;

class Backlog
{
    public const STATUSES = ['pending', 'done', 'failed', 'not_smaller', 'refused'];
    private const TABLE = 'smcstylus_webp_backlog';
    private const MAX_ATTEMPTS = 3;
    private const MAX_PATH = 1024;
    private const MAX_ERROR = 255;
    private const ENQUEUE_CHUNK = 500;

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var MediaPathGuard */
    private MediaPathGuard $guard;

    /**
     * @param ResourceConnection $resource
     * @param MediaPathGuard $guard
     */
    public function __construct(ResourceConnection $resource, MediaPathGuard $guard)
    {
        $this->resource = $resource;
        $this->guard = $guard;
    }

    /**
     * Queue media paths (relative to pub/media) that have no fresh twin, in one multi-row statement.
     *
     * New rows become pending; a done row goes back to pending; not_smaller/refused rows go back to pending only
     * when the source mtime or size differs from the stored ones; pending and failed rows are left alone.
     * One statement per chunk of 500 paths, so a normal call (the page pass records at most 50) is one query.
     *
     * @param string[] $mediaPaths
     * @return void
     */
    public function enqueue(array $mediaPaths): void
    {
        $rows = [];
        foreach (array_unique($mediaPaths) as $path) {
            if (is_string($path) && $path !== '' && strlen($path) <= self::MAX_PATH) {
                $rows[] = $path;
            }
        }
        $changed = '(status = \'done\' OR (status IN (\'not_smaller\', \'refused\')'
            . ' AND NOT (source_bytes <=> VALUES(source_bytes) AND source_mtime <=> VALUES(source_mtime))))';
        foreach (array_chunk($rows, self::ENQUEUE_CHUNK) as $chunk) {
            $values = [];
            $binds = [];
            foreach ($chunk as $path) {
                [$bytes, $mtime] = $this->stat($path);
                $values[] = "(?, ?, 'pending', 0, ?, ?)";
                array_push($binds, sha1($path), $path, $bytes, $mtime);
            }
            // Assignments run left to right: attempts must be decided before status changes.
            $this->connection()->query(
                'INSERT INTO ' . $this->table() . ' (path_hash, media_path, status, attempts, source_bytes, source_mtime) VALUES '
                . implode(', ', $values)
                . " ON DUPLICATE KEY UPDATE attempts = IF($changed, 0, attempts), status = IF($changed, 'pending', status)",
                $binds
            );
        }
    }

    /**
     * Rows to convert now: pending, or failed fewer than 3 times and untouched for an hour. Oldest first.
     * Rows are not locked; they stay as they are until mark() or remove().
     *
     * @param int $limit
     * @return array<int,array<string,mixed>>
     */
    public function claim(int $limit): array
    {
        $limit = max(1, $limit);
        return $this->connection()->fetchAll(
            'SELECT media_path, status, attempts, source_bytes, source_mtime FROM ' . $this->table()
            . " WHERE status = 'pending' OR (status = 'failed' AND attempts < ? AND updated_at < NOW() - INTERVAL 1 HOUR)"
            . " ORDER BY updated_at ASC, path_hash ASC LIMIT $limit",
            [self::MAX_ATTEMPTS]
        );
    }

    /**
     * Record the outcome for a path (creates the row when missing). `failed` increments attempts, every other
     * status resets it. The current source mtime and size are stored, and the twin size when there is a twin.
     *
     * @param string $mediaPath
     * @param ConvertResult|string $statusOrResult
     * @param string|null $error
     * @param string|null $encoder
     * @return void
     * @throws \InvalidArgumentException On an unknown status
     */
    public function mark(string $mediaPath, ConvertResult|string $statusOrResult, ?string $error = null, ?string $encoder = null): void
    {
        if ($statusOrResult instanceof ConvertResult) {
            $status = $statusOrResult->status;
            $error = $statusOrResult->error !== '' ? $statusOrResult->error : null;
            $encoder = $statusOrResult->encoder !== 'none' ? $statusOrResult->encoder : null;
        } else {
            $status = $statusOrResult;
        }
        if (!in_array($status, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Unknown backlog status: ' . $status);
        }
        if ($mediaPath === '' || strlen($mediaPath) > self::MAX_PATH) {
            return;
        }
        [$bytes, $mtime] = $this->stat($mediaPath);
        $twin = null;
        if ($status === 'done') {
            $size = @filesize($this->guard->mediaRoot() . '/' . $mediaPath . '.webp');
            $twin = $size !== false ? $size : ($statusOrResult instanceof ConvertResult ? $statusOrResult->bytesOut : null);
        }
        if ($error !== null) {
            $error = mb_strcut($error, 0, self::MAX_ERROR);
        }
        $failed = (int)($status === 'failed');
        $this->connection()->query(
            'INSERT INTO ' . $this->table()
            . ' (path_hash, media_path, status, attempts, source_bytes, source_mtime, twin_bytes, encoder, last_error)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE attempts = IF(? = 1, attempts + 1, 0), status = VALUES(status),'
            . ' source_bytes = VALUES(source_bytes), source_mtime = VALUES(source_mtime), twin_bytes = VALUES(twin_bytes),'
            . ' encoder = VALUES(encoder), last_error = VALUES(last_error)',
            [sha1($mediaPath), $mediaPath, $status, $failed, $bytes, $mtime, $twin, $encoder, $error, $failed]
        );
    }

    /**
     * @param string $mediaPath
     * @return void
     */
    public function remove(string $mediaPath): void
    {
        $this->connection()->delete($this->table(), ['path_hash = ?' => sha1($mediaPath)]);
    }

    /**
     * Row count per status, every status present.
     *
     * @return array<string,int>
     */
    public function counts(): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        $rows = $this->connection()->fetchPairs('SELECT status, COUNT(*) FROM ' . $this->table() . ' GROUP BY status');
        foreach ($rows as $status => $n) {
            $counts[$status] = (int)$n;
        }
        return $counts;
    }

    /**
     * Bytes saved: source minus twin over the done rows.
     *
     * @return int
     */
    public function bytesSaved(): int
    {
        return (int)$this->connection()->fetchOne(
            'SELECT COALESCE(SUM(CAST(source_bytes AS SIGNED) - CAST(twin_bytes AS SIGNED)), 0) FROM ' . $this->table()
            . " WHERE status = 'done' AND source_bytes IS NOT NULL AND twin_bytes IS NOT NULL"
        );
    }

    /**
     * The paths among $mediaPaths whose backlog row is terminal: not smaller, refused, or failed the most times
     * allowed. A done row is not terminal: its twin is gone, so it is queued again like enqueue() does. One query per
     * chunk of 500 paths. `retry()` puts the terminal ones back in the queue.
     *
     * @param string[] $mediaPaths
     * @return string[] Terminal media paths
     */
    public function terminalOf(array $mediaPaths): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($mediaPaths)), self::ENQUEUE_CHUNK) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $rows = $this->connection()->fetchCol(
                'SELECT media_path FROM ' . $this->table() . " WHERE path_hash IN ($in)"
                . " AND (status IN ('not_smaller', 'refused') OR (status = 'failed' AND attempts >= " . self::MAX_ATTEMPTS . '))',
                array_map('sha1', $chunk)
            );
            array_push($out, ...$rows);
        }
        return $out;
    }

    /**
     * Put every failed, not_smaller and refused row back in the queue with a fresh attempt count: failed ones after
     * the cause was fixed, not_smaller after the quality was lowered, refused ones after a converter became available.
     *
     * @return int Rows changed
     */
    public function retry(): int
    {
        return (int)$this->connection()->update(
            $this->table(),
            ['status' => 'pending', 'attempts' => 0],
            ["status IN ('failed', 'not_smaller', 'refused')"]
        );
    }

    /**
     * @param string $mediaPath
     * @return array{0:?int,1:?int} source size and mtime, null when the file cannot be read
     */
    private function stat(string $mediaPath): array
    {
        $root = $this->guard->mediaRoot();
        $st = $root === '' ? false : @stat($root . '/' . $mediaPath);
        return $st === false ? [null, null] : [(int)$st['size'], (int)$st['mtime']];
    }

    /**
     * @return \Magento\Framework\DB\Adapter\AdapterInterface
     */
    private function connection()
    {
        return $this->resource->getConnection();
    }

    /**
     * @return string
     */
    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
