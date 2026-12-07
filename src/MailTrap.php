<?php

namespace GearboxSolutions\MailLog;

use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class MailTrap
{
    public const ORIGINAL_RECIPIENTS_HEADER = 'X-Mail-Log-Original-Recipients';

    /** @var array<int, string> */
    protected array $allowlist;

    /** @var array<int, string> */
    protected array $denylist;

    /**
     * @param  array<int, string>|string|null  $allowlist
     * @param  array<int, string>|string|null  $denylist
     */
    public function __construct(
        protected bool $enabled = false,
        array|string|null $allowlist = [],
        array|string|null $denylist = [],
        protected ?string $redirectTo = null,
        protected bool $subjectPrefix = true,
    ) {
        $this->allowlist = $this->normalizePatterns($allowlist);
        $this->denylist = $this->normalizePatterns($denylist);
        $this->redirectTo = $this->redirectTo !== null && trim($this->redirectTo) !== ''
            ? trim($this->redirectTo)
            : null;
    }

    public static function fromConfig(): self
    {
        return new self(
            enabled: (bool) config('mail-log.trap.enabled', false),
            allowlist: config('mail-log.trap.allowlist', []),
            denylist: config('mail-log.trap.denylist', []),
            redirectTo: config('mail-log.trap.redirect_to'),
            subjectPrefix: (bool) config('mail-log.trap.subject_prefix', true),
        );
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function redirectTo(): ?string
    {
        return $this->redirectTo;
    }

    /**
     * Determine whether a single recipient address should be trapped.
     */
    public function shouldTrap(string $address): bool
    {
        if (! $this->enabled) {
            return false;
        }

        $address = Str::lower(trim($address));

        if ($this->redirectTo !== null && $address === Str::lower($this->redirectTo)) {
            return false;
        }

        if ($this->matchesAny($address, $this->denylist)) {
            return true;
        }

        return ! $this->matchesAny($address, $this->allowlist);
    }

    /**
     * Remove trapped recipients from the message (and redirect them if configured).
     */
    public function apply(Email $message): TrapResult
    {
        if (! $this->enabled) {
            return new TrapResult;
        }

        $trapped = [];

        foreach (['To', 'Cc', 'Bcc'] as $field) {
            $getter = 'get'.$field;
            /** @var array<int, Address> $addresses */
            $addresses = $message->{$getter}();

            $kept = [];
            foreach ($addresses as $address) {
                if ($this->shouldTrap($address->getAddress())) {
                    $trapped[$field][] = $address->getAddress();
                } else {
                    $kept[] = $address;
                }
            }

            if (count($kept) !== count($addresses)) {
                $this->setRecipients($message, $field, $kept);
            }
        }

        if ($trapped === []) {
            return new TrapResult;
        }

        $trappedAddresses = array_merge(...array_values($trapped));

        if ($this->redirectTo === null) {
            return new TrapResult(
                trappedRecipients: $trappedAddresses,
                cancelled: ! $this->hasRecipients($message),
            );
        }

        $this->redirect($message, $trapped, $trappedAddresses);

        return new TrapResult(
            trappedRecipients: $trappedAddresses,
            redirectedTo: $this->redirectTo,
        );
    }

    /**
     * @param  array<string, array<int, string>>  $trapped
     * @param  array<int, string>  $trappedAddresses
     */
    protected function redirect(Email $message, array $trapped, array $trappedAddresses): void
    {
        $alreadyRecipient = collect([...$message->getTo(), ...$message->getCc(), ...$message->getBcc()])
            ->contains(fn (Address $address) => Str::lower($address->getAddress()) === Str::lower($this->redirectTo));

        if (! $alreadyRecipient) {
            $message->addTo($this->redirectTo);
        }

        $headerValue = collect($trapped)
            ->map(fn (array $addresses, string $field) => $field.': '.implode(', ', $addresses))
            ->implode('; ');
        $message->getHeaders()->remove(self::ORIGINAL_RECIPIENTS_HEADER);
        $message->getHeaders()->addTextHeader(self::ORIGINAL_RECIPIENTS_HEADER, $headerValue);

        if ($this->subjectPrefix) {
            $message->subject('[TRAPPED: '.implode(', ', $trappedAddresses).'] '.$message->getSubject());
        }
    }

    /**
     * @param  array<int, Address>  $addresses
     */
    protected function setRecipients(Email $message, string $field, array $addresses): void
    {
        if ($addresses === []) {
            $message->getHeaders()->remove($field);

            return;
        }

        $message->{Str::lower($field)}(...$addresses);
    }

    protected function hasRecipients(Email $message): bool
    {
        return $message->getTo() !== [] || $message->getCc() !== [] || $message->getBcc() !== [];
    }

    /**
     * @param  array<int, string>  $patterns
     */
    protected function matchesAny(string $address, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (Str::is($pattern, $address)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize list entries into lowercase Str::is patterns.
     *
     * Bare domains ("acme.com") and "@acme.com" become "*@acme.com".
     *
     * @param  array<int, string>|string|null  $patterns
     * @return array<int, string>
     */
    protected function normalizePatterns(array|string|null $patterns): array
    {
        if (is_string($patterns)) {
            $patterns = explode(',', $patterns);
        }

        return collect($patterns ?? [])
            ->map(fn ($pattern) => Str::lower(trim((string) $pattern)))
            ->filter()
            ->map(function (string $pattern) {
                if (str_starts_with($pattern, '@')) {
                    return '*'.$pattern;
                }

                return str_contains($pattern, '@') ? $pattern : '*@'.$pattern;
            })
            ->values()
            ->all();
    }
}
