# Config folder

**Keep outside of webroot.**

## config.json

General configuration.

## users.json

List of usernames associated with their hashed password, and authorities.

The client sends `sha256(password)`; the server stores `password_hash(sha256(password))` (bcrypt). Generate a hash with:

```sh
php -r 'echo password_hash(hash("sha256", "<password>"), PASSWORD_DEFAULT), PHP_EOL;'
```

## pyload.json

pyLoad overlay specific configuration. Requires a recent pyload-ng with API keys support (e.g. 0.5.0b3.dev102): its API no longer accepts logging in with a username and password.

- `url`: pyLoad base URL.
- `apiKey`: pyLoad API key (`pl_…`), sent in the `X-API-Key` header. Create it in pyLoad's web interface as an admin: *Settings* → *Users* → user menu → *Manage API Keys*. The key's user needs the *Add*, *Delete*, *Status*, *List*, *Modify* and *Settings* permissions (restarting pyLoad requires an admin user).
