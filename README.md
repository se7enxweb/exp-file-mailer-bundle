# Exponential File Mailer Bundle

Outgoing mail of a dev or staging site must never reach real people, yet testers must be able to read
every message the site sends. This Symfony bundle adds a `file://` transport to Symfony Mailer for
Exponential Platform: every message is kept as a complete `.eml` file instead of being delivered.

- **Complete `.eml` files**: the message exactly as it would have gone on the wire, attachments included;
  open it in any mail client.
- **Every recipient recorded**: Bcc never appears on the wire, so the bundle puts the envelope and the Bcc
  list in trace headers (`X-Exp-Envelope-To`, `X-Exp-Bcc`) at the top of the `.eml`, and in a JSON sidecar.
- **Allow list with pass-through**: chosen domains or addresses are relayed to a real transport (any
  Symfony Mailer DSN); everybody else is only kept. The relay gets an envelope with the allowed recipients
  alone, so a Cc or Bcc outside the list never leaves the site.
- **Retention**: keep at most N mails and/or drop mails older than N days, applied on every send and by
  a console command.
- **Console commands**: `exp:file-mailer:list`, `exp:file-mailer:show`, `exp:file-mailer:purge`,
  `exp:file-mailer:send-test` (with `--dsn` to try a transport without touching `MAILER_DSN`).
- **Read-only viewer**: a list and one page per mail (headers, recipients, attachments, text part,
  HTML part in a sandboxed frame, `.eml` download), open only in the environments you name or to a
  Symfony role or an Exponential Platform policy such as `setup/administrate`.

## Requirements and compatibility

| | |
|---|---|
| Exponential | Exponential Platform 4.x / 5.x (Symfony 5.4, 6.4, 7.x); any Symfony application with Symfony Mailer |
| PHP | 7.4 - 8.6 (as far as your Symfony version allows) |
| Symfony Mailer | 5.4, 6.4, 7.x |

Older installs (Exponential 4.7 / Platform 5.4 on SwiftMailer) have no Symfony Mailer; see
"Legacy / built-in" below for what the kernel itself offers.

## Install

```bash
composer require se7enxweb/exp-file-mailer-bundle
```

With Symfony Flex the bundle is registered for you; otherwise add it to `config/bundles.php`:

```php
Se7enxweb\ExpFileMailerBundle\ExpFileMailerBundle::class => ['all' => true],
```

Point the mailer at the file transport in `.env.local` of the dev or staging site (never in `.env`, which
production shares):

```dotenv
MAILER_DSN="file://default?path=%kernel.project_dir%/var/mail&max_days=14"
```

Optional configuration, `config/packages/exp_file_mailer.yaml` (all keys shown with their defaults):

```yaml
exp_file_mailer:
    path: '%kernel.project_dir%/var/mail'   # where the .eml and .json files go
    max_files: 0                            # keep at most N mails, 0 = no limit
    max_days: 0                             # drop mails older than N days, 0 = keep
    allow: []                               # domains / addresses that may be delivered for real
    relay_dsn: null                         # the real transport for them
    viewer:
        enabled: true
        environments: [dev]                 # open to everyone in these environments
        roles: []                           # otherwise one of these Symfony roles
        policy: null                        # or this Exponential Platform policy, e.g. setup/administrate
```

The viewer routes, `config/routes/exp_file_mailer.yaml`:

```yaml
exp_file_mailer:
    resource: '@ExpFileMailerBundle/Resources/config/routes.xml'
    prefix: /_file-mailer
```

On Exponential Platform open it on the admin siteaccess, `/admin/_file-mailer/`: the admin siteaccess
already requires a login, and `policy: setup/administrate` limits it to administrators. With the legacy
bridge the routes are declared legacy aware, so they answer on legacy_mode siteaccesses too.

## The DSN

```
file://default?path=...&max_files=...&max_days=...&allow=...&relay=...
```

| Option | Meaning |
|---|---|
| `path` | Mail directory. `%kernel.project_dir%` and `%kernel.environment%` are replaced. Default: `exp_file_mailer.path`. |
| `max_files` | Keep at most this many mails (the newest). 0 = no limit. |
| `max_days` | Drop mails older than this many days. 0 = keep. |
| `allow` | Comma separated. An entry with `@` is one address; any other entry is a domain and its subdomains. |
| `relay` | The DSN that delivers to the allowed recipients: URL encoded (`smtp%3A%2F%2Fmailer%3A25`) or `env:VARIABLE`. |

Every DSN option falls back to the bundle configuration, so the DSN can stay short. Keep credentials out
of the DSN with `relay=env:MAILER_RELAY_DSN`:

```dotenv
MAILER_DSN="file://default?allow=example.org,qa@example.net&relay=env:MAILER_RELAY_DSN"
MAILER_RELAY_DSN="smtp://user:secret@smtp.example.org:587"
```

## Usage

```bash
bin/console exp:file-mailer:send-test tester@example.com --cc=lead@example.com --bcc=qa@example.com --attach=report.csv
bin/console exp:file-mailer:list
bin/console exp:file-mailer:show latest          # or an id from the list; --raw prints the .eml, --html the HTML part
bin/console exp:file-mailer:purge                # the configured retention
bin/console exp:file-mailer:purge --older-than=7 --dry-run
bin/console exp:file-mailer:send-test dev@example.org --dsn="file://default?path=var/mail-try"   # MAILER_DSN untouched
```

Each mail is two files with the same id (`20261214-100254-396127-90cc368e`): `<id>.eml` and `<id>.json`.

## Legacy / built-in

The Exponential 6 legacy kernel keeps mail as files without any package:

```ini
# settings/override/site.ini.append.php
[MailSettings]
Transport=file
# default var/log/mail
FileTransportDirectory=var/log/mail
```

`Transport=file` selects `eZFileTransport` (`lib/ezutils/classes/ezfiletransport.php`, through
`TransportAlias[file]`), which writes each mail as `<time>-<random>.mail` with its headers and body. For
a site that should still deliver, but only to one inbox, `DebugSending=enabled` with `DebugReceiverEmail=`
sends every mail to that address instead of the real recipients. On a Platform site with the legacy
bridge both halves need it: `MAILER_DSN` for Symfony code and `[MailSettings]` for legacy modules.

## Tests

```bash
php tests/run.php                                    # after composer install in the bundle
EXP_AUTOLOAD=/path/to/site/vendor/autoload.php php tests/run.php
```

## License

GNU General Public License v2.0 or later, see [LICENSE](LICENSE). Copyright 7x (se7enx.com).

More: [doc/INSTALL.md](doc/INSTALL.md), [doc/USAGE.md](doc/USAGE.md), [doc/CHANGELOG.md](doc/CHANGELOG.md),
[SECURITY.md](SECURITY.md), [CONTRIBUTING.md](CONTRIBUTING.md).
