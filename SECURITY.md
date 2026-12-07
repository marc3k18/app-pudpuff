# Security policy

## Reporting a vulnerability

Please do **not** open a public issue for a security problem. Use GitHub's private vulnerability reporting instead:
on the repository page, go to **Security**, then **Report a vulnerability**.

You should get an answer within a week. Only the latest version is supported.

## Design notes

- Secrets (database password, VAPID private key) live outside the repository and the web root, in
  `/etc/pudpuff/pudpuff.env`. The repository only holds an empty template (`deploy/pudpuff.env.example`).
- The database account used by the app only has `SELECT, INSERT, UPDATE, DELETE`.
- Passwords are hashed with Argon2id. Passkeys (WebAuthn) are supported. Password sign-in is rate limited per
  client and globally.
- Every state changing request must come from the app's own origin, with a `SameSite=Strict` session cookie.
- A strict Content Security Policy forbids inline scripts and styles.
