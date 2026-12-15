# Mail Log for Laravel

[![Total Downloads](https://img.shields.io/packagist/dt/gearbox-solutions/mail-log)](https://packagist.org/packages/gearbox-solutions/mail-log)
[![Latest Stable Version](https://img.shields.io/packagist/v/gearbox-solutions/mail-log)](https://packagist.org/packages/gearbox-solutions/mail-log)
[![License](https://img.shields.io/packagist/l/gearbox-solutions/mail-log)](https://github.com/gearbox-solutions/mail-log/blob/2.x/LICENSE)

This is a package built for [Laravel](https://laravel.com/) to log all emails sent from your application.

Mail Log provides a user interface to view all emails which have been sent. The default location is `https://yourapp.com/mail-log`, but can be changed.

The Mail Log UI and routes are separate from the rest of your app. The assets are all precompiled and frontend-agnostic! It should work fine no matter if you're using Blade, Inertia, React, Vue, or any other frontend.

[![An example list view of sent email in the Mail Log package](./docs/images/mail-log-index.webp)](./docs/images/mail-log-index.webp?raw=true)

[![An example list view of sent email in the Mail Log package](./docs/images/mail-log-detail.webp)](./docs/images/mail-log-detail.webp?raw=true)

## Support

This package is built and maintained by [Gearbox Solutions](https://gearboxgo.com/). We build fantastic web apps with
technologies like Laravel, Vue, React, and Node. If you would like assistance building your own web app, either using
this package or other projects, please [contact us](https://gearboxgo.com/) for a free introductory consultation to
discuss your project.

## Installation

Install using composer:

```bash
composer require gearbox-solutions/mail-log
```

Publish and run the migrations to add the mail-logs table:

```bash
php artisan vendor:publish --tag="mail-log-migrations"
php artisan migrate
```

You can publish the config file with:

```bash
php artisan vendor:publish --tag="mail-log-config"
```

## Usage

### Web

Visit the `/mail-log` route to view the emails.

### Commands

Delete all mail logs

```bash
php artisan mail-log:delete-all
```

Delete mail logs older than a certain number of days

```bash
php artisan mail-log:delete-old {days}
```

Skip confirmation prompt by adding the `--yes` flag

```bash
php artisan mail-log:delete-old {days} --yes
```

## Configuration

### Dashboard authorization

All messages are visible at the `/mail-log` url. Access is controlled by the `viewMailLog` [authorization gate](https://laravel.com/docs/authorization#gates). By default, the Mail Log is **only accessible in the `local` environment**. Every other environment returns a `403` until you define your own gate.

To grant access in other environments, define the `viewMailLog` gate in the `boot` method of your `App\Providers\AppServiceProvider`:

```php
use App\Models\User;
use Illuminate\Support\Facades\Gate;

public function boot(): void
{
    Gate::define('viewMailLog', function (?User $user = null) {
        return in_array($user?->email, [
            'admin@example.com',
        ]);
    });
}
```

The gate receives the currently authenticated user, or `null` for guests. Your definition replaces the package's default, so if you still want open access locally, include `app()->environment('local')` in your check.

### Middleware

The Mail Log routes use the `web` middleware group by default, so the session and authenticated user are available to the gate. You can add more middleware, such as `auth`, which redirects guests to your login page, by changing the `middleware` array in the published `config/mail-log.php` file:

```php
'middleware' => ['web', 'auth'],
```

The package's authorization middleware is always applied after the middleware listed here.

> **Upgrading:** Earlier versions defaulted to the `AuthenticateSession` middleware. That middleware doesn't require a logged-in user, so the Mail Log wasn't protected. If you published the config file, update `middleware` to `['web']` (or similar), and define the `viewMailLog` gate for any environment other than `local`.

### Database

By default, this package stores all emails sent by your server in the `mail-logs` table of the default database. You can change the database connection used by adjusting the `database` attribute in the published `config/mail-log.php`

### Mail Trap

The mail trap stops outgoing email from reaching real recipients, such as your clients, in non-production environments. Trapped email is still logged, so you can see exactly what would have been sent in the Mail Log UI. Use the "Trapped only" filter to list it.

**By default, the trap is enabled in every environment except `production` and `testing`.** When it is enabled, every recipient is trapped unless it matches the allowlist, so with no configuration at all, nothing is sent.

| Env variable | Default | Description |
| --- | --- | --- |
| `MAIL_LOG_TRAP_ENABLED` | `true` unless `APP_ENV` is `production` or `testing` | Turn the trap on or off, overriding the environment default |
| `MAIL_LOG_TRAP_ALLOWLIST` | _(empty)_ | Comma-separated recipients that may receive mail |
| `MAIL_LOG_TRAP_DENYLIST` | _(empty)_ | Comma-separated recipients that are always trapped, even if allowlisted |
| `MAIL_LOG_TRAP_REDIRECT_TO` | _(empty)_ | Send trapped mail to this address instead of dropping it |
| `MAIL_LOG_TRAP_SUBJECT_PREFIX` | `true` | Add `[TRAPPED: ...]` to the subject of redirected mail |

List entries can be an exact address (`dev@example.com`), a domain (`example.com` or `@example.com`), or a wildcard (`*@*.example.com`, `qa+*@example.com`). Matching is case-insensitive. A bare domain does not include its subdomains.

```dotenv
MAIL_LOG_TRAP_ALLOWLIST=gearboxgo.com,qa@client.com
MAIL_LOG_TRAP_DENYLIST=ceo@gearboxgo.com
```

How each message is handled:

- To, CC and BCC recipients are checked individually. Trapped recipients are removed and the rest still receive the message.
- If every recipient is trapped, the message is not sent and is logged with the status `trapped`.
- If `MAIL_LOG_TRAP_REDIRECT_TO` is set, trapped recipients are replaced with that address. The message gets an `X-Mail-Log-Original-Recipients` header listing who was trapped, and a subject prefix unless that is disabled.
- The log always records the original recipients. Partially trapped and redirected mail is tagged in the UI.

To turn the trap off on your local machine, add `MAIL_LOG_TRAP_ENABLED=false` to your `.env`.

## Upgrading

### To 0.1.0

- **The mail trap is enabled by default outside of `production` and `testing`.** After upgrading, local and staging environments stop sending email until you configure `MAIL_LOG_TRAP_ALLOWLIST` or set `MAIL_LOG_TRAP_ENABLED=false`. See [Mail Trap](#mail-trap).
- A new migration adds the `trapped_recipients` and `trap_redirected_to` columns. Publish and run it:

  ```bash
  php artisan vendor:publish --tag="mail-log-migrations"
  php artisan migrate
  ```

- If you published `config/mail-log.php` before, you can republish it or copy the new `trap` section. Without it, the package defaults (driven by the env variables above) still apply.

## Development

This package is built using the following stack:

- [Inertia.js](https://inertiajs.com/)
- [Vue](https://vuejs.org/)
- [PrimeVue](https://primevue.org/)
- [TailwindCSS](https://tailwindcss.com/)
- [Orchestra Testbench](https://packages.tools/testbench)

Developing this package is done using two local servers. The first is the Testbench Laravel server which is used to serve the app. The second is Vite, which builds the front-end assets.

Run the development Laravel server using

```bash
composer run serve
```

Run the Vite server using

```bash
npm run dev
```

Visit http://localhost:8000/mail-log to view the test emails.

## Building for distribution

Front-end assets are compiled using Vite. The final output is in the `dist` directory. Assets built to this directory are served by laravel through a configuration in the `web.php` routes file.

To compile the assets for distribution, run:

```bash
npm run build
```

Commit these files to version control after running the build command.

Laravel controllers and other php files are delivered as is, and do not need any special processing.

## Testing

Test are handled by Orchestra Testbench. You can run tests with the command:

```bash
composer test
```

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
