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
];
