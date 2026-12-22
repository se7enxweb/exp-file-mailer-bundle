<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.
//
// Plain PHP tests, no PHPUnit needed:
//   php tests/run.php                          (with the bundle's own vendor/ after composer install)
//   EXP_AUTOLOAD=/path/to/site/vendor/autoload.php php tests/run.php
// Prints PASS/FAIL per check and exits non-zero on any failure.

$autoload = getenv('EXP_AUTOLOAD') ?: __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "No autoloader: run composer install in the bundle or set EXP_AUTOLOAD.\n");
    exit(2);
}
require $autoload;
spl_autoload_register(function ($class) {
    $prefix = 'Se7enxweb\\ExpFileMailerBundle\\';
    if (strpos($class, $prefix) === 0) {
        $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
}, true, true);

use Se7enxweb\ExpFileMailerBundle\Store\MailStore;
use Se7enxweb\ExpFileMailerBundle\Transport\AllowList;
use Se7enxweb\ExpFileMailerBundle\Transport\FileTransport;
use Se7enxweb\ExpFileMailerBundle\Transport\FileTransportFactory;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

$failures = 0;
$checks = 0;
function check($label, $condition)
{
    global $failures, $checks;
    $checks++;
    if ($condition) {
        echo "PASS  $label\n";
    } else {
        $failures++;
        echo "FAIL  $label\n";
    }
}

/** A relay that remembers what it was asked to deliver. */
class RecordingTransport implements TransportInterface
{
    public $sent = array();

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $this->sent[] = $envelope;

        return new SentMessage($message, $envelope ?: Envelope::create($message));
    }

    public function __toString(): string
    {
        return 'recording://';
    }
}

$base = sys_get_temp_dir();
if (getenv('EXP_TEST_DIR')) {
    $base = getenv('EXP_TEST_DIR');
}
$dir = rtrim($base, '/') . '/exp-file-mailer-test-' . bin2hex(random_bytes(4));

// --- AllowList
$list = AllowList::fromString('example.org, qa@example.net');
check('allow list: exact address', $list->allows('QA@example.net'));
check('allow list: other address on that domain refused', !$list->allows('boss@example.net'));
check('allow list: domain', $list->allows('a@example.org'));
check('allow list: subdomain', $list->allows('a@team.example.org'));
check('allow list: look-alike domain refused', !$list->allows('a@notexample.org'));
check('allow list: empty list', AllowList::fromString('')->isEmpty());

// --- Factory
$factory = new FileTransportFactory(array(), '/srv/site', 'dev');
check('factory supports file://', $factory->supports(Dsn::fromString('file://default')));
check('factory refuses smtp://', !$factory->supports(Dsn::fromString('smtp://localhost')));
check('factory resolves %kernel.project_dir%', $factory->resolvePath('%kernel.project_dir%/var/mail') === '/srv/site/var/mail');
$transport = $factory->create(Dsn::fromString('file://default?path=' . $dir . '&max_files=3'));
check('factory builds a FileTransport', $transport instanceof FileTransport);
check('transport string shows path, not secrets', strpos((string) $transport, 'file://default?path=' . $dir) === 0);
$threw = false;
try {
    (new FileTransportFactory(array(), '/srv'))->create(Dsn::fromString('file://default?allow=example.org&relay=' . rawurlencode('file://default')));
} catch (\Exception $e) {
    $threw = true;
}
check('factory refuses a file:// relay (no loop)', $threw);

// --- Transport: kept, Bcc recorded, attachment kept
$email = (new Email())
    ->from('site@example.com')
    ->to('first@example.com', new Address('second@example.org', 'Second'))
    ->cc('cc@example.com')
    ->bcc('hidden@example.com')
    ->subject('Hello kept world')
    ->text("Plain body\n")
    ->html('<p>HTML body</p>')
    ->attach("col1,col2\n1,2\n", 'report.csv', 'text/csv');
$transport->send($email);
$store = new MailStore($dir);
$all = $store->all();
check('one mail kept', count($all) === 1);
$meta = $all[0];
check('sidecar has subject', $meta['subject'] === 'Hello kept world');
check('sidecar has Bcc', $meta['bcc'] === array('hidden@example.com'));
check('sidecar has all envelope recipients', count($meta['envelope_recipients']) === 4);
check('sidecar has the attachment', $meta['attachments'][0]['name'] === 'report.csv' && $meta['attachments'][0]['size'] === 14);
check('sidecar has text and html', $meta['text'] === "Plain body\n" && $meta['html'] === '<p>HTML body</p>');
check('nothing relayed without relay', $meta['relayed_to'] === array() && count($meta['held']) === 4);
$raw = $store->raw($meta['id']);
check('.eml records Bcc in a trace header', strpos($raw, 'X-Exp-Bcc: hidden@example.com') !== false);
check('.eml has the subject header', strpos($raw, 'Subject: Hello kept world') !== false);
check('.eml keeps the attachment', strpos($raw, 'filename=report.csv') !== false || strpos($raw, 'filename="report.csv"') !== false);
check('.eml has no Bcc header on the wire part', !preg_match('/^Bcc:/mi', $raw));
check('sidecar checksum matches the .eml', hash('sha256', $raw) === $meta['sha256']);

// --- Retention by count (max_files=3)
for ($i = 0; $i < 4; $i++) {
    $transport->send((new Email())->from('site@example.com')->to('x@example.com')->subject('n' . $i)->text('x'));
}
check('max_files keeps the newest 3', $store->count() === 3);
$subjects = array();
foreach ($store->all() as $mail) {
    $subjects[] = $mail['subject'];
}
check('newest first, oldest dropped', $subjects === array('n3', 'n2', 'n1'));

// --- Retention by age
$old = '20200101-000000-000000-0000abcd';
$store->write($old, "Subject: old\r\n\r\nold\r\n", array('subject' => 'old'));
check('old mail written', $store->meta($old) !== null);
$removed = $store->prune(0, 30);
check('max_days removes the old mail', in_array($old, $removed, true) && $store->meta($old) === null);
check('invalid ids are refused', $store->meta('../../etc/passwd') === null && !MailStore::isValidId('x/../y'));

// --- Relay for the allow list only
$relay = new RecordingTransport();
$relayed = new FileTransport(new MailStore($dir . '-relay'), AllowList::fromString('example.org'), $relay);
$relayed->send((new Email())->from('site@example.com')->to('dev@example.org', 'customer@example.com')->bcc('qa@team.example.org')->subject('mixed')->text('x'));
$sentTo = array();
foreach ($relay->sent[0]->getRecipients() as $address) {
    $sentTo[] = $address->getAddress();
}
sort($sentTo);
check('relay gets only allowed recipients', $sentTo === array('dev@example.org', 'qa@team.example.org'));
$relayMeta = (new MailStore($dir . '-relay'))->all();
check('relayed mail is still kept', count($relayMeta) === 1);
check('sidecar lists relayed and held', $relayMeta[0]['relayed_to'] === array('dev@example.org', 'qa@team.example.org') && $relayMeta[0]['held'] === array('customer@example.com'));

// --- A failing relay: kept once, reported, and never retried by Messenger
class FailingTransport implements TransportInterface
{
    public $attempts = 0;

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $this->attempts++;
        throw new \RuntimeException('relay down');
    }

    public function __toString(): string
    {
        return 'failing://';
    }
}
$failingRelay = new FailingTransport();
$failingStore = new MailStore($dir . '-failing');
$failing = new FileTransport($failingStore, AllowList::fromString('example.org'), $failingRelay);
$caught = null;
try {
    $failing->send((new Email())->from('site@example.com')->to('dev@example.org')->subject('relay down')->text('x'));
} catch (\Throwable $e) {
    $caught = $e;
}
check('failing relay: the send reports the error', $caught instanceof \RuntimeException && strpos($caught->getMessage(), 'relay down') !== false);
check('failing relay: the mail is kept once, with the error', $failingStore->count() === 1 && $failingStore->all()[0]['relay_error'] === 'relay down');
$unrecoverable = 'Symfony\\Component\\Messenger\\Exception\\UnrecoverableExceptionInterface';
if (interface_exists($unrecoverable)) {
    check('failing relay: Messenger does not retry (no second copy, no second relay)', $caught instanceof $unrecoverable);
    // what Messenger's retry listener looks at: the handler failure wrapping the transport's exception
    $handlerFailed = 'Symfony\\Component\\Messenger\\Exception\\HandlerFailedException';
    $envelopeClass = 'Symfony\\Component\\Messenger\\Envelope';
    if (class_exists($handlerFailed) && class_exists($envelopeClass)) {
        $wrapped = new $handlerFailed(new $envelopeClass(new \stdClass()), array($caught));
        $nested = method_exists($wrapped, 'getWrappedExceptions')
            ? $wrapped->getWrappedExceptions($unrecoverable, true)
            : $wrapped->getNestedExceptionOfClass($unrecoverable);
        check('failing relay: the handler failure is unrecoverable for the retry listener', count($nested) === 1);
    }
} else {
    echo "SKIP  failing relay: symfony/messenger is not installed\n";
}

// clean up the throwaway directories
foreach (array($dir, $dir . '-relay', $dir . '-failing') as $path) {
    foreach ((array) glob($path . '/*') as $file) {
        @unlink($file);
    }
    @rmdir($path);
}

echo sprintf("\n%d checks, %d failed: %s\n", $checks, $failures, $failures ? 'FAIL' : 'PASS');
exit($failures ? 1 : 0);
