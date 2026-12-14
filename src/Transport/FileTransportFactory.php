<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle\Transport;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Se7enxweb\ExpFileMailerBundle\Store\MailStore;
use Symfony\Component\Mailer\Exception\InvalidArgumentException;
use Symfony\Component\Mailer\Exception\UnsupportedSchemeException;
use Symfony\Component\Mailer\Transport\AbstractTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Builds the file transport from a DSN such as
 *
 *   file://default
 *   file://default?path=%kernel.project_dir%/var/mail&max_files=500&max_days=14
 *   file://default?allow=example.org,qa@example.net&relay=env:MAILER_RELAY_DSN
 *
 * Query options (each one falls back to the exp_file_mailer bundle configuration):
 *   path       directory for the .eml and .json files; %kernel.project_dir% and %kernel.environment% are replaced
 *   max_files  keep at most this many mails, 0 = no limit
 *   max_days   remove mails older than this many days, 0 = keep forever
 *   allow      comma separated domains and addresses that may be delivered for real
 *   relay      the DSN that delivers to the allowed recipients: a URL encoded DSN or env:VARIABLE_NAME
 */
class FileTransportFactory extends AbstractTransportFactory
{
    const SCHEME = 'file';

    /** @var array<string, mixed> */
    private $defaults;

    /** @var string */
    private $projectDir;

    /** @var string */
    private $environment;

    /** @var ContainerInterface|null */
    private $locator;

    /** @var EventDispatcherInterface|null */
    private $eventDispatcher;

    /** @var LoggerInterface|null */
    private $transportLogger;

    /**
     * @param array<string, mixed>   $defaults path, max_files, max_days, allow (string[]), relay_dsn
     * @param ContainerInterface|null $locator  gives "mailer.transport_factory" to build the relay transport
     */
    public function __construct(
        array $defaults,
        string $projectDir,
        string $environment = 'prod',
        ?ContainerInterface $locator = null,
        ?EventDispatcherInterface $dispatcher = null,
        ?LoggerInterface $logger = null
    ) {
        parent::__construct($dispatcher, null, $logger);
        $this->defaults = $defaults + array(
            'path' => '%kernel.project_dir%/var/mail',
            'max_files' => 0,
            'max_days' => 0,
            'allow' => array(),
            'relay_dsn' => null,
        );
        $this->projectDir = $projectDir;
        $this->environment = $environment;
        $this->locator = $locator;
        $this->eventDispatcher = $dispatcher;
        $this->transportLogger = $logger;
    }

    public function create(Dsn $dsn): TransportInterface
    {
        if (self::SCHEME !== $dsn->getScheme()) {
            throw new UnsupportedSchemeException($dsn, self::SCHEME, $this->getSupportedSchemes());
        }

        $path = $this->resolvePath((string) $dsn->getOption('path', $this->defaults['path']));
        $maxFiles = (int) $dsn->getOption('max_files', $this->defaults['max_files']);
        $maxDays = (int) $dsn->getOption('max_days', $this->defaults['max_days']);

        $allow = $dsn->getOption('allow');
        $allowList = $allow !== null
            ? AllowList::fromString(is_array($allow) ? implode(',', $allow) : (string) $allow)
            : new AllowList((array) $this->defaults['allow']);

        $relayDsn = $dsn->getOption('relay', $this->defaults['relay_dsn']);
        $relay = null;
        if ($relayDsn !== null && $relayDsn !== '' && !$allowList->isEmpty()) {
            $relay = $this->createRelay((string) $relayDsn);
        }

        return new FileTransport(
            new MailStore($path),
            $allowList,
            $relay,
            $maxFiles,
            $maxDays,
            $this->describe($path, $maxFiles, $maxDays, $allowList, $relay !== null),
            $this->eventDispatcher,
            $this->transportLogger
        );
    }

    public function resolvePath(string $path): string
    {
        return strtr($path, array(
            '%kernel.project_dir%' => $this->projectDir,
            '%kernel.environment%' => $this->environment,
        ));
    }

    protected function getSupportedSchemes(): array
    {
        return array(self::SCHEME);
    }

    private function createRelay(string $relayDsn): TransportInterface
    {
        if (strpos($relayDsn, 'env:') === 0) {
            $name = substr($relayDsn, 4);
            $value = isset($_SERVER[$name]) ? $_SERVER[$name] : (isset($_ENV[$name]) ? $_ENV[$name] : getenv($name));
            if (!is_string($value) || $value === '') {
                throw new InvalidArgumentException(sprintf('The relay DSN variable "%s" is not set.', $name));
            }
            $relayDsn = $value;
        }
        if (stripos(ltrim($relayDsn), self::SCHEME . '://') === 0) {
            throw new InvalidArgumentException('The relay of the file transport cannot be another file transport.');
        }
        if ($this->locator === null || !$this->locator->has('mailer.transport_factory')) {
            throw new InvalidArgumentException('A relay needs the Symfony Mailer transport factory (framework.mailer).');
        }

        return $this->locator->get('mailer.transport_factory')->fromString($relayDsn);
    }

    /**
     * A readable DSN for logs and the profiler, never holding the relay credentials.
     */
    private function describe(string $path, int $maxFiles, int $maxDays, AllowList $allowList, bool $relay): string
    {
        $query = array('path' => $path);
        if ($maxFiles > 0) {
            $query['max_files'] = $maxFiles;
        }
        if ($maxDays > 0) {
            $query['max_days'] = $maxDays;
        }
        if (!$allowList->isEmpty()) {
            $query['allow'] = implode(',', $allowList->entries());
        }
        if ($relay) {
            $query['relay'] = 'configured';
        }

        return 'file://default?' . urldecode(http_build_query($query));
    }
}
