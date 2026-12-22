<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle\Transport;

use Psr\Log\LoggerInterface;
use Se7enxweb\ExpFileMailerBundle\Store\MailStore;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Message;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Keeps every message as an .eml file (plus a JSON sidecar) instead of delivering it.
 *
 * Optionally a relay transport delivers the message to the recipients on the allow list,
 * and only to them: the relay gets an envelope that holds the allowed recipients alone,
 * so a Cc or Bcc outside the list never leaves the site even though it stays in the headers.
 */
class FileTransport extends AbstractTransport
{
    /** @var MailStore */
    private $store;

    /** @var AllowList */
    private $allowList;

    /** @var TransportInterface|null */
    private $relay;

    /** @var int */
    private $maxFiles;

    /** @var int */
    private $maxDays;

    /** @var string */
    private $dsnString;

    /** @var LoggerInterface|null */
    private $fileLogger;

    public function __construct(
        MailStore $store,
        AllowList $allowList,
        ?TransportInterface $relay = null,
        int $maxFiles = 0,
        int $maxDays = 0,
        string $dsnString = 'file://default',
        ?EventDispatcherInterface $dispatcher = null,
        ?LoggerInterface $logger = null
    ) {
        parent::__construct($dispatcher, $logger);
        $this->store = $store;
        $this->allowList = $allowList;
        $this->relay = $relay;
        $this->maxFiles = max(0, $maxFiles);
        $this->maxDays = max(0, $maxDays);
        $this->dsnString = $dsnString;
        $this->fileLogger = $logger;
    }

    public function getStore(): MailStore
    {
        return $this->store;
    }

    public function getRelay(): ?TransportInterface
    {
        return $this->relay;
    }

    public function getAllowList(): AllowList
    {
        return $this->allowList;
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        $envelope = $message->getEnvelope();

        $recipients = array();
        foreach ($envelope->getRecipients() as $address) {
            $recipients[] = $address->getAddress();
        }

        // 1. relay the allowed recipients, if a relay is configured
        $relayed = array();
        $relayError = null;
        if ($this->relay !== null && !$this->allowList->isEmpty()) {
            $allowed = array();
            foreach ($envelope->getRecipients() as $address) {
                if ($this->allowList->allows($address->getAddress())) {
                    $allowed[] = $address;
                }
            }
            if ($allowed) {
                try {
                    $this->relay->send($original, new Envelope($envelope->getSender(), $allowed));
                    foreach ($allowed as $address) {
                        $relayed[] = $address->getAddress();
                    }
                } catch (\Throwable $e) {
                    $relayError = $e;
                }
            }
        }

        // 2. keep the message, always, whatever the relay did
        $id = $this->store->newId();
        $bcc = $this->addresses($original instanceof Message ? $original : null, 'Bcc');
        $meta = array(
            'created' => date(DATE_ATOM),
            'message_id' => $message->getMessageId(),
            'transport' => $this->dsnString,
            'envelope_sender' => $envelope->getSender()->getAddress(),
            'envelope_recipients' => $recipients,
            'subject' => '',
            'from' => array(),
            'to' => array(),
            'cc' => array(),
            'bcc' => $bcc,
            'reply_to' => array(),
            'relayed_to' => $relayed,
            'held' => array_values(array_diff($recipients, $relayed)),
            'relay_error' => $relayError ? $relayError->getMessage() : null,
            'attachments' => array(),
            'text' => null,
            'html' => null,
        );
        if ($original instanceof Message) {
            $headers = $original->getHeaders();
            $meta['subject'] = $headers->has('Subject') ? (string) $headers->get('Subject')->getBodyAsString() : '';
            $meta['from'] = $this->addresses($original, 'From');
            $meta['to'] = $this->addresses($original, 'To');
            $meta['cc'] = $this->addresses($original, 'Cc');
            $meta['reply_to'] = $this->addresses($original, 'Reply-To');
        }
        if ($original instanceof Email) {
            $meta['text'] = $this->bodyString($original->getTextBody());
            $meta['html'] = $this->bodyString($original->getHtmlBody());
            foreach ($original->getAttachments() as $part) {
                $headers = $part->getPreparedHeaders();
                $name = $headers->getHeaderParameter('Content-Disposition', 'filename');
                $meta['attachments'][] = array(
                    'name' => $name !== null ? (string) $name : 'attachment',
                    'content_type' => $part->getMediaType() . '/' . $part->getMediaSubtype(),
                    'size' => strlen($part->getBody()),
                    'inline' => $headers->getHeaderBody('Content-Disposition') === 'inline',
                );
            }
        }

        $this->store->write($id, $this->envelopeHeaders($id, $meta) . $message->toString(), $meta);

        if ($this->fileLogger !== null) {
            $this->fileLogger->info('Mail kept as file {id} ({count} recipients, {relayed} relayed).', array(
                'id' => $id,
                'count' => count($recipients),
                'relayed' => count($relayed),
            ));
        }

        // 3. retention
        if ($this->maxFiles > 0 || $this->maxDays > 0) {
            $this->store->prune($this->maxFiles, $this->maxDays);
        }

        if ($relayError !== null) {
            throw $this->relayFailure(sprintf('The mail was kept as %s, but the relay failed: %s', $id, $relayError->getMessage()), $relayError);
        }
    }

    /**
     * The exception for a relay that failed after the message was kept.
     *
     * The message is already stored at that point, so sending it again would only keep another
     * copy (and relay it once more). When Symfony Messenger is installed, the exception is
     * therefore an UnrecoverableMessageHandlingException: a mail sent through an async transport
     * is not retried, and the failure lands in the failure transport, if one is configured.
     * Both kinds are RuntimeExceptions, so a synchronous send reports the error as before.
     */
    private function relayFailure(string $text, \Throwable $previous): \RuntimeException
    {
        $unrecoverable = 'Symfony\\Component\\Messenger\\Exception\\UnrecoverableMessageHandlingException';
        if (class_exists($unrecoverable)) {
            return new $unrecoverable($text, 0, $previous);
        }

        return new \RuntimeException($text, 0, $previous);
    }

    public function __toString(): string
    {
        return $this->dsnString;
    }

    /**
     * The trace headers put in front of the message. They are ordinary headers, so the .eml
     * still opens in any mail client, and they record what the wire never shows: the envelope and Bcc.
     *
     * @param array<string, mixed> $meta
     */
    private function envelopeHeaders(string $id, array $meta): string
    {
        $lines = array(
            'X-Exp-File-Mailer: kept ' . $id . ' at ' . $meta['created'],
            'X-Exp-Envelope-From: ' . $meta['envelope_sender'],
            $this->foldedList('X-Exp-Envelope-To', $meta['envelope_recipients']),
        );
        if ($meta['bcc']) {
            $lines[] = $this->foldedList('X-Exp-Bcc', $meta['bcc']);
        }
        if ($meta['relayed_to']) {
            $lines[] = $this->foldedList('X-Exp-Relayed-To', $meta['relayed_to']);
        }

        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * @param string[] $values
     */
    private function foldedList(string $name, array $values): string
    {
        // header injection guard: an address never holds a line break, but be strict anyway
        $clean = array();
        foreach ($values as $value) {
            $clean[] = preg_replace('/[\r\n]+/', ' ', (string) $value);
        }

        return $name . ': ' . implode(",\r\n ", $clean);
    }

    /**
     * @return string[]
     */
    private function addresses(?Message $message, string $header): array
    {
        if ($message === null || !$message->getHeaders()->has($header)) {
            return array();
        }
        $result = array();
        $value = $message->getHeaders()->get($header);
        if (method_exists($value, 'getAddresses')) {
            /** @var Address $address */
            foreach ($value->getAddresses() as $address) {
                $result[] = $address->toString();
            }
        } elseif (method_exists($value, 'getAddress')) {
            $result[] = $value->getAddress()->toString();
        }

        return $result;
    }

    /**
     * @param string|resource|null $body
     */
    private function bodyString($body): ?string
    {
        if ($body === null) {
            return null;
        }
        if (is_resource($body)) {
            $position = @ftell($body);
            @rewind($body);
            $content = stream_get_contents($body);
            if ($position !== false) {
                @fseek($body, $position);
            }

            return $content === false ? null : $content;
        }

        return (string) $body;
    }
}
