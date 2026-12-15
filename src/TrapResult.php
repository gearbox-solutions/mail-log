<?php

namespace GearboxSolutions\MailLog;

class TrapResult
{
    /**
     * @param  array<int, string>  $trappedRecipients
     */
    public function __construct(
        public readonly array $trappedRecipients = [],
        public readonly bool $cancelled = false,
        public readonly ?string $redirectedTo = null,
    ) {}

    public function trappedAny(): bool
    {
        return $this->trappedRecipients !== [];
    }
}
