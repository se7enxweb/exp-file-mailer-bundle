<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle\Store;

/**
 * The directory that holds the kept mail.
 *
 * Every mail is two files with the same id:
 *   <id>.eml   the complete message as it would have gone on the wire (open it in any mail client)
 *   <id>.json  a sidecar with the envelope, every recipient (Bcc included), the attachment list,
 *              the text and HTML bodies and what was relayed
 *
 * Ids sort by time: 20261214-101500-123456-1a2b3c4d (date, time, microseconds, random).
 */
class MailStore
{
    const ID_PATTERN = '/^\d{8}-\d{6}-\d{6}-[0-9a-f]{8}$/';

    /** @var string */
    private $directory;

    public function __construct(string $directory)
    {
        $this->directory = rtrim($directory, '/');
    }

    public function getDirectory(): string
    {
        return $this->directory;
    }

    public static function isValidId(string $id): bool
    {
        return (bool) preg_match(self::ID_PATTERN, $id);
    }

    public function newId(): string
    {
        $now = microtime(true);
        $seconds = (int) floor($now);
        $micro = (int) round(($now - $seconds) * 1000000);
        if ($micro > 999999) {
            $micro = 999999;
        }

        return date('Ymd-His', $seconds) . '-' . sprintf('%06d', $micro) . '-' . bin2hex(random_bytes(4));
    }

    /**
     * Writes one mail. Both files are written to a temporary name first and renamed,
     * so a reader never sees half a message.
     *
     * @param array<string, mixed> $meta
     */
    public function write(string $id, string $eml, array $meta): void
    {
        if (!self::isValidId($id)) {
            throw new \InvalidArgumentException(sprintf('Invalid mail id "%s".', $id));
        }
        $this->ensureDirectory();
        $meta['id'] = $id;
        $meta['size'] = strlen($eml);
        $meta['sha256'] = hash('sha256', $eml);
        $json = json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $this->atomicWrite($this->path($id, 'eml'), $eml);
        $this->atomicWrite($this->path($id, 'json'), (string) $json . "\n");
    }

    /**
     * Newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(int $limit = 0): array
    {
        $ids = $this->ids();
        rsort($ids, SORT_STRING);
        if ($limit > 0) {
            $ids = array_slice($ids, 0, $limit);
        }
        $result = array();
        foreach ($ids as $id) {
            $meta = $this->meta($id);
            if ($meta !== null) {
                $result[] = $meta;
            }
        }

        return $result;
    }

    public function count(): int
    {
        return count($this->ids());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function meta(string $id): ?array
    {
        if (!self::isValidId($id) || !is_file($this->path($id, 'json'))) {
            return null;
        }
        $data = json_decode((string) file_get_contents($this->path($id, 'json')), true);
        if (!is_array($data)) {
            return null;
        }
        $data['id'] = $id;

        return $data;
    }

    public function raw(string $id): ?string
    {
        if (!self::isValidId($id) || !is_file($this->path($id, 'eml'))) {
            return null;
        }

        return (string) file_get_contents($this->path($id, 'eml'));
    }

    public function emlPath(string $id): string
    {
        return $this->path($id, 'eml');
    }

    public function delete(string $id): bool
    {
        if (!self::isValidId($id)) {
            return false;
        }
        $done = false;
        foreach (array('json', 'eml') as $ext) {
            $file = $this->path($id, $ext);
            if (is_file($file) && @unlink($file)) {
                $done = true;
            }
        }

        return $done;
    }

    /**
     * Applies the retention rules. 0 switches a rule off.
     *
     * @param int $maxFiles keep at most this many mails (the newest)
     * @param int $maxDays  drop mails older than this many days
     *
     * @return string[] the ids removed
     */
    public function prune(int $maxFiles, int $maxDays, ?int $now = null): array
    {
        $removed = array();
        $ids = $this->ids();
        rsort($ids, SORT_STRING);
        $now = $now === null ? time() : $now;
        foreach ($ids as $position => $id) {
            $tooMany = $maxFiles > 0 && $position >= $maxFiles;
            $tooOld = $maxDays > 0 && $this->timestamp($id) < $now - $maxDays * 86400;
            if (($tooMany || $tooOld) && $this->delete($id)) {
                $removed[] = $id;
            }
        }

        return $removed;
    }

    /**
     * The time a mail was kept, taken from its id.
     */
    public function timestamp(string $id): int
    {
        $time = \DateTime::createFromFormat('Ymd-His', substr($id, 0, 15));

        return $time === false ? 0 : $time->getTimestamp();
    }

    /**
     * @return string[]
     */
    private function ids(): array
    {
        if (!is_dir($this->directory)) {
            return array();
        }
        $ids = array();
        foreach ((array) scandir($this->directory) as $file) {
            if (substr((string) $file, -5) !== '.json') {
                continue;
            }
            $id = substr((string) $file, 0, -5);
            if (self::isValidId($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    private function path(string $id, string $extension): string
    {
        return $this->directory . '/' . $id . '.' . $extension;
    }

    private function ensureDirectory(): void
    {
        if (is_dir($this->directory)) {
            return;
        }
        // 02775: group writable and setgid, so the web server and the console user can both write
        if (!@mkdir($this->directory, 02775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException(sprintf('Cannot create the mail directory "%s".', $this->directory));
        }
    }

    private function atomicWrite(string $file, string $content): void
    {
        $temporary = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($temporary, $content, LOCK_EX) === false) {
            throw new \RuntimeException(sprintf('Cannot write "%s".', $temporary));
        }
        @chmod($temporary, 0664);
        if (!@rename($temporary, $file)) {
            @unlink($temporary);
            throw new \RuntimeException(sprintf('Cannot move the mail into "%s".', $file));
        }
    }
}
