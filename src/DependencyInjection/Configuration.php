<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * exp_file_mailer:
 *     path: '%kernel.project_dir%/var/mail'   # where the .eml and .json files go
 *     max_files: 0                            # keep at most N mails, 0 = no limit
 *     max_days: 0                             # drop mails older than N days, 0 = keep
 *     allow: []                               # domains / addresses that may be delivered for real
 *     relay_dsn: null                         # the real transport for them, e.g. '%env(MAILER_RELAY_DSN)%'
 *     viewer:
 *         enabled: true
 *         environments: [dev]                 # open to everyone in these environments
 *         roles: []                           # otherwise one of these Symfony roles
 *         policy: null                        # or this Exponential Platform policy, e.g. setup/administrate
 *
 * Options in the DSN query (file://default?max_days=7) win over these defaults.
 */
class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('exp_file_mailer');
        $root = $treeBuilder->getRootNode();

        $root
            ->children()
                ->scalarNode('path')->defaultValue('%kernel.project_dir%/var/mail')->cannotBeEmpty()->end()
                ->integerNode('max_files')->defaultValue(0)->min(0)->end()
                ->integerNode('max_days')->defaultValue(0)->min(0)->end()
                ->arrayNode('allow')->scalarPrototype()->end()->end()
                ->scalarNode('relay_dsn')->defaultNull()->end()
                ->arrayNode('viewer')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->end()
                        ->arrayNode('environments')->scalarPrototype()->end()->defaultValue(array('dev'))->end()
                        ->arrayNode('roles')->scalarPrototype()->end()->end()
                        ->scalarNode('policy')->defaultNull()->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
