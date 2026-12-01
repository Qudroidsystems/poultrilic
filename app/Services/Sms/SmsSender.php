<?php

namespace App\Services\Sms;

interface SmsSender
{
    /** Send a text; returns the provider's message id (or null). Throws on failure. */
    public function send(string $to, string $text): ?string;

    public function name(): string;
}
