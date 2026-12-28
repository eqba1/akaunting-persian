<?php

namespace Tests\Support\E2E;

use App\Models\Common\Company;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\SmsNotifications\Models\Message;
use Modules\SmsNotifications\Support\IranianMobile;

/**
 * SMS state of one company for browser tests. Prints whether the key is encrypted at rest and the
 * outbox rows with masked numbers; never the key, the full number or the message text.
 */
class SmsInspectCommand extends Command
{
    protected $signature = 'e2e:sms {company : company id} {--plain= : a key that must not appear in storage}';

    protected $description = 'Inspect SMS settings and outbox without secrets (e2e only)';

    public function handle(): int
    {
        $company = Company::find((int) $this->argument('company'));

        if (! $company) {
            $this->error('company not found');

            return self::FAILURE;
        }

        $company->makeCurrent(true);

        $stored = DB::table('settings')->where('company_id', $company->id)->where('key', 'sms-notifications.api_key')->value('value');

        $decrypts = false;

        if ($stored) {
            try {
                Crypt::decryptString($stored);
                $decrypts = true;
            } catch (DecryptException $e) {
                $decrypts = false;
            }
        }

        $plain = (string) $this->option('plain');

        $messages = Message::orderBy('id')->get()->map(fn (Message $m) => [
            'id' => $m->id,
            'event' => $m->event,
            'status' => $m->status,
            'document_id' => $m->document_id,
            'transaction_id' => $m->transaction_id,
            'receptor' => $m->receptor ? IranianMobile::mask($m->receptor) : null,
            'provider_message_id' => $m->provider_message_id,
            'provider_status' => $m->provider_status,
            'attempts' => $m->attempts,
            'last_code' => $m->last_code,
            'last_error' => $m->last_error,
            'skip_reason' => $m->skip_reason,
        ])->all();

        $this->line(json_encode([
            'key_stored' => (bool) $stored,
            'key_encrypted_at_rest' => $stored ? $decrypts : null,
            'plain_key_in_settings' => $plain !== '' ? DB::table('settings')->where('value', 'like', '%' . $plain . '%')->exists() : null,
            'plain_key_in_outbox' => $plain !== '' ? Message::withoutGlobalScopes()->where(fn ($q) => $q->where('message', 'like', '%' . $plain . '%')->orWhere('last_error', 'like', '%' . $plain . '%'))->exists() : null,
            'messages' => $messages,
        ], JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
