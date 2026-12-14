<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle\Command;

use Se7enxweb\ExpFileMailerBundle\Store\MailStore;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * exp:file-mailer:purge - applies retention, or removes kept mail by age, count or all of it.
 * Suitable for a systemd timer or a cron entry.
 */
class PurgeMailCommand extends AbstractStoreCommand
{
    const NAME = 'exp:file-mailer:purge';

    /** @var int */
    private $maxFiles;

    /** @var int */
    private $maxDays;

    public function __construct(MailStore $store, int $maxFiles = 0, int $maxDays = 0)
    {
        $this->maxFiles = $maxFiles;
        $this->maxDays = $maxDays;
        parent::__construct($store, self::NAME);
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Removes mail kept by the file:// mailer transport (without options: the configured retention)')
            ->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'Remove mails older than this many days')
            ->addOption('keep', null, InputOption::VALUE_REQUIRED, 'Keep only this many of the newest mails')
            ->addOption('id', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Remove these mail ids')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Remove every kept mail')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only list what would be removed');
        $this->addPathOption();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $store = $this->storeFor($input);
        $dryRun = (bool) $input->getOption('dry-run');
        $ids = (array) $input->getOption('id');

        if ($ids) {
            $targets = array();
            foreach ($ids as $id) {
                if ($store->meta((string) $id) !== null) {
                    $targets[] = (string) $id;
                }
            }
        } else {
            if ($input->getOption('all')) {
                $keep = 0;
                $days = 0;
                $everything = true;
            } else {
                $everything = false;
                $keep = $input->getOption('keep') !== null ? (int) $input->getOption('keep') : null;
                $days = $input->getOption('older-than') !== null ? (int) $input->getOption('older-than') : null;
                if ($keep === null && $days === null) {
                    $keep = $this->maxFiles;
                    $days = $this->maxDays;
                    if ($keep <= 0 && $days <= 0) {
                        $output->writeln('<comment>No retention configured (max_files, max_days); use --older-than, --keep, --id or --all.</comment>');

                        return 0;
                    }
                }
                $keep = (int) $keep;
                $days = (int) $days;
            }
            $targets = $this->select($store, $everything, $keep, $days);
        }

        foreach ($targets as $id) {
            if (!$dryRun) {
                $store->delete($id);
            }
            if ($output->isVerbose() || $dryRun) {
                $output->writeln(($dryRun ? 'would remove ' : 'removed ') . $id);
            }
        }
        $output->writeln(sprintf('%s %d mail(s), %d left in %s', $dryRun ? 'Would remove' : 'Removed', count($targets), $store->count(), $store->getDirectory()));

        return 0;
    }

    /**
     * @return string[]
     */
    private function select(MailStore $store, bool $everything, int $keep, int $days): array
    {
        $result = array();
        $limit = time() - $days * 86400;
        foreach ($store->all() as $position => $mail) {
            $id = (string) $mail['id'];
            if ($everything
                || ($keep > 0 && $position >= $keep)
                || ($days > 0 && $store->timestamp($id) < $limit)) {
                $result[] = $id;
            }
        }

        return $result;
    }
}
