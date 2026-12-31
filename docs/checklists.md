# Checklists

## Security

Before pushing:

- [ ] `git status` does not list `.env`
- [ ] `git grep -nE "github_pat_|ghp_" -- ":!docs"` finds nothing
- [ ] `.env.example` contains no real values

Before exposing the app through a tunnel or server:

- [ ] `APP_DEBUG=false`, so errors do not show code or settings
- [ ] `APP_ENV=production` and `SESSION_SECURE_COOKIE=true` when served over HTTPS
- [ ] The GitHub token covers one repository, is read-only and has an expiry date
- [ ] The webhook secret is long and random, and a request with a wrong signature gets 401
- [ ] The MySQL user can access only the DevSync databases
- [ ] `composer audit` and `npm audit` report nothing

If a token was ever committed, revoke it on GitHub. Deleting the commit is not enough.

## Clean clone

Proves that the README is complete. Use a new folder and an empty database.

- [ ] Clone the repository and follow only the README
- [ ] `php artisan test` passes
- [ ] Logging in with an account from `php artisan user:create` works
- [ ] `php artisan db:seed` shows data labelled as demo data
- [ ] Connecting a real repository shows the same number of open and closed issues as GitHub
- [ ] Opening an issue on GitHub appears in DevSync within seconds
- [ ] With the tunnel stopped, close an issue, then run `php artisan github:reconcile`: the change appears
- [ ] With a wrong token, a sync fails with a clear message, and Retry works after fixing the token
