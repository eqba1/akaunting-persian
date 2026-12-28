<?php

namespace Modules\SmsNotifications\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Company-scoped SMS settings. setting() is bound to the current company, so one company never reads
 * another's key or sender line. The API key is stored encrypted and leaves this class only masked or
 * wrapped in SmsCredentials.
 */
class SmsSettings
{
    public const PREFIX = 'sms-notifications.';

    public const MODE_LIVE = 'live';

    public const MODE_MOCK = 'mock';

    public const PROVIDERS = ['kavenegar', 'ippanel'];

    /** Every SMS sent automatically; each has an on/off switch and an editable text. */
    public const EVENTS = [
        'invoice_sent',
        'payment_received',
        'payment_request_submitted',
        'payment_request_approved',
        'payment_request_rejected',
        'invoice_cancelled',
    ];

    /** Placeholders each text may use (shown on the templates page). */
    public const PLACEHOLDERS = [
        'invoice_sent' => ['customer', 'invoice_number', 'amount', 'due_date', 'link', 'company'],
        'payment_received' => ['customer', 'invoice_number', 'paid_amount', 'amount', 'company'],
        'payment_request_submitted' => ['customer', 'invoice_number', 'method', 'request_amount', 'link', 'company'],
        'payment_request_approved' => ['customer', 'invoice_number', 'method', 'request_amount', 'link', 'company'],
        'payment_request_rejected' => ['customer', 'invoice_number', 'method', 'request_amount', 'reason', 'link', 'company'],
        'invoice_cancelled' => ['customer', 'invoice_number', 'amount', 'company'],
    ];

    public static function current(): self
    {
        return new self();
    }

    public function enabled(): bool
    {
        return (bool) setting(self::PREFIX . 'enabled', false);
    }

    public function provider(): string
    {
        $provider = (string) setting(self::PREFIX . 'provider', 'kavenegar');

        return in_array($provider, self::PROVIDERS, true) ? $provider : 'kavenegar';
    }

    public function mode(): string
    {
        $default = self::mockAvailable() ? self::MODE_MOCK : self::MODE_LIVE;
        $mode = (string) setting(self::PREFIX . 'mode', $default);

        return in_array($mode, [self::MODE_LIVE, self::MODE_MOCK], true) ? $mode : $default;
    }

    public static function mockAvailable(?string $provider = null): bool
    {
        $provider ??= self::current()->provider();

        return app()->environment(['local', 'e2e', 'testing'])
            && filled(config('sms-notifications.' . $provider . '.test_api'));
    }

    public function sender(): ?string
    {
        $sender = setting(self::PREFIX . 'sender');

        return $sender ? (string) $sender : null;
    }

    public function eventEnabled(string $event): bool
    {
        return in_array($event, self::EVENTS, true) && (bool) setting(self::PREFIX . 'events.' . $event, true);
    }

    public function template(string $event): string
    {
        $stored = setting(self::PREFIX . 'templates.' . $event);

        return $stored ? (string) $stored : (string) trans('sms-notifications::general.templates.' . $event);
    }

    /**
     * IPPanel pattern code for an event, or null to send the text. Used only while IPPanel is the
     * selected service; the pattern's variables are the placeholders of the event's text.
     */
    public function patternCode(string $event): ?string
    {
        if ($this->provider() !== 'ippanel' || ! in_array($event, self::EVENTS, true)) {
            return null;
        }

        $code = trim((string) setting(self::PREFIX . 'ippanel_patterns.' . $event, ''));

        return $code !== '' ? $code : null;
    }

    public function hasApiKey(?string $provider = null): bool
    {
        return $this->apiKey($provider) !== null;
    }

    public function masked(?string $provider = null): ?string
    {
        $key = $this->apiKey($provider);

        return $key ? str_repeat('•', 8) . mb_substr($key, -4) : null;
    }

    /** Credentials of the given provider (a queued message keeps the provider it was queued for). */
    public function credentials(?string $provider = null): ?SmsCredentials
    {
        $key = $this->apiKey($provider);

        return $key ? new SmsCredentials($key) : null;
    }

    /** Setting that holds a provider's encrypted key; Kavenegar keeps the original name. */
    public static function apiKeySetting(string $provider): string
    {
        return self::PREFIX . ($provider === 'kavenegar' ? 'api_key' : $provider . '_api_key');
    }

    /** Messages are queued only when switched on and a key is stored. */
    public function usable(): bool
    {
        return $this->enabled() && $this->hasApiKey();
    }

    public static function encrypt(string $api_key): string
    {
        return Crypt::encryptString($api_key);
    }

    protected function apiKey(?string $provider = null): ?string
    {
        $provider ??= $this->provider();

        if (! in_array($provider, self::PROVIDERS, true)) {
            return null;
        }

        $stored = setting(self::apiKeySetting($provider));

        if (empty($stored)) {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException $e) {
            // Wrong APP_KEY or a tampered value: treat as not configured, never echo it.
            return null;
        }
    }
}
