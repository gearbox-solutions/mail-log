<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Middleware
    |--------------------------------------------------------------------------
    |
    | These middleware will be assigned to every Mail Log route, in addition
    | to the package's own authorization middleware. The "web" group is
    | needed so the session and the authenticated user are available.
    |
    | Access is controlled by the "viewMailLog" gate. By default it only
    | allows access in the "local" environment. Define your own
    | "viewMailLog" gate to control access in other environments.
    |
    */
    'middleware' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Database
    |--------------------------------------------------------------------------
    |
    | Configure the database connection to use for storing mail log records
    | If this is null, it uses your default database connection
    |
    */
    'database' => null,

    /*
    |--------------------------------------------------------------------------
    | Mail Trap
    |--------------------------------------------------------------------------
    |
    | The mail trap stops outgoing email from reaching real recipients, such
    | as your clients, while you develop or test. It checks every To, CC and
    | BCC recipient of each message:
    |
    | - Trapped recipients are removed and the rest still get the message.
    | - If every recipient is trapped, the message is not sent at all and is
    |   logged with the status "trapped".
    |
    | Trapped mail is still logged, so you can see exactly what would have
    | been sent in the Mail Log.
    |
    */
    'trap' => [
        // Turn the trap on or off. By default it is on in every environment
        // except "production" and "testing". Set MAIL_LOG_TRAP_ENABLED to
        // override this, e.g. MAIL_LOG_TRAP_ENABLED=false on your machine.
        'enabled' => env('MAIL_LOG_TRAP_ENABLED', ! in_array(env('APP_ENV', 'production'), ['production', 'testing'], true)),

        // Recipients that may still receive mail while the trap is on. Every
        // other recipient is trapped, so an empty allowlist traps everything.
        // Entries may be an exact address (dev@example.com), a domain
        // (example.com or @example.com), or a wildcard (*@*.example.com).
        // Matching is case-insensitive. The env value is comma-separated.
        'allowlist' => array_values(array_filter(array_map('trim', explode(',', (string) env('MAIL_LOG_TRAP_ALLOWLIST', ''))))),

        // Recipients that are always trapped, even if they match the
        // allowlist. Uses the same formats as the allowlist.
        'denylist' => array_values(array_filter(array_map('trim', explode(',', (string) env('MAIL_LOG_TRAP_DENYLIST', ''))))),

        // When set, trapped recipients are replaced with this address instead
        // of being dropped. The message gets an X-Mail-Log-Original-Recipients
        // header listing who was trapped. This address is never trapped.
        'redirect_to' => env('MAIL_LOG_TRAP_REDIRECT_TO'),

        // Add "[TRAPPED: ...]" with the trapped addresses to the start of the
        // subject of redirected mail. Has no effect without redirect_to.
        'subject_prefix' => env('MAIL_LOG_TRAP_SUBJECT_PREFIX', true),
    ],
];
