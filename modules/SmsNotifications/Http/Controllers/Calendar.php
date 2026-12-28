<?php

namespace Modules\SmsNotifications\Http\Controllers;

use App\Abstracts\Http\Controller;
use App\Models\Banking\Account;
use App\Models\Banking\Transaction;
use App\Models\Common\Contact;
use App\Models\Document\Document;
use App\Utilities\Ashkra;
use App\Utilities\Date;
use App\Utilities\Jalali;
use App\Utilities\MonthlyCash;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\SmsNotifications\Services\DueCalendar;
use Modules\SmsNotifications\Support\IranianMobile;
use Modules\SmsNotifications\Support\SmsSettings;

class Calendar extends Controller
{
    public const SCOPES = ['all' => 'همه', 'pay' => 'پرداختنی', 'get' => 'دریافتنی', 'cleared' => 'تسویه‌شده'];

    protected const PAGE = 40;

    /** Desktop calendar. */
    public function month(Request $request, DueCalendar $calendar)
    {
        $this->authorizeView();

        $data = $this->monthData($request, $calendar) + [
            'allowSettings' => $this->canManage($calendar),
            'ready' => (bool) $calendar->recipient(),
        ];

        return response()->view('sms-notifications::calendar.month', $data)
            ->header('Cache-Control', 'private, no-store');
    }

    /** Desktop form of the manager reminder. */
    public function rule(DueCalendar $calendar)
    {
        abort_unless($this->canManage($calendar), 403);

        $upcoming = $calendar->upcoming();

        return response()->view('sms-notifications::calendar.rule', [
            'settings' => SmsSettings::current(),
            'number' => IranianMobile::normalize(setting('sms-notifications.manager_due_phone')),
            'ready' => (bool) $calendar->recipient(),
            'upcoming' => $upcoming,
            'sample' => $upcoming->isNotEmpty() ? DueCalendar::text($upcoming->first()) : null,
            'hasCheques' => $calendar->enabled('cheques'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function saveRule(Request $request, DueCalendar $calendar)
    {
        abort_unless($this->canManage($calendar), 403);

        $request->validate(['phone' => 'nullable|string|max:40', 'enabled' => 'sometimes|boolean',
            'bills' => 'sometimes|boolean', 'cheques' => 'sometimes|boolean']);

        $active = $request->boolean('enabled');
        $mobile = IranianMobile::normalize($request->filled('phone')
            ? $request->input('phone') : setting('sms-notifications.manager_due_phone'));
        $bills = $request->boolean('bills');
        $cheques = $request->boolean('cheques');

        if (($request->filled('phone') || $active) && ! $mobile) {
            return back()->withErrors(['phone' => 'شماره موبایل مدیر معتبر نیست.']);
        }

        if ($active && ! $bills && ! $cheques) {
            return back()->withErrors(['rule' => 'حداقل یک نوع سند را انتخاب کنید.']);
        }

        if ($active && (! $calendar->enabled('sms-notifications') || ! SmsSettings::current()->usable())) {
            return back()->withErrors(['rule' => 'ابتدا سرویس پیامک شرکت را فعال و پیکربندی کنید.']);
        }

        setting()->set([
            'sms-notifications.manager_due_enabled' => (int) $active,
            'sms-notifications.manager_due_phone' => $mobile ?: '',
            'sms-notifications.manager_due_bills' => (int) $bills,
            'sms-notifications.manager_due_cheques' => (int) $cheques,
        ]);
        setting()->save();

        return redirect()->route('sms-notifications.calendar.rule.edit')->with('due_saved', true);
    }

    /** Phone view, one fragment per tab. Read-only except for due dates (PhoneDue). */
    public function compactView(Request $request, DueCalendar $calendar, MonthlyCash $cash)
    {
        $this->authorizeView();

        $tab = $request->query('tab', 'home');
        abort_unless(in_array($tab, ['home', 'dates', 'wallet', 'activity', 'summary'], true), 404);

        $can = [
            'tx' => user()->can('read-banking-transactions'),
            'wallet' => user()->can('read-banking-accounts'),
            'dates' => user()->canAny(['read-purchases-bills', 'read-cheques-cheques', 'read-sales-invoices']),
        ];
        abort_if($tab === 'wallet' && ! $can['wallet'], 403);
        abort_if(in_array($tab, ['activity', 'summary'], true) && ! $can['tx'], 403);

        $data = ['tab' => $tab, 'can' => $can, 'today' => Date::now(DueCalendar::TZ)->startOfDay()];

        if ($tab === 'dates') {
            $data += $this->monthData($request, $calendar) + [
                'canAdd' => user()->can('create-purchases-bills'),
                'canMove' => ['bill' => user()->can('update-purchases-bills'), 'invoice' => user()->can('update-sales-invoices')],
            ];
            $data['vendors'] = $data['canAdd'] && user()->can('read-purchases-vendors')
                ? Contact::vendor()->enabled()->orderBy('name')->limit(300)->pluck('name')->unique() : collect();
        }

        if ($tab === 'home') {
            $data['soon'] = $calendar->tomorrowFor(user());
        }

        if ($tab === 'wallet') {
            $data['accounts'] = Account::enabled()->withSum('income_transactions', 'amount')
                ->withSum('expense_transactions', 'amount')->get();
        }

        if ($can['tx'] && in_array($tab, ['home', 'activity'], true)) {
            $data += $this->activity($request, $tab === 'home');
        }

        if ($can['tx'] && in_array($tab, ['home', 'summary'], true)) {
            $data['now'] = $cash->of($data['today']);
            $data['before'] = $cash->of(Jalali::addMonths($data['now']['start'], -1));
            $data['parts'] = $this->parts($data['now']['categories']);
            $data['monthLabel'] = Jalali::format($data['now']['start'], 'F', true);
        }

        return response()->view('sms-notifications::calendar.compact', $data)
            ->header('Cache-Control', 'private, no-store')->header('X-Ashkra-Compact', '1');
    }

    private function activity(Request $request, bool $brief): array
    {
        $kind = $request->query('kind', 'all');
        $kind = in_array($kind, ['income', 'expense'], true) ? $kind : 'all';
        $q = $request->query('q', '');
        $q = is_string($q) ? mb_substr(trim($q), 0, 60) : '';
        $show = $brief ? 2 : min(400, max(self::PAGE, (int) $request->query('show', self::PAGE)));

        $payments = Transaction::whereIn('type', $kind === 'all' ? ['income', 'expense'] : [$kind])
            ->when($q !== '', fn ($query) => $this->search($query, ['number', 'description', 'reference'], $q))
            ->with('contact')->orderByDesc('paid_at')->orderByDesc('id')->limit($show + 1)->get();

        return [
            'kind' => $kind, 'q' => $q, 'show' => $show,
            'more' => ! $brief && $show < 400 && $payments->count() > $show,
            'payments' => $payments->take($show),
            'found' => $q === '' ? collect() : $this->documents($q),
        ];
    }

    /** Documents matching a phone search, limited to the kinds the user may read. */
    private function documents(string $q): Collection
    {
        $types = array_keys(array_filter([
            Document::INVOICE_TYPE => user()->can('read-sales-invoices'),
            Document::BILL_TYPE => user()->can('read-purchases-bills'),
        ]));

        if (! $types) {
            return collect();
        }

        return Document::whereIn('type', $types)
            ->where(fn ($query) => $this->search($query, ['document_number', 'contact_name'], $q, false))
            ->orderByDesc('due_at')->limit(10)->get();
    }

    /** Matches the text as typed and with its digits in either script. */
    private function search($query, array $columns, string $q, bool $contact = true)
    {
        $terms = array_unique([$q, Jalali::toLatinDigits($q), Jalali::toPersianDigits(Jalali::toLatinDigits($q))]);

        return $query->where(function ($query) use ($columns, $terms, $contact) {
            foreach ($terms as $term) {
                $like = '%' . addcslashes($term, '%_\\') . '%';

                foreach ($columns as $column) {
                    $query->orWhere($column, 'like', $like);
                }

                if ($contact) {
                    $query->orWhereHas('contact', fn ($query) => $query->where('name', 'like', $like));
                }
            }
        });
    }

    /** At most three ring segments: the two largest categories and the rest, when there are more. */
    private function parts(array $categories): array
    {
        $all = collect($categories)->filter(fn ($amount) => $amount > 0);
        $total = $all->sum();
        $visible = $all->count() > 3
            ? $all->take(2)->put('باقی دسته‌ها', $all->slice(2)->sum())
            : $all;

        $parts = [];
        $position = 0.0;

        foreach ($visible as $name => $amount) {
            $share = 100 * $amount / $total;
            $middle = deg2rad(($position + $share / 2) * 3.6);

            $parts[] = [
                'name' => $name,
                'color' => ['#b0e435', '#236954', '#ffb64e'][count($parts)],
                'from' => round($position, 3),
                'to' => round($position + $share, 3),
                'share' => Ashkra::percent(round($share)),
                // Where the percent badge sits, on the middle of the ring band.
                'x' => round(50 + 43 * sin($middle), 2),
                'y' => round(50 - 43 * cos($middle), 2),
            ];
            $position += $share;
        }

        return $parts;
    }

    private function canManage(DueCalendar $calendar): bool
    {
        return user()->can('update-sms-notifications-settings')
            && user()->can('read-sms-notifications-settings')
            && user()->can('read-purchases-bills')
            // Without the cheques module nobody holds its permission, and there is nothing to hide.
            && (! $calendar->enabled('cheques') || user()->can('read-cheques-cheques'));
    }

    private function authorizeView(): void
    {
        abort_unless(user()->canAny(['read-purchases-bills', 'read-cheques-cheques',
            'read-sales-invoices', 'read-common-dashboards', 'read-banking-accounts', 'read-banking-transactions']), 403);
    }

    private function monthData(Request $request, DueCalendar $calendar): array
    {
        $today = Date::now(DueCalendar::TZ)->startOfDay();
        $day = $request->query('day', $today->copy()->addDay()->toDateString());
        abort_unless(is_string($day) && preg_match('/^20\d\d-\d\d-\d\d$/D', $day)
            && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)), 422);

        $scope = $request->query('scope', 'all');
        $scope = is_string($scope) && isset(self::SCOPES[$scope]) ? $scope : 'all';

        $date = Date::parse($day);
        $start = Jalali::startOfMonthFor($date);
        $end = Jalali::addMonths($start, 1);
        $offset = ($start->dayOfWeek + 1) % 7;
        $length = Jalali::monthLength(Jalali::yearOf($start), Jalali::monthOf($start));

        // Whole weeks, including the neighbouring days the desktop grid shows.
        $first = $start->copy()->subDays($offset);
        $cells = (int) ceil(($offset + $length) / 7) * 7;

        $bills = user()->can('read-purchases-bills');
        $cheques = user()->can('read-cheques-cheques');
        $sales = user()->can('read-sales-invoices');
        $window = [$first->toDateString(), $first->copy()->addDays($cells)->toDateString()];

        $events = $scope === 'cleared'
            ? $calendar->settled($window[0], $window[1], $bills, $cheques, $sales)
            : $calendar->range($window[0], $window[1], $bills && $scope !== 'get', $cheques && $scope !== 'get', $sales && $scope !== 'pay');

        $month = $events->whereBetween('day', [$start->toDateString(), $end->copy()->subDay()->toDateString()]);

        return [
            'today' => $today, 'day' => $day, 'date' => $date, 'scope' => $scope,
            'start' => $start, 'end' => $end, 'offset' => $offset, 'length' => $length,
            'first' => $first, 'cells' => $cells, 'byDay' => $events->groupBy('day'),
            'selected' => $events->where('day', $day)->values(),
            'debts' => $month->where('payable', true)->values(),
            'dayLabel' => $this->dayLabel($date, $today),
        ];
    }

    /** "فردا، ۷ دی" */
    private function dayLabel($date, $today): string
    {
        $name = match ($date->toDateString()) {
            $today->toDateString() => 'امروز',
            $today->copy()->addDay()->toDateString() => 'فردا',
            default => Jalali::format($date, 'l', true),
        };

        return $name . '، ' . Jalali::format($date, 'j F', true);
    }
}
