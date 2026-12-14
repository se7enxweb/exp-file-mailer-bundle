<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle\Command;

use Se7enxweb\ExpFileMailerBundle\Store\MailStore;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * Shared by the commands that read the mail directory: the configured store, or --path.
 */
abstract class AbstractStoreCommand extends Command
{
    /** @var MailStore */
    protected $store;

    public function __construct(MailStore $store, string $name)
    {
        $this->store = $store;
        parent::__construct($name);
    }

    protected function addPathOption(): void
    {
        $this->addOption('path', null, InputOption::VALUE_REQUIRED, 'Mail directory to use instead of the configured exp_file_mailer.path');
    }

    protected function storeFor(InputInterface $input): MailStore
    {
        $path = $input->getOption('path');

        return is_string($path) && $path !== '' ? new MailStore($path) : $this->store;
    }

    /**
     * "latest" (or "last") stands for the newest mail.
     */
    protected function resolveId(MailStore $store, string $id): ?string
    {
        if ($id === 'latest' || $id === 'last') {
            $newest = $store->all(1);

            return $newest ? (string) $newest[0]['id'] : null;
        }

        return MailStore::isValidId($id) ? $id : null;
    }

    /**
     * @param mixed $list
     */
    protected static function joined($list): string
    {
        return is_array($list) ? implode(', ', $list) : '';
    }
}
