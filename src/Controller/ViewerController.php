<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle\Controller;

use Se7enxweb\ExpFileMailerBundle\Security\ViewerAccess;
use Se7enxweb\ExpFileMailerBundle\Store\MailStore;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/**
 * The read-only mail viewer: a list, one mail, its HTML part in a sandbox, and the .eml download.
 * Nothing here changes or deletes mail; purging is the console's job.
 */
class ViewerController
{
    /** @var MailStore */
    private $store;

    /** @var ViewerAccess */
    private $access;

    /** @var Environment */
    private $twig;

    /** @var string */
    private $cssFile;

    public function __construct(MailStore $store, ViewerAccess $access, Environment $twig, string $cssFile)
    {
        $this->store = $store;
        $this->access = $access;
        $this->twig = $twig;
        $this->cssFile = $cssFile;
    }

    public function index(): Response
    {
        $this->guard();

        return $this->page('@ExpFileMailer/viewer/index.html.twig', array(
            'mails' => $this->store->all(200),
            'total' => $this->store->count(),
            'directory' => $this->store->getDirectory(),
        ));
    }

    public function show(string $id): Response
    {
        $this->guard();
        $meta = $this->store->meta($id);
        if ($meta === null) {
            throw new NotFoundHttpException('No such mail.');
        }

        return $this->page('@ExpFileMailer/viewer/show.html.twig', array('mail' => $meta));
    }

    /**
     * The HTML part, served on its own URL so the iframe that shows it can be sandboxed:
     * no scripts, no forms, no same-origin access, no remote loads except images.
     */
    public function html(string $id): Response
    {
        $this->guard();
        $meta = $this->store->meta($id);
        if ($meta === null || empty($meta['html'])) {
            throw new NotFoundHttpException('No HTML part.');
        }
        $response = new Response((string) $meta['html']);
        $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        $response->headers->set('Content-Security-Policy', "sandbox; default-src 'none'; img-src data: https:; style-src 'unsafe-inline'");

        return $this->noStore($response);
    }

    public function raw(string $id): Response
    {
        $this->guard();
        $raw = $this->store->raw($id);
        if ($raw === null) {
            throw new NotFoundHttpException('No such mail.');
        }
        $response = new Response($raw);
        $response->headers->set('Content-Type', 'message/rfc822');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $id . '.eml"');

        return $this->noStore($response);
    }

    /**
     * The viewer's stylesheet, served by the bundle itself so no assets:install step is needed.
     */
    public function css(): Response
    {
        $this->guard();
        $response = new Response((string) file_get_contents($this->cssFile));
        $response->headers->set('Content-Type', 'text/css; charset=UTF-8');

        return $this->noStore($response);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function page(string $template, array $parameters): Response
    {
        $response = new Response($this->twig->render($template, $parameters));
        $response->headers->set('Content-Security-Policy', "default-src 'self'; frame-src 'self'; img-src 'self' data:; style-src 'self'");

        return $this->noStore($response);
    }

    private function noStore(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    private function guard(): void
    {
        if (!$this->access->isEnabled()) {
            throw new NotFoundHttpException();
        }
        if (!$this->access->isGranted()) {
            $message = 'The mail viewer is restricted (' . $this->access->describe() . ').';
            // with the security component the firewall turns this into a login redirect for anonymous visitors
            $class = 'Symfony\\Component\\Security\\Core\\Exception\\AccessDeniedException';
            if (class_exists($class)) {
                throw new $class($message);
            }
            throw new AccessDeniedHttpException($message);
        }
    }
}
