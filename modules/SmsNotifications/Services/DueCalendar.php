<?php

namespace Modules\SmsNotifications\Services;

use App\Models\Document\Document;
use App\Utilities\DisplayScale;
use App\Utilities\Jalali;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Cheques\Models\Cheque;
use Modules\SmsNotifications\Support\IranianMobile;
use Modules\SmsNotifications\Support\SmsSettings;

final class DueCalendar
{
    public const TZ = 'Asia/Tehran';

    /** Local time of the daily manager reminder; the scheduler in App\Console\Kernel uses it too. */
    public const SEND_AT = '09:00';

    public const LABELS = ['bill' => 'صورت‌حساب خرید', 'cheque' => 'چک پرداختنی', 'invoice' => 'فاکتور فروش'];

    public function enabled(string $alias): bool
    {
        return DB::table('modules')->where('company_id', company_id())
            ->where('alias', $alias)->where('enabled', 1)->exists();
    }

    public function recipient(): ?string
    {
        if (! setting('sms-notifications.manager_due_enabled', false)
            || ! $this->enabled('sms-notifications') || ! SmsSettings::current()->usable()) {
            return null;
        }

        return IranianMobile::normalize(setting('sms-notifications.manager_due_phone'));
    }

    /**
     * Open documents due in [from, until). Due dates are civil dates: never shift a date-only value through UTC.
     */
    public function range(string $from, string $until, bool $bills, bool $cheques, bool $incoming = false, ?int $only = null): Collection
    {
        return $this->collect($from, $until, $bills, $cheques, $incoming, false, $only);
    }

    /** Documents due in [from, until) that are already paid or cleared. */
    public function settled(string $from, string $until, bool $bills, bool $cheques, bool $incoming = false): Collection
    {
        return $this->collect($from, $until, $bills, $cheques, $incoming, true);
    }

    /** What the signed-in user may see of tomorrow's payables. */
    public function tomorrowFor($user): Collection
    {
        $day = now(self::TZ)->addDay();

        return $this->range($day->toDateString(), $day->copy()->addDay()->toDateString(),
            $user->can('read-purchases-bills'), $user->can('read-cheques-cheques'));
    }

    private function collect(string $from, string $until, bool $bills, bool $cheques, bool $incoming, bool $settled, ?int $only = null): Collection
    {
        $rows = collect();

        if ($bills || $incoming) {
            $types = array_filter([$bills ? Document::BILL_TYPE : null, $incoming ? Document::INVOICE_TYPE : null]);
            $docs = Document::where('company_id', company_id())->whereIn('type', $types)
                ->when($settled, fn ($q) => $q->paid(), fn ($q) => $q->accrued()->notPaid())
                ->where('due_at', '>=', $from)->where('due_at', '<', $until)
                ->when($only, fn ($q) => $q->whereKey($only))->with('transactions')->get();

            foreach ($docs as $doc) {
                $amount = $settled ? (float) $doc->amount : (float) $doc->amount_due;

                if ($amount <= 0) {
                    continue;
                }

                $rows->push($this->entry($doc, $doc->type === Document::BILL_TYPE ? 'bill' : 'invoice',
                    (string) $doc->document_number, $amount, $doc->contact_name, $settled));
            }
        }

        if ($cheques && $this->enabled('cheques')) {
            $items = Cheque::where('company_id', company_id())->issued()
                ->where('status', $settled ? Cheque::CLEARED : Cheque::OUTSTANDING)
                ->where('due_at', '>=', $from)->where('due_at', '<', $until)->where('amount', '>', 0)
                ->when($only, fn ($q) => $q->whereKey($only))->with('contact')->get();

            foreach ($items as $cheque) {
                $rows->push($this->entry($cheque, 'cheque', (string) $cheque->number, (float) $cheque->amount,
                    $cheque->contact?->name, $settled));
            }
        }

        return $rows->sortBy('day')->values();
    }

    private function entry($model, string $kind, string $number, float $amount, ?string $name, bool $settled = false): array
    {
        $day = substr($model->getRawOriginal('due_at'), 0, 10);
        $title = self::LABELS[$kind] . ' ' . Jalali::toPersianDigits($number);
        $today = now(self::TZ)->toDateString();

        [$state, $tone] = match (true) {
            $settled => ['تسویه‌شده', 'neutral'],
            $day < $today => ['معوق', 'bad'],
            $day === $today => ['امروز', $kind === 'invoice' ? 'good' : 'warn'],
            $day === now(self::TZ)->addDay()->toDateString() => ['فردا', $kind === 'invoice' ? 'good' : 'warn'],
            default => ['باز', $kind === 'invoice' ? 'good' : 'warn'],
        };

        return [
            'kind' => $kind, 'id' => $model->id, 'day' => $day, 'name' => $name ?: $title,
            'title' => $title, 'state' => $state, 'tone' => $tone, 'payable' => $kind !== 'invoice' && ! $settled,
            'raw' => $amount, 'currency' => $model->currency_code,
            'amount' => self::amount($amount, $model->currency_code),
            'date' => Jalali::format($model->due_at, 'Y/m/d', true),
            'key' => "manager_due:$kind:$model->id:$day",
        ];
    }

    /** One total per currency; rials and tomans are added together, since both are shown in tomans. */
    public static function total(Collection $entries): string
    {
        $totals = [];

        foreach ($entries as $entry) {
            [$currency, $raw] = $entry['currency'] === 'IRR' ? ['IRT', $entry['raw'] * DisplayScale::tomanPerRial()] : [$entry['currency'], $entry['raw']];
            $totals[$currency] = ($totals[$currency] ?? 0) + $raw;
        }

        if (! $totals) {
            return self::amount(0, 'IRT');
        }

        return implode(' + ', array_map(fn ($code) => self::amount($totals[$code], $code), array_keys($totals)));
    }

    public static function amount(float $amount, string $currency): string
    {
        if (! in_array($currency, ['IRR', 'IRT'], true)) {
            return Jalali::toPersianDigits((string) money($amount, $currency)->format());
        }

        return self::number($currency === 'IRR' ? $amount * DisplayScale::tomanPerRial() : $amount) . ' تومان';
    }

    public static function number(float $value, int $decimals = 5): string
    {
        $formatted = number_format($value, $decimals, '.', '٬');

        if (str_contains($formatted, '.')) {
            $formatted = rtrim(rtrim($formatted, '0'), '.');
        }

        return Jalali::toPersianDigits(str_replace('.', '٫', $formatted));
    }

    public function tomorrow(): Collection
    {
        $day = now(self::TZ)->addDay();

        return $this->range($day->toDateString(), $day->copy()->addDay()->toDateString(),
            (bool) setting('sms-notifications.manager_due_bills', true),
            (bool) setting('sms-notifications.manager_due_cheques', true));
    }

    /** Payables the reminder will cover in the coming days (their reminder time has not passed yet). */
    public function upcoming(int $days = 30): Collection
    {
        $now = now(self::TZ);
        $first = $now->format('H:i') < self::SEND_AT ? $now->copy()->addDay() : $now->copy()->addDays(2);

        return $this->range($first->toDateString(), $first->copy()->addDays($days)->toDateString(),
            (bool) setting('sms-notifications.manager_due_bills', true),
            (bool) setting('sms-notifications.manager_due_cheques', true));
    }

    public static function text(array $entry): string
    {
        return 'Akaunting | سررسید فردا ' . $entry['date'] . "\n" . $entry['title'] . "\nمانده " . $entry['amount'];
    }

    // Re-check at the last possible moment, including provider reconciliation and manual retries.
    public function textFor(string $key, string $phone, string $provider): ?string
    {
        if (! preg_match('/^manager_due:(bill|cheque):([1-9][0-9]*):(\d{4}-\d{2}-\d{2})$/D', $key, $m)
            || $this->recipient() !== $phone || SmsSettings::current()->provider() !== $provider
            || ! setting('sms-notifications.manager_due_' . $m[1] . 's', true)) {
            return null;
        }

        $day = now(self::TZ)->addDay();
        if ($day->toDateString() !== $m[3]) {
            return null;
        }

        $entry = $this->range($m[3], $day->addDay()->toDateString(),
            $m[1] === 'bill', $m[1] === 'cheque', false, (int) $m[2])->firstWhere('key', $key);

        return $entry ? self::text($entry) : null;
    }
}
