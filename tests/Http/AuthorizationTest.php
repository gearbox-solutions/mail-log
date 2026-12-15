<?php

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->withoutVite();
});

it('denies access outside the local environment by default', function () {
    $this->get('/mail-log')->assertForbidden();
});

it('denies authenticated users outside the local environment by default', function () {
    $user = new User;
    $user->id = 1;

    $this->actingAs($user)->get('/mail-log')->assertForbidden();
});

it('allows access in the local environment by default', function () {
    $this->app['env'] = 'local';

    $this->get('/mail-log')->assertOk();
});

it('allows access when the application defines a permissive gate', function () {
    Gate::define('viewMailLog', fn ($user = null) => true);

    $this->get('/mail-log')->assertOk();
});

it('passes the authenticated user to the gate', function () {
    Gate::define('viewMailLog', fn ($user = null) => $user?->email === 'admin@example.com');

    $admin = new User;
    $admin->id = 1;
    $admin->email = 'admin@example.com';

    $other = new User;
    $other->id = 2;
    $other->email = 'someone@example.com';

    $this->actingAs($other)->get('/mail-log')->assertForbidden();
    $this->actingAs($admin)->get('/mail-log')->assertOk();
});

it('protects the mail detail route', function () {
    $this->get('/mail-log/1')->assertForbidden();
});
