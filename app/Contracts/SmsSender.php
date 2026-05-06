<?php

namespace App\Contracts;

interface SmsSender
{
    /**
     * @throws \Throwable when delivery fails
     */
    public function send(string $to, string $message): void;
}
