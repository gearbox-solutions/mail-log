<?php

use GearboxSolutions\MailLog\Models\MailLog;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config()->set('mail-log.middleware', []);
    $this->withoutVite();
    Gate::define('viewMailLog', fn ($user = null) => true);
});

it('filters the index to trapped and partially trapped mail', function () {
    MailLog::factory()->create(['status' => 'sent', 'trapped_recipients' => null]);
    $trapped = MailLog::factory()->trapped()->create();
    $redirected = MailLog::factory()->redirected()->create();

    $this->get(route('mail.index', ['trapped' => 1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Mail/MailIndex', false)
            ->has('paginatedMail.data', 2)
            ->where('paginatedMail.data', fn ($data) => collect($data)->pluck('id')->sort()->values()->all()
                === collect([$trapped->id, $redirected->id])->sort()->values()->all())
        );

    $this->get(route('mail.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('paginatedMail.data', 3));
});
