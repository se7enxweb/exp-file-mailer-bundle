# Security

Report vulnerabilities privately to security@se7enx.com, or through a private security advisory on
https://github.com/se7enxweb/exp-file-mailer-bundle. Please do not open a public issue.

Notes for operators:

- Kept mail contains everything the site sends, including password reset links. Keep the mail directory
  outside the web root (the default `var/mail` is) and keep the viewer restricted to administrators.
- The viewer is read only, answers with `Cache-Control: no-store`, and shows the HTML part in a sandboxed
  frame with a Content-Security-Policy that blocks scripts.
- Never enable the transport in production.
