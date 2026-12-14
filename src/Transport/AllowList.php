<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle\Transport;

/**
 * Decides which recipients may leave the site through the relay transport.
 *
 * An entry containing "@" matches one address exactly (case-insensitive).
 * Any other entry is a domain and matches that domain and every subdomain of it:
 * "example.org" lets through "qa@example.org" and "qa@team.example.org", not "qa@notexample.org".
 */
class AllowList
{
    /** @var string[] */
    private $addresses = array();

    /** @var string[] */
    private $domains = array();

    /**
     * @param string[] $entries
     */
    public function __construct(array $entries)
    {
        foreach ($entries as $entry) {
            $entry = strtolower(trim((string) $entry));
            if ($entry === '') {
                continue;
            }
            if (strpos($entry, '@') !== false) {
                $this->addresses[$entry] = $entry;
            } else {
                $entry = ltrim($entry, '.*');
                if ($entry !== '') {
                    $this->domains[$entry] = $entry;
                }
            }
        }
    }

    /**
     * Builds a list from a comma or whitespace separated string, as used in a DSN query.
     */
    public static function fromString(string $list): self
    {
        $parts = preg_split('/[\s,;]+/', $list);

        return new self($parts === false ? array() : $parts);
    }

    public function isEmpty(): bool
    {
        return !$this->addresses && !$this->domains;
    }

    public function allows(string $address): bool
    {
        $address = strtolower(trim($address));
        if ($address === '' || isset($this->addresses[$address])) {
            return $address !== '';
        }
        $at = strrpos($address, '@');
        if ($at === false) {
            return false;
        }
        $domain = substr($address, $at + 1);
        foreach ($this->domains as $allowed) {
            if ($domain === $allowed) {
                return true;
            }
            $suffix = '.' . $allowed;
            if (strlen($domain) > strlen($suffix) && substr($domain, -strlen($suffix)) === $suffix) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string[]
     */
    public function entries(): array
    {
        return array_values(array_merge($this->addresses, $this->domains));
    }
}
