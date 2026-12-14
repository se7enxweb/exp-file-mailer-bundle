<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle\Command;

use Se7enxweb\ExpFileMailerBundle\Store\MailStore;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * exp:file-mailer:list - the kept mail, newest first.
 */
class ListMailCommand extends AbstractStoreCommand
{
    const NAME = 'exp:file-mailer:list';

    public function __construct(MailStore $store)
    {
        parent::__construct($store, self::NAME);
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Lists the mail kept by the file:// mailer transport, newest first')
            ->addOption('limit', 'l', InputOption::VALUE_REQUIRED, 'Show at most this many mails (0 = all)', '20')
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'table or json', 'table');
        $this->addPathOption();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $store = $this->storeFor($input);
        $mails = $store->all((int) $input->getOption('limit'));

        if ($input->getOption('format') === 'json') {
            $rows = array();
            foreach ($mails as $mail) {
                unset($mail['text'], $mail['html']);
                $rows[] = $mail;
            }
            $output->writeln((string) json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return 0;
        }

        $output->writeln(sprintf('<info>%d</info> mail(s) in %s', $store->count(), $store->getDirectory()));
        if (!$mails) {
            return 0;
        }
        $table = new Table($output);
        $table->setHeaders(array('Id', 'Kept', 'Subject', 'To', 'Cc/Bcc', 'Att.', 'Relayed'));
        foreach ($mails as $mail) {
            $table->addRow(array(
                $mail['id'],
                isset($mail['created']) ? substr((string) $mail['created'], 0, 19) : '',
                self::shorten(isset($mail['subject']) ? (string) $mail['subject'] : '', 40),
                self::shorten(self::joined(isset($mail['to']) ? $mail['to'] : array()), 40),
                sprintf('%d/%d', isset($mail['cc']) ? count($mail['cc']) : 0, isset($mail['bcc']) ? count($mail['bcc']) : 0),
                isset($mail['attachments']) ? count($mail['attachments']) : 0,
                isset($mail['relayed_to']) && $mail['relayed_to'] ? count($mail['relayed_to']) : '-',
            ));
        }
        $table->render();

        return 0;
    }

    private static function shorten(string $text, int $length): string
    {
        if (function_exists('mb_strlen') && mb_strlen($text) > $length) {
            return mb_substr($text, 0, $length - 3) . '...';
        }

        return strlen($text) > $length ? substr($text, 0, $length - 3) . '...' : $text;
    }
}
