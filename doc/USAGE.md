# Usage

## What is written

Each mail is two files with the same id, newest ids sort last:

| File | Content |
|---|---|
| `<id>.eml` | Trace headers, then the message exactly as it would have been sent, attachments included. |
| `<id>.json` | Subject, From, To, Cc, Bcc, Reply-To, envelope sender and recipients, relayed and held recipients, relay error, attachments (name, type, size), text and HTML part, size, SHA-256 of the `.eml`. |

Trace headers at the top of the `.eml`:

```
X-Exp-File-Mailer: kept 20261214-100254-396127-90cc368e at 2026-12-14T10:02:54+00:00
X-Exp-Envelope-From: notifications@example.com
X-Exp-Envelope-To: tester@example.com,
 lead@example.com,
 hidden-qa@example.com
X-Exp-Bcc: hidden-qa@example.com
```

## Console

| Command | What it does |
|---|---|
| `exp:file-mailer:list [--limit=20] [--format=json]` | The kept mail, newest first. |
| `exp:file-mailer:show [id\|latest] [--raw] [--html] [--file]` | One mail: recipients, attachments, body; `--raw` prints the `.eml`. |
| `exp:file-mailer:purge [--older-than=D] [--keep=N] [--id=ID] [--all] [--dry-run]` | Without options: the configured retention. |
| `exp:file-mailer:send-test to... [--cc] [--bcc] [--attach] [--subject] [--from] [--dsn]` | A test mail through `MAILER_DSN` or `--dsn`. |

Every reading command takes `--path` to look at another directory.

## Allow list and relay

```dotenv
MAILER_DSN="file://default?allow=example.org,qa@example.net&relay=env:MAILER_RELAY_DSN"
MAILER_RELAY_DSN="smtp://user:secret@smtp.example.org:587"
```

- `qa@example.net` matches that address only; `example.org` matches the domain and its subdomains.
- The relay receives the original message with an envelope that holds only the allowed recipients. A Cc or
  Bcc outside the list stays in the headers but is never delivered.
- The message is kept either way; the sidecar lists `relayed_to` and `held`. If the relay fails, the mail is
  still kept, the sidecar records `relay_error` and the send reports the error. With Symfony Messenger
  installed the error is an `UnrecoverableMessageHandlingException`, so a mail sent through an async
  transport is not retried: a retry would keep a second copy and relay it again. The failed message goes to
  the failure transport, if one is configured.
- A relay of `file://` is refused (no loops).

## Viewer

`/_file-mailer/` (on Exponential Platform: `/admin/_file-mailer/`). Read only: list, one mail with its
recipients and attachments, the HTML part in a sandboxed frame (no scripts, no remote loads but images),
the text part, and the `.eml` download. Access (`exp_file_mailer.viewer`):

- `environments: [dev]` opens it to everyone in those kernel environments;
- `roles: [ROLE_ADMIN]` and/or `policy: setup/administrate` open it to those users otherwise;
- anonymous visitors are sent to the login form, other users get 403, `enabled: false` gives 404.

Responses are `no-store`, `noindex` and carry a Content-Security-Policy.

## Pitfalls

- `%kernel.project_dir%` in `MAILER_DSN` is replaced by the bundle; other container parameters are not.
- URL-encode a relay DSN written inline (`relay=smtp%3A%2F%2Fhost%3A25`), or use `env:`.
- Messenger: with `framework.messenger.routing` sending `SendEmailMessage` to an async transport, mail is
  kept when the worker runs, not during the request.
- Run the console as the web server user, or the web server cannot write into a directory the console created.
