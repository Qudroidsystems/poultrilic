<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;

class AfricasTalkingSender implements SmsSender
{
    public function __construct(private string $username, private string $key, private ?string $from = null)
    {
    }

    public function send(string $to, string $text): ?string
    {
        $r = Http::asForm()->withHeaders(['apiKey' => $this->key, 'Accept' => 'application/json'])
            ->post('https://api.africastalking.com/version1/messaging', array_filter(['username' => $this->username, 'to' => $to, 'message' => $text, 'from' => $this->from]))->throw()->json();

        return $r['SMSMessageData']['Recipients'][0]['messageId'] ?? null;
    }

    public function name(): string
    {
        return 'africastalking';
    }
}
