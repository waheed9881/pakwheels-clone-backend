<?php

namespace App\Sms;

use App\Contracts\SmsSender;
use Illuminate\Support\Facades\Http;

class WebhookSmsSender implements SmsSender
{
    public function __construct(
        private readonly ?string $url,
        private readonly int $timeoutSeconds,
        private readonly ?string $bearerToken,
    ) {}

    public function send(string $to, string $message): void
    {
        if (! $this->url) {
            throw new \RuntimeException('Webhook SMS is not configured (SMS_WEBHOOK_URL).');
        }

        $request = Http::timeout($this->timeoutSeconds)
            ->acceptJson()
            ->asJson();

        if ($this->bearerToken) {
            $request = $request->withToken($this->bearerToken);
        }

        $request->post($this->url, [
            'phone' => $to,
            'message' => $message,
        ])->throw();
    }
}
