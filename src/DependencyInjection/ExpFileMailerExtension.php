<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle\DependencyInjection;

use Se7enxweb\ExpFileMailerBundle\Command\ListMailCommand;
use Se7enxweb\ExpFileMailerBundle\Command\PurgeMailCommand;
use Se7enxweb\ExpFileMailerBundle\Command\SendTestMailCommand;
use Se7enxweb\ExpFileMailerBundle\Command\ShowMailCommand;
use Se7enxweb\ExpFileMailerBundle\Controller\ViewerController;
use Se7enxweb\ExpFileMailerBundle\Security\ViewerAccess;
use Se7enxweb\ExpFileMailerBundle\Store\MailStore;
use Se7enxweb\ExpFileMailerBundle\Transport\FileTransportFactory;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * Registers the file:// transport factory, the mail store, the console commands and the viewer.
 * Services are defined here in PHP, so the bundle needs no YAML or XML loader.
 */
class ExpFileMailerExtension extends Extension implements PrependExtensionInterface
{
    /**
     * On a site with the legacy bridge, a siteaccess in legacy_mode bypasses the Symfony router.
     * The viewer routes are declared legacy aware, so they answer on every siteaccess.
     */
    public function prepend(ContainerBuilder $container): void
    {
        if ($container->hasExtension('ez_publish_legacy')) {
            $container->prependExtensionConfig('ez_publish_legacy', array('legacy_aware_routes' => array('exp_file_mailer_')));
        }
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);
        $optional = ContainerInterface::NULL_ON_INVALID_REFERENCE;

        $container->setParameter('exp_file_mailer.path', $config['path']);
        $container->setParameter('exp_file_mailer.max_files', $config['max_files']);
        $container->setParameter('exp_file_mailer.max_days', $config['max_days']);

        // the transport factory, picked up by framework.mailer through the tag
        $locator = (new Definition(ServiceLocator::class, array(array(
            'mailer.transport_factory' => new ServiceClosureArgument(new Reference('mailer.transport_factory', $optional)),
        ))))->addTag('container.service_locator');
        $container->setDefinition('exp_file_mailer.relay_locator', $locator);

        $container->setDefinition('exp_file_mailer.transport_factory', (new Definition(FileTransportFactory::class, array(
            array(
                'path' => $config['path'],
                'max_files' => $config['max_files'],
                'max_days' => $config['max_days'],
                'allow' => $config['allow'],
                'relay_dsn' => $config['relay_dsn'],
            ),
            '%kernel.project_dir%',
            '%kernel.environment%',
            new Reference('exp_file_mailer.relay_locator'),
            new Reference('event_dispatcher', $optional),
            new Reference('logger', $optional),
        )))->addTag('mailer.transport_factory')->addTag('monolog.logger', array('channel' => 'mailer')));

        // the store the commands and the viewer read
        $container->setDefinition('exp_file_mailer.store', new Definition(MailStore::class, array('%exp_file_mailer.path%')));
        $container->setAlias(MailStore::class, 'exp_file_mailer.store');

        $commands = array(
            ListMailCommand::class => array(ListMailCommand::NAME, array(new Reference('exp_file_mailer.store'))),
            ShowMailCommand::class => array(ShowMailCommand::NAME, array(new Reference('exp_file_mailer.store'))),
            PurgeMailCommand::class => array(PurgeMailCommand::NAME, array(
                new Reference('exp_file_mailer.store'),
                '%exp_file_mailer.max_files%',
                '%exp_file_mailer.max_days%',
            )),
            SendTestMailCommand::class => array(SendTestMailCommand::NAME, array(
                new Reference('mailer.mailer', $optional),
                new Reference('mailer.transport_factory', $optional),
            )),
        );
        foreach ($commands as $class => $command) {
            $container->setDefinition($class, (new Definition($class, $command[1]))
                ->addTag('console.command', array('command' => $command[0])));
        }

        // the viewer
        $container->setDefinition('exp_file_mailer.viewer_access', new Definition(ViewerAccess::class, array(
            $config['viewer']['enabled'],
            $config['viewer']['environments'],
            $config['viewer']['roles'],
            $config['viewer']['policy'],
            '%kernel.environment%',
            new Reference('security.authorization_checker', $optional),
        )));
        $container->setDefinition(ViewerController::class, (new Definition(ViewerController::class, array(
            new Reference('exp_file_mailer.store'),
            new Reference('exp_file_mailer.viewer_access'),
            new Reference('twig'),
            dirname(__DIR__) . '/Resources/public/viewer.css',
        )))->setPublic(true)->addTag('controller.service_arguments'));
    }
}
