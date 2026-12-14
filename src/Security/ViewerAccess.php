<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle\Security;

use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Who may open the mail viewer.
 *
 *   enabled: false              the viewer answers 404 for everyone
 *   environments: [dev]         open to everyone in these kernel environments
 *   roles: [ROLE_ADMIN]         otherwise: any one of these Symfony roles
 *   policy: setup/administrate  otherwise: this Exponential Platform policy (module/function)
 *
 * With no environment matching and neither roles nor a policy configured, nobody gets in.
 */
class ViewerAccess
{
    const PLATFORM_ATTRIBUTE = 'Ibexa\\Core\\MVC\\Symfony\\Security\\Authorization\\Attribute';

    /** @var bool */
    private $enabled;

    /** @var string[] */
    private $environments;

    /** @var string[] */
    private $roles;

    /** @var string|null */
    private $policy;

    /** @var string */
    private $environment;

    /** @var AuthorizationCheckerInterface|null */
    private $checker;

    /**
     * @param string[] $environments
     * @param string[] $roles
     */
    public function __construct(bool $enabled, array $environments, array $roles, ?string $policy, string $environment, ?AuthorizationCheckerInterface $checker = null)
    {
        $this->enabled = $enabled;
        $this->environments = $environments;
        $this->roles = $roles;
        $this->policy = $policy !== null && $policy !== '' ? $policy : null;
        $this->environment = $environment;
        $this->checker = $checker;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function isGranted(): bool
    {
        if (!$this->enabled) {
            return false;
        }
        if (in_array($this->environment, $this->environments, true)) {
            return true;
        }
        if ($this->checker === null) {
            return false;
        }
        try {
            foreach ($this->roles as $role) {
                if ($this->checker->isGranted($role)) {
                    return true;
                }
            }
            if ($this->policy !== null && strpos($this->policy, '/') !== false && class_exists(self::PLATFORM_ATTRIBUTE)) {
                list($module, $function) = explode('/', $this->policy, 2);
                $class = self::PLATFORM_ATTRIBUTE;
                if ($this->checker->isGranted(new $class($module, $function))) {
                    return true;
                }
            }
        } catch (\Exception $e) {
            // no token (route outside every firewall): not granted
            return false;
        }

        return false;
    }

    /**
     * A short description for error pages and the documentation.
     */
    public function describe(): string
    {
        $parts = array();
        if ($this->environments) {
            $parts[] = 'environment ' . implode(' or ', $this->environments);
        }
        if ($this->roles) {
            $parts[] = 'role ' . implode(' or ', $this->roles);
        }
        if ($this->policy !== null) {
            $parts[] = 'policy ' . $this->policy;
        }

        return $parts ? implode(', or ', $parts) : 'nobody';
    }
}
