<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/** No SMS provider chosen yet: replies are written to the log (and kept in the SMS list). */
class LogSender implements SmsSender
{
    public function send(string $to, string $text): ?string
    {
        Log::info("SMS to {$to}: {$text}");

        return null;
    }

    public function name(): string
    {
        return 'log';
    }
}
