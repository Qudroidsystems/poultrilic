<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;

class TermiiSender implements SmsSender
{
    public function __construct(private string $key, private string $from)
    {
    }

    public function send(string $to, string $text): ?string
    {
        $r = Http::post('https://api.ng.termii.com/api/sms/send', ['api_key' => $this->key, 'to' => ltrim($to, '+'), 'from' => $this->from, 'sms' => $text, 'type' => 'plain', 'channel' => 'generic'])->throw()->json();

        return $r['message_id'] ?? null;
    }

    public function name(): string
    {
        return 'termii';
    }
}
