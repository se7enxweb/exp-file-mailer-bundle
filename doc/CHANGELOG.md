# Changelog

## Unreleased

- Updated: a relay that fails after the mail was kept is reported as an `UnrecoverableMessageHandlingException` when Symfony Messenger is installed (a `RuntimeException` otherwise, as before). With async Messenger routing the old plain `RuntimeException` was retried, and every retry kept another `.eml` copy and relayed the mail once more. A synchronous send still reports the error.
- Added: `tests/run.php` checks that a failing relay keeps the mail once, reports the error and is not retried by Messenger.

## 1.0.0

- Added: `file://` transport factory for Symfony Mailer; every message is kept as a complete `.eml` file with a JSON sidecar.
- Added: trace headers `X-Exp-Envelope-From`, `X-Exp-Envelope-To`, `X-Exp-Bcc` and `X-Exp-Relayed-To`, so Bcc and the envelope are recorded.
- Added: allow list (`allow`) with pass-through to a real transport (`relay`, a URL encoded DSN or `env:VARIABLE`), limited to the allowed recipients.
- Added: retention by count (`max_files`) and age (`max_days`), in the DSN or the bundle configuration.
- Added: console commands `exp:file-mailer:list`, `exp:file-mailer:show`, `exp:file-mailer:purge` and `exp:file-mailer:send-test` (`--dsn` sends without touching `MAILER_DSN`).
- Added: read-only mail viewer (list, one mail, sandboxed HTML part, `.eml` download), restricted by environment, Symfony role or Exponential Platform policy; legacy aware on legacy bridge sites.
- Added: plain PHP test runner `tests/run.php`.
