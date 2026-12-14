# Install

1. Require the package in the dev or staging site:

   ```bash
   composer require se7enxweb/exp-file-mailer-bundle
   ```

2. Register the bundle (Symfony Flex does this for you) in `config/bundles.php`:

   ```php
   Se7enxweb\ExpFileMailerBundle\ExpFileMailerBundle::class => ['all' => true],
   ```

3. Switch the mailer in `.env.local` of that site only:

   ```dotenv
   MAILER_DSN="file://default?path=%kernel.project_dir%/var/mail&max_days=14"
   ```

   The directory is created on the first mail (mode 2775). The web server user and the console user must
   both be able to write it; run the console as the web server user, or put both in one group.

4. Optional: `config/packages/exp_file_mailer.yaml` for defaults, the allow list, the relay and the viewer
   (see README.md), and `config/routes/exp_file_mailer.yaml` for the viewer:

   ```yaml
   exp_file_mailer:
       resource: '@ExpFileMailerBundle/Resources/config/routes.xml'
       prefix: /_file-mailer
   ```

5. Clear the cache: `bin/console cache:clear`.

6. Check: `bin/console exp:file-mailer:send-test you@example.com` then `bin/console exp:file-mailer:list`.

## Production

Do not enable the transport in production: leave `MAILER_DSN` of production on its real transport. The
viewer is off for everyone outside the configured environments unless you give a role or a policy.

## Retention by timer

`max_files` and `max_days` are applied on every send. A site that sends rarely can purge on a timer as well:

```ini
# /etc/systemd/system/site-mail-purge.service
[Service]
Type=oneshot
User=www-data
WorkingDirectory=/var/www/site
ExecStart=/usr/bin/php bin/console exp:file-mailer:purge
```
