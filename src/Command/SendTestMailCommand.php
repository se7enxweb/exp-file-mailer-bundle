<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Email;

/**
 * exp:file-mailer:send-test - sends one test mail, through the site's mailer (MAILER_DSN)
 * or through an explicit --dsn, so the transport can be tried without touching the site's settings.
 */
class SendTestMailCommand extends Command
{
    const NAME = 'exp:file-mailer:send-test';

    /** @var MailerInterface|null */
    private $mailer;

    /** @var Transport|null */
    private $transports;

    public function __construct(?MailerInterface $mailer = null, ?Transport $transports = null)
    {
        $this->mailer = $mailer;
        $this->transports = $transports;
        parent::__construct(self::NAME);
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Sends a test mail through MAILER_DSN or an explicit --dsn')
            ->addArgument('to', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'Recipient address(es)')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'Sender address', 'no-reply@example.com')
            ->addOption('cc', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Cc address(es)')
            ->addOption('bcc', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Bcc address(es)')
            ->addOption('subject', null, InputOption::VALUE_REQUIRED, 'Subject', 'Test mail from the file mailer')
            ->addOption('attach', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'File(s) to attach')
            ->addOption('dsn', null, InputOption::VALUE_REQUIRED, 'Send through this transport DSN instead of MAILER_DSN, e.g. "file://default?path=var/mail-test"');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = (new Email())
            ->from((string) $input->getOption('from'))
            ->to(...(array) $input->getArgument('to'))
            ->subject((string) $input->getOption('subject'))
            ->text("This is a test mail.\n\nSent " . date(DATE_ATOM) . " by " . self::NAME . ".\n")
            ->html('<h1>Test mail</h1><p>This is a test mail, sent ' . htmlspecialchars(date(DATE_ATOM)) . ' by <code>' . self::NAME . '</code>.</p>');
        if ($input->getOption('cc')) {
            $email->cc(...(array) $input->getOption('cc'));
        }
        if ($input->getOption('bcc')) {
            $email->bcc(...(array) $input->getOption('bcc'));
        }
        foreach ((array) $input->getOption('attach') as $file) {
            if (!is_file((string) $file) || !is_readable((string) $file)) {
                $output->writeln(sprintf('<error>Cannot read the attachment "%s".</error>', $file));

                return 1;
            }
            $email->attachFromPath((string) $file);
        }

        $dsn = $input->getOption('dsn');
        if (is_string($dsn) && $dsn !== '') {
            if ($this->transports === null) {
                $output->writeln('<error>The Symfony Mailer transport factory is not available.</error>');

                return 1;
            }
            $transport = $this->transports->fromString($dsn);
            $transport->send($email);
            $output->writeln(sprintf('Sent through <info>%s</info>.', (string) $transport));

            return 0;
        }

        if ($this->mailer === null) {
            $output->writeln('<error>No mailer is configured (framework.mailer); use --dsn.</error>');

            return 1;
        }
        $this->mailer->send($email);
        $output->writeln('Sent through the site mailer (MAILER_DSN).');

        return 0;
    }
}
