# DevSync

DevSync keeps a local copy of one GitHub repository's issues up to date. It receives signed GitHub webhooks, processes them in a background queue, and runs a scheduled full sync to repair anything the webhooks missed. A small dashboard shows the issues, every sync and every error.

![Dashboard with demo data](docs/dashboard-demo.png)

*The screenshot shows the built-in demo data, not a real repository.*

## The problem

Webhooks are fast but not reliable. They can arrive twice, arrive in the wrong order, or not arrive at all, and GitHub does not resend failed deliveries automatically. Anyone can also send a request to a public webhook URL. DevSync is a small, complete example of handling all of that.

## How it works

```mermaid
flowchart LR
    GH[GitHub] -- webhook --> V[Verify signature]
    V --> D[Save delivery and job]
    D --> Q[(Database queue)]
    B[Sync button] --> R[Save sync run and job]
    S[Scheduler, every 15 min] --> R
    R --> Q
    Q --> W[Queue worker]
    W -- reads all pages --> API[GitHub REST API]
    W --> A[ApplyIssue]
    A --> DB[(MySQL)]
```

| Situation | What DevSync does |
| --- | --- |
| Forged webhook | Checks the HMAC SHA-256 signature of the raw body and answers 401 |
| Same webhook twice | A unique index on GitHub's delivery ID lets only the first one in |
| Webhooks in the wrong order | Ignores data older than what is already stored |
| Missed webhook | The scheduled sync compares every issue and repairs the difference |
| Two syncs at once | A unique index allows one active sync per repository |
| Crash between saving and queueing | Impossible: the event and its job are saved in one transaction |
| Sync fails halfway | Issues it did not reach are left alone, not marked as removed |

All writes to issues go through one class, [`ApplyIssue`](app/Actions/ApplyIssue.php), so webhooks and syncs follow the same rules.

## Tech stack

PHP 8.4+ (developed on 8.5), Laravel 13, MySQL 8.4, Blade, Tailwind CSS 4, Alpine.js, PHPUnit.

## Setup

You need PHP 8.4 or newer with `pdo_mysql`, Composer, Node.js 22 and MySQL 8.

1. Create two databases and a user that can access only these two:

   ```sql
   CREATE DATABASE devsync;
   CREATE DATABASE devsync_test;
   CREATE USER 'devsync'@'localhost' IDENTIFIED BY 'choose-a-password';
   GRANT ALL ON devsync.* TO 'devsync'@'localhost';
   GRANT ALL ON devsync_test.* TO 'devsync'@'localhost';
   ```

2. Install the project:

   ```bash
   composer install
   npm ci
   npm run build
   cp .env.example .env
   php artisan key:generate
   ```

3. Set `DB_PORT` and `DB_PASSWORD` in `.env`. The example uses port 3307; the MySQL default is 3306.

4. Create the tables and your account. There is no public registration.

   ```bash
   php artisan migrate
   php artisan user:create
   ```

5. Start these three commands, each in its own terminal:

   ```bash
   php artisan serve
   php artisan queue:work
   php artisan schedule:work
   ```

Open <http://localhost:8000>. To look around without GitHub, run `php artisan db:seed`. It adds demo data, which every page labels as demo data.

`queue:work` keeps the old code in memory. Restart it after changing PHP files.

## Connecting GitHub

| Variable | Purpose |
| --- | --- |
| `DEVSYNC_GITHUB_REPOSITORY` | The repository to track, as `owner/name`. Use one you own. |
| `DEVSYNC_GITHUB_TOKEN` | Fine-grained token for that repository only, with **Issues: Read-only**. Optional for public repositories. |
| `DEVSYNC_GITHUB_WEBHOOK_SECRET` | A long random string, for example from `php -r "echo bin2hex(random_bytes(32));"` |

Set them in `.env`, then press **Connect** on the dashboard.

### Webhook

GitHub needs a public address. For local development, a tunnel such as `cloudflared tunnel --url http://localhost:8000` provides one. It makes the whole app reachable, including the login page, so stop it when you are done.

In the repository on GitHub, open **Settings → Webhooks → Add webhook**:

- **Payload URL:** `https://<tunnel-address>/webhooks/github`
- **Content type:** `application/json`
- **Secret:** the value of `DEVSYNC_GITHUB_WEBHOOK_SECRET`
- **Events:** only **Issues**

GitHub sends a `ping` first. It appears as "Ignored" on the Activity page if the repository is already connected.

## API examples

The request DevSync sends to GitHub for each page of issues:

```http
GET /repos/{owner}/{name}/issues?state=all&sort=created&direction=asc&per_page=100&page=1
Host: api.github.com
Accept: application/vnd.github+json
Authorization: Bearer <token>
```

Answers of the webhook endpoint, `POST /webhooks/github`:

| Status | Meaning |
| --- | --- |
| 202 | Stored and queued, or not relevant and ignored |
| 200 | This delivery was already received |
| 401 | Signature missing or wrong |
| 422 | Payload is not valid JSON or lacks required fields |
| 429 | Too many requests |
| 503 | No webhook secret is configured |

## Error handling

| Problem | Reaction |
| --- | --- |
| Timeout, connection error, 5xx | Up to 5 attempts, waiting 30 s, 2 min, 5 min and 15 min |
| 429, or 403 caused by the rate limit | Waits as long as GitHub asks, at most one hour, within the same 5 attempts |
| 401, 403, 404, renamed repository, malformed data | Fails at once, because trying again would not help |
| Unexpected error while processing a webhook | Up to 4 attempts, waiting 10 s, 1 min and 5 min |

Failed syncs and webhooks have a **Retry** button. The dashboard shows only fixed error texts. Response bodies and tokens are never saved.

## Tests

```bash
php artisan test
vendor/bin/pint --test
```

The tests use the `devsync_test` database, because the protection against duplicates depends on real MySQL unique indexes. All GitHub requests are faked, and a request without a fake fails the test. GitHub Actions runs the same commands on every push.

## Limitations

- One repository at a time, and issues only: no pull requests, comments or labels.
- Every account can see and do everything. There are no roles.
- A sync reads all issues every time and supports up to 5,000 entries, including pull requests.
- Without a token, GitHub's issue list can lag behind. In one test a change took about 8 seconds to appear, and with a login it appeared at once. A sync that starts too early misses such a change, and the next one picks it up.
- Issues deleted on GitHub are hidden, not erased from the database.
- Webhook deliveries and sync runs are kept forever.
- If an unexpected database error occurs, Laravel's own log can contain an issue title as part of the failed query.
- PHP on Windows cannot stop a job that runs too long. The HTTP timeouts limit the duration there.

## Use of AI

Most of this project, including the application code, tests and this README, was written by Claude, Anthropic's AI assistant, at my request and to my specification. I use it to study API integration, queues and webhook security.
