<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle\Command;

use Se7enxweb\ExpFileMailerBundle\Store\MailStore;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * exp:file-mailer:show <id|latest> - one kept mail: envelope, recipients, attachments and body.
 */
class ShowMailCommand extends AbstractStoreCommand
{
    const NAME = 'exp:file-mailer:show';

    public function __construct(MailStore $store)
    {
        parent::__construct($store, self::NAME);
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Shows one mail kept by the file:// mailer transport')
            ->addArgument('id', InputArgument::OPTIONAL, 'Mail id from exp:file-mailer:list, or "latest"', 'latest')
            ->addOption('raw', null, InputOption::VALUE_NONE, 'Print the complete .eml file')
            ->addOption('html', null, InputOption::VALUE_NONE, 'Print the HTML body instead of the text body')
            ->addOption('file', null, InputOption::VALUE_NONE, 'Print only the path of the .eml file');
        $this->addPathOption();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $store = $this->storeFor($input);
        $id = $this->resolveId($store, (string) $input->getArgument('id'));
        $meta = $id !== null ? $store->meta($id) : null;
        if ($meta === null) {
            $output->writeln('<error>No such mail.</error>');

            return 1;
        }

        if ($input->getOption('file')) {
            $output->writeln($store->emlPath((string) $id));

            return 0;
        }
        if ($input->getOption('raw')) {
            $output->write((string) $store->raw((string) $id), false, OutputInterface::OUTPUT_RAW);

            return 0;
        }

        $rows = array(
            'Id' => $meta['id'],
            'Kept' => isset($meta['created']) ? $meta['created'] : '',
            'Subject' => isset($meta['subject']) ? $meta['subject'] : '',
            'From' => self::joined(isset($meta['from']) ? $meta['from'] : array()),
            'To' => self::joined(isset($meta['to']) ? $meta['to'] : array()),
            'Cc' => self::joined(isset($meta['cc']) ? $meta['cc'] : array()),
            'Bcc' => self::joined(isset($meta['bcc']) ? $meta['bcc'] : array()),
            'Envelope from' => isset($meta['envelope_sender']) ? $meta['envelope_sender'] : '',
            'Envelope to' => self::joined(isset($meta['envelope_recipients']) ? $meta['envelope_recipients'] : array()),
            'Relayed to' => self::joined(isset($meta['relayed_to']) ? $meta['relayed_to'] : array()),
            'Held' => self::joined(isset($meta['held']) ? $meta['held'] : array()),
            'Size' => (isset($meta['size']) ? $meta['size'] : 0) . ' bytes',
            'File' => $store->emlPath((string) $id),
        );
        if (!empty($meta['relay_error'])) {
            $rows['Relay error'] = $meta['relay_error'];
        }
        foreach ($rows as $label => $value) {
            $output->writeln(sprintf('<comment>%-14s</comment> %s', $label . ':', $value));
        }
        if (!empty($meta['attachments'])) {
            $output->writeln('<comment>Attachments:</comment>');
            foreach ($meta['attachments'] as $attachment) {
                $output->writeln(sprintf('  - %s (%s, %d bytes)', $attachment['name'], $attachment['content_type'], $attachment['size']));
            }
        }

        $body = $input->getOption('html') ? $meta['html'] : $meta['text'];
        if (($body === null || $body === '') && !$input->getOption('html') && !empty($meta['html'])) {
            // no text part: show the HTML part as plain text
            $body = trim((string) preg_replace('/\n{3,}/', "\n\n", html_entity_decode(strip_tags((string) preg_replace('/<(style|script)\b.*?<\/\1>/is', '', (string) $meta['html'])), ENT_QUOTES)));
        }
        $output->writeln('');
        $output->write((string) $body, false, OutputInterface::OUTPUT_RAW);
        $output->writeln('');

        return 0;
    }
}
