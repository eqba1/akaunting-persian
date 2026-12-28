<?php

namespace Modules\SmsNotifications\Contracts;

use Modules\SmsNotifications\Support\SendResult;
use Modules\SmsNotifications\Support\SmsCredentials;

/**
 * A service that can send through a pattern registered (and approved) in its own panel: the text is
 * fixed there, only the variable values travel. Same outcome rules as SmsProvider::send().
 */
interface SendsPatterns
{
    /**
     * @param  array<string, string>  $values  variable name => value
     */
    public function sendPattern(SmsCredentials $credentials, string $receptor, string $pattern_code, array $values, int $local_id, ?string $sender = null): SendResult;
}
