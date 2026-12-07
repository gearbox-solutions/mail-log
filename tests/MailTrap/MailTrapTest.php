<?php

use GearboxSolutions\MailLog\Listeners\LogOutgoingMailListener;
use GearboxSolutions\MailLog\MailTrap;
use GearboxSolutions\MailLog\Models\MailLog;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

function trapEmail(array $to = ['client@acme.com'], array $cc = [], array $bcc = []): Email
{
    $email = (new Email)
        ->from('app@example.com')
        ->to(...$to)
        ->subject('Hello')
        ->text('Body');

    if ($cc !== []) {
        $email->cc(...$cc);
    }
    if ($bcc !== []) {
        $email->bcc(...$bcc);
    }

    $email->getHeaders()->addHeader('Message-ID', uniqid().'@example.com');

    return $email;
}

function addresses(array $addresses): array
{
    return array_map(fn (Address $a) => $a->getAddress(), $addresses);
}

function configureTrap(array $overrides = []): void
{
    config()->set('mail-log.trap', array_merge([
        'enabled' => true,
        'allowlist' => [],
        'denylist' => [],
        'redirect_to' => null,
        'subject_prefix' => true,
    ], $overrides));
}

describe('matching', function () {
    it('traps nothing when disabled', function () {
        $trap = new MailTrap(enabled: false);

        expect($trap->shouldTrap('client@acme.com'))->toBeFalse();
    });

    it('traps everything when enabled with an empty allowlist', function () {
        $trap = new MailTrap(enabled: true);

        expect($trap->shouldTrap('client@acme.com'))->toBeTrue()
            ->and($trap->shouldTrap('dev@gearboxgo.com'))->toBeTrue();
    });

    it('matches exact addresses, bare domains, @domains and wildcards case-insensitively', function (string $pattern, string $address, bool $allowed) {
        $trap = new MailTrap(enabled: true, allowlist: [$pattern]);

        expect($trap->shouldTrap($address))->toBe(! $allowed);
    })->with([
        'exact' => ['dev@gearboxgo.com', 'dev@gearboxgo.com', true],
        'exact case' => ['Dev@GearboxGo.com', 'dev@gearboxgo.com', true],
        'exact other' => ['dev@gearboxgo.com', 'other@gearboxgo.com', false],
        'bare domain' => ['gearboxgo.com', 'anyone@GEARBOXGO.com', true],
        'bare domain no subdomain' => ['gearboxgo.com', 'anyone@mail.gearboxgo.com', false],
        'at domain' => ['@gearboxgo.com', 'anyone@gearboxgo.com', true],
        'wildcard local' => ['qa+*@gearboxgo.com', 'qa+123@gearboxgo.com', true],
        'wildcard subdomain' => ['*@*.gearboxgo.com', 'a@mail.gearboxgo.com', true],
        'wildcard domain only' => ['*.gearboxgo.com', 'a@mail.gearboxgo.com', true],
        'lookalike domain' => ['gearboxgo.com', 'a@notgearboxgo.com', false],
    ]);

    it('lets the denylist win over the allowlist', function () {
        $trap = new MailTrap(enabled: true, allowlist: ['gearboxgo.com'], denylist: ['ceo@gearboxgo.com']);

        expect($trap->shouldTrap('dev@gearboxgo.com'))->toBeFalse()
            ->and($trap->shouldTrap('CEO@gearboxgo.com'))->toBeTrue();
    });

    it('accepts comma-separated strings and ignores blank entries', function () {
        $trap = new MailTrap(enabled: true, allowlist: ' gearboxgo.com, ,dev@example.com ');

        expect($trap->shouldTrap('a@gearboxgo.com'))->toBeFalse()
            ->and($trap->shouldTrap('dev@example.com'))->toBeFalse()
            ->and($trap->shouldTrap('client@acme.com'))->toBeTrue();
    });

    it('never traps the redirect address', function () {
        $trap = new MailTrap(enabled: true, redirectTo: 'qa@gearboxgo.com');

        expect($trap->shouldTrap('QA@gearboxgo.com'))->toBeFalse();
    });
});

describe('listener', function () {
    it('logs normally and does not cancel when the trap is disabled', function () {
        configureTrap(['enabled' => false]);
        $email = trapEmail();

        $result = (new LogOutgoingMailListener)->handle(new MessageSending($email));

        expect($result)->toBeNull()
            ->and(addresses($email->getTo()))->toBe(['client@acme.com']);
        $log = MailLog::sole();
        expect($log->status)->toBe('pending')
            ->and($log->trapped_recipients)->toBeNull();
    });

    it('cancels the send and logs it as trapped when every recipient is trapped', function () {
        configureTrap();
        $email = trapEmail(['client@acme.com'], ['other@acme.com']);

        $result = (new LogOutgoingMailListener)->handle(new MessageSending($email));

        expect($result)->toBeFalse();
        $log = MailLog::sole();
        expect($log->status)->toBe('trapped')
            ->and($log->to_email)->toBe('client@acme.com')
            ->and($log->trapped_recipients)->toBe(['client@acme.com', 'other@acme.com'])
            ->and($log->trap_redirected_to)->toBeNull();
    });

    it('strips trapped recipients and sends to the rest', function () {
        configureTrap(['allowlist' => ['gearboxgo.com']]);
        $email = trapEmail(['dev@gearboxgo.com', 'client@acme.com'], ['boss@acme.com'], ['audit@gearboxgo.com']);

        $result = (new LogOutgoingMailListener)->handle(new MessageSending($email));

        expect($result)->toBeNull()
            ->and(addresses($email->getTo()))->toBe(['dev@gearboxgo.com'])
            ->and($email->getCc())->toBe([])
            ->and($email->getHeaders()->has('Cc'))->toBeFalse()
            ->and(addresses($email->getBcc()))->toBe(['audit@gearboxgo.com'])
            ->and($email->getSubject())->toBe('Hello');

        $log = MailLog::sole();
        expect($log->status)->toBe('pending')
            ->and($log->to_email)->toBe('dev@gearboxgo.com, client@acme.com')
            ->and($log->trapped_recipients)->toBe(['client@acme.com', 'boss@acme.com']);
    });

    it('does not cancel when only CC or BCC recipients remain', function () {
        configureTrap(['allowlist' => ['gearboxgo.com']]);
        $email = trapEmail(['client@acme.com'], ['dev@gearboxgo.com']);

        $result = (new LogOutgoingMailListener)->handle(new MessageSending($email));

        expect($result)->toBeNull()
            ->and($email->getHeaders()->has('To'))->toBeFalse()
            ->and(addresses($email->getCc()))->toBe(['dev@gearboxgo.com']);
    });

    it('redirects trapped recipients with a header and subject prefix', function () {
        configureTrap(['allowlist' => ['gearboxgo.com'], 'redirect_to' => 'qa@gearboxgo.com']);
        $email = trapEmail(['client@acme.com', 'dev@gearboxgo.com'], ['boss@acme.com']);

        $result = (new LogOutgoingMailListener)->handle(new MessageSending($email));

        expect($result)->toBeNull()
            ->and(addresses($email->getTo()))->toBe(['dev@gearboxgo.com', 'qa@gearboxgo.com'])
            ->and($email->getCc())->toBe([])
            ->and($email->getSubject())->toBe('[TRAPPED: client@acme.com, boss@acme.com] Hello')
            ->and($email->getHeaders()->get(MailTrap::ORIGINAL_RECIPIENTS_HEADER)->getBodyAsString())
            ->toBe('To: client@acme.com; Cc: boss@acme.com');

        $log = MailLog::sole();
        expect($log->status)->toBe('pending')
            ->and($log->subject)->toBe('Hello')
            ->and($log->trapped_recipients)->toBe(['client@acme.com', 'boss@acme.com'])
            ->and($log->trap_redirected_to)->toBe('qa@gearboxgo.com');
    });

    it('does not duplicate the redirect address or add the prefix when disabled', function () {
        configureTrap(['redirect_to' => 'qa@gearboxgo.com', 'subject_prefix' => false]);
        $email = trapEmail(['client@acme.com'], ['qa@gearboxgo.com']);

        (new LogOutgoingMailListener)->handle(new MessageSending($email));

        expect($email->getTo())->toBe([])
            ->and(addresses($email->getCc()))->toBe(['qa@gearboxgo.com'])
            ->and($email->getSubject())->toBe('Hello');
    });
});

describe('sending through the mailer', function () {
    beforeEach(function () {
        config()->set('mail.default', 'array');
    });

    function sentMessages()
    {
        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
    }

    it('does not deliver fully trapped mail and marks it trapped', function () {
        configureTrap();

        Mail::raw('Body', fn ($m) => $m->to('client@acme.com')->subject('Hi'));

        expect(sentMessages())->toHaveCount(0)
            ->and(MailLog::sole()->status)->toBe('trapped');
    });

    it('delivers only to allowed recipients and marks it sent', function () {
        configureTrap(['allowlist' => ['gearboxgo.com']]);

        Mail::raw('Body', fn ($m) => $m->to(['dev@gearboxgo.com', 'client@acme.com'])->subject('Hi'));

        $sent = sentMessages();
        expect($sent)->toHaveCount(1)
            ->and(addresses($sent->first()->getEnvelope()->getRecipients()))->toBe(['dev@gearboxgo.com']);

        $log = MailLog::sole();
        expect($log->status)->toBe('sent')
            ->and($log->trapped_recipients)->toBe(['client@acme.com']);
    });

    it('delivers redirected mail to the redirect address only', function () {
        configureTrap(['redirect_to' => 'qa@gearboxgo.com']);

        Mail::raw('Body', fn ($m) => $m->to('client@acme.com')->bcc('other@acme.com')->subject('Hi'));

        $sent = sentMessages();
        expect($sent)->toHaveCount(1)
            ->and(addresses($sent->first()->getEnvelope()->getRecipients()))->toBe(['qa@gearboxgo.com'])
            ->and(MailLog::sole()->status)->toBe('sent');
    });
});

describe('config defaults', function () {
    function loadTrapConfig(array $env): array
    {
        $keys = ['APP_ENV', 'MAIL_LOG_TRAP_ENABLED', 'MAIL_LOG_TRAP_ALLOWLIST', 'MAIL_LOG_TRAP_DENYLIST'];
        $backup = [];
        foreach ($keys as $key) {
            $backup[$key] = [$_SERVER[$key] ?? null, $_ENV[$key] ?? null, getenv($key)];
            unset($_SERVER[$key], $_ENV[$key]);
            putenv($key);
        }
        foreach ($env as $key => $value) {
            $_SERVER[$key] = $_ENV[$key] = $value;
            putenv("$key=$value");
        }

        try {
            return (require __DIR__.'/../../config/mail-log.php')['trap'];
        } finally {
            foreach ($backup as $key => [$server, $envValue, $getenv]) {
                unset($_SERVER[$key], $_ENV[$key]);
                putenv($key);
                if ($server !== null) {
                    $_SERVER[$key] = $server;
                }
                if ($envValue !== null) {
                    $_ENV[$key] = $envValue;
                }
                if ($getenv !== false) {
                    putenv("$key=$getenv");
                }
            }
        }
    }

    it('enables the trap based on APP_ENV', function (?string $appEnv, bool $expected) {
        $env = $appEnv === null ? [] : ['APP_ENV' => $appEnv];

        expect(loadTrapConfig($env)['enabled'])->toBe($expected);
    })->with([
        'production' => ['production', false],
        'testing' => ['testing', false],
        'missing' => [null, false],
        'local' => ['local', true],
        'staging' => ['staging', true],
    ]);

    it('lets MAIL_LOG_TRAP_ENABLED override the environment default', function () {
        expect(loadTrapConfig(['APP_ENV' => 'local', 'MAIL_LOG_TRAP_ENABLED' => 'false'])['enabled'])->toBeFalse()
            ->and(loadTrapConfig(['APP_ENV' => 'production', 'MAIL_LOG_TRAP_ENABLED' => 'true'])['enabled'])->toBeTrue();
    });

    it('parses comma-separated lists', function () {
        $config = loadTrapConfig([
            'MAIL_LOG_TRAP_ALLOWLIST' => ' gearboxgo.com, ,dev@example.com',
            'MAIL_LOG_TRAP_DENYLIST' => '',
        ]);

        expect($config['allowlist'])->toBe(['gearboxgo.com', 'dev@example.com'])
            ->and($config['denylist'])->toBe([]);
    });
});
