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

pyLoad overlay specific configuration.
