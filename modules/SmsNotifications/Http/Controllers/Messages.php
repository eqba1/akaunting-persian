<?php

namespace Modules\SmsNotifications\Http\Controllers;

use App\Abstracts\Http\Controller;
use Illuminate\Support\Facades\Lang;
use Modules\SmsNotifications\Models\Message;
use Modules\SmsNotifications\Services\Outbox;

class Messages extends Controller
{
    public function __construct()
    {
        parent::__construct();

        // Refresh and retry call the provider (retry can cost money): update permission, not read.
        $this->middleware('permission:update-sms-notifications-messages')->only('refresh', 'retry');
    }

    public function index()
    {
        $messages = Message::with('document')->orderByDesc('id')->paginate(25);

        return view('sms-notifications::messages.index', compact('messages'));
    }

    public function refresh(Message $message, Outbox $outbox)
    {
        $after = $outbox->refresh($message);

        flash(trans('sms-notifications::general.messages.refreshed', [
            'id' => self::digits($after->id),
            'status' => trans('sms-notifications::general.statuses.' . $after->status),
        ]))->success();

        return redirect()->route('sms-notifications.messages.index');
    }

    public function retry(Message $message, Outbox $outbox)
    {
        if ($message->status !== Message::REFUSED) {
            flash(trans('sms-notifications::general.messages.retry_not_allowed'))->warning();

            return redirect()->route('sms-notifications.messages.index');
        }

        $after = $outbox->retry($message);

        $text = trans('sms-notifications::general.messages.refreshed', [
            'id' => self::digits($after->id),
            'status' => trans('sms-notifications::general.statuses.' . $after->status),
        ]);

        in_array($after->status, [Message::SENT, Message::DELIVERED], true)
            ? flash($text)->success()
            : flash($text . ' ' . self::errorText($after))->warning()->important();

        return redirect()->route('sms-notifications.messages.index');
    }

    /** Numbers in running text follow the company's digit setting. */
    public static function digits(int|string $number): string
    {
        return use_persian_digits() ? \App\Utilities\Jalali::toPersianDigits((string) $number) : (string) $number;
    }

    /** Human text for a stored error reason; never the provider's raw response. */
    public static function errorText(Message $message): string
    {
        $reason = $message->skip_reason ?: $message->last_error;

        if (! $reason) {
            return '';
        }

        $key = 'sms-notifications::general.errors.' . (str_starts_with($reason, 'http_') ? 'http' : $reason);

        return Lang::has($key) ? trans($key) : trans('sms-notifications::general.errors.other', ['code' => (string) $message->last_code]);
    }
}
