<?php

namespace App\Sms;

use App\Contracts\SmsSender;
use Illuminate\Support\Facades\Http;

class TwilioSmsSender implements SmsSender
{
    public function __construct(
        private readonly ?string $accountSid,
        private readonly ?string $authToken,
        private readonly ?string $from,
    ) {}

    public function send(string $to, string $message): void
    {
        if (! $this->accountSid || ! $this->authToken || ! $this->from) {
            throw new \RuntimeException('Twilio SMS is not configured (TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, TWILIO_FROM).');
        }

        $url = sprintf('https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json', $this->accountSid);

        Http::withBasicAuth($this->accountSid, $this->authToken)
            ->asForm()
            ->timeout(15)
            ->post($url, [
                'From' => $this->from,
                'To' => $to,
                'Body' => $message,
            ])
            ->throw();
    }
}
