<?php

return [
    /*
    | Minimum seconds between invitation emails for the same interview row.
    | Set INTERVIEW_INVITE_COOLDOWN_SECONDS=0 in .env to disable (not recommended in production).
    */
    'interview_invite_cooldown_seconds' => max(0, (int) env('INTERVIEW_INVITE_COOLDOWN_SECONDS', 300)),
];
