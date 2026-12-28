<?php

namespace Modules\SmsNotifications\Http\Controllers;

use App\Abstracts\Http\Controller;
use App\Events\Document\DocumentReceived;
use App\Interfaces\Utility\DocumentNumber;
use App\Jobs\Common\CreateContact;
use App\Jobs\Document\CreateDocument;
use App\Jobs\Document\CreateDocumentHistory;
use App\Models\Common\Contact;
use App\Models\Common\Item;
use App\Models\Document\Document;
use App\Models\Setting\Category;
use App\Utilities\Date;
use App\Utilities\DisplayScale;
use App\Utilities\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\SmsNotifications\Services\DueCalendar;

/** The only two changes the phone view can make: record a new payable due date, and move an open one. */
class PhoneDue extends Controller
{
    /** Item every due date recorded on a phone is booked on; the user's note goes to its description. */
    protected const ITEM = 'بدهی سررسیددار';

    public function add(Request $request): JsonResponse
    {
        abort_unless(user()->can('create-purchases-bills'), 403);

        $request->merge(['amount' => $this->plainNumber($request->input('amount'))]);
        $input = $request->validate([
            'name' => 'required|string|max:120',
            'amount' => 'required|numeric|gt:0|lt:1000000000000',
            'note' => 'nullable|string|max:190',
            'token' => 'required|uuid',
        ], [
            'name.*' => 'نام طرف حساب را بنویسید.',
            'amount.*' => 'مبلغ را به عدد و بیشتر از صفر بنویسید.',
            'note.*' => 'توضیح باید کوتاه‌تر از ۱۹۰ نویسه باشد.',
            'token.*' => 'صفحه را تازه کنید و دوباره امتحان کنید.',
        ]);
        $day = $this->day($request);
        $name = trim($input['name']);

        $category = Category::expense()->enabled()->find(setting('default.expense_category'))
            ?? Category::expense()->enabled()->first();

        if (! $category) {
            throw ValidationException::withMessages(['category' => 'ابتدا در رایانه یک دستهٔ هزینه بسازید.']);
        }

        $vendor = Contact::vendor()->enabled()->where('name', $name)->first();

        if (! $vendor && ! user()->can('create-purchases-vendors')) {
            throw ValidationException::withMessages(['name' => 'این طرف حساب ثبت نشده است؛ یکی از نام‌های موجود را انتخاب کنید.']);
        }

        // A second tap, or a retry after a lost answer, must not book the debt twice.
        $lock = 'phone-due:' . company_id() . ':' . user_id() . ':' . $input['token'];

        if (Cache::add($lock, 1, now()->addDay())) {
            try {
                DB::transaction(fn () => $this->book($day, $name, (float) $input['amount'], $input['note'] ?? null, $category, $vendor));
            } catch (\Throwable $e) {
                Cache::forget($lock);

                throw $e;
            }
        }

        return $this->done($day, 'سررسید ثبت شد.');
    }

    public function move(Request $request, int $id): JsonResponse
    {
        $types = array_keys(array_filter([
            Document::BILL_TYPE => user()->can('update-purchases-bills'),
            Document::INVOICE_TYPE => user()->can('update-sales-invoices'),
        ]));
        abort_unless($types, 403);

        $document = Document::whereIn('type', $types)->accrued()->notPaid()->findOrFail($id);
        $day = $this->day($request);

        if ($day < substr($document->getRawOriginal('issued_at'), 0, 10)) {
            throw ValidationException::withMessages(['day' => 'سررسید نمی‌تواند پیش از تاریخ صدور ('
                . Jalali::format($document->issued_at, 'j F Y', true) . ') باشد.']);
        }

        if ($day !== substr($document->getRawOriginal('due_at'), 0, 10)) {
            // Not UpdateDocument: without the full desktop form it removes the attachment.
            DB::transaction(function () use ($document, $day) {
                $before = Jalali::format($document->due_at, 'Y/m/d', true);
                $document->update(['due_at' => $day . ' 00:00:00']);

                $this->dispatch(new CreateDocumentHistory($document, 0,
                    'تغییر سررسید از ' . $before . ' به ' . Jalali::format($document->due_at, 'Y/m/d', true)));
            });
        }

        return $this->done($day, 'تاریخ سررسید تغییر کرد.');
    }

    private function book(string $day, string $name, float $amount, ?string $note, Category $category, ?Contact $vendor): void
    {
        $currency = default_currency();
        $rate = currency($currency)?->getRate() ?: 1;

        // The phone shows and asks for tomans, also when the company books in rials.
        $amount = $currency === 'IRR' ? round($amount / DisplayScale::tomanPerRial()) : $amount;

        $vendor ??= $this->dispatch(new CreateContact([
            'company_id' => company_id(), 'type' => Contact::VENDOR_TYPE, 'name' => $name,
            'currency_code' => $currency, 'enabled' => 1, 'created_from' => 'sms-notifications::phone', 'created_by' => user_id(),
        ]));

        $bill = $this->dispatch(new CreateDocument([
            'company_id' => company_id(),
            'type' => Document::BILL_TYPE,
            'document_number' => app(DocumentNumber::class)->getNextNumber(Document::BILL_TYPE, $vendor),
            'status' => 'draft',
            'issued_at' => min($day, Date::now(DueCalendar::TZ)->toDateString()) . ' 00:00:00',
            'due_at' => $day . ' 00:00:00',
            'amount' => 0,
            'currency_code' => $currency,
            'currency_rate' => $rate,
            'category_id' => $category->id,
            'contact_id' => $vendor->id,
            'contact_name' => $vendor->name,
            'contact_email' => $vendor->email,
            'contact_tax_number' => $vendor->tax_number,
            'contact_phone' => $vendor->phone,
            'contact_address' => $vendor->address,
            'contact_city' => $vendor->city,
            'contact_state' => $vendor->state,
            'contact_zip_code' => $vendor->zip_code,
            'contact_country' => $vendor->country,
            'items' => [[
                'item_id' => Item::where('name', self::ITEM)->value('id'),
                'name' => self::ITEM, 'description' => $note, 'quantity' => 1, 'price' => $amount, 'tax_ids' => [],
            ]],
            'created_from' => 'sms-notifications::phone',
            'created_by' => user_id(),
        ]));

        // Drafts are not debts yet: only a received bill is in the calendar and the reminders.
        event(new DocumentReceived($bill));
    }

    /** The Jalali day, month and year picked on the phone as Y-m-d. */
    private function day(Request $request): string
    {
        $part = fn ($key) => (int) filter_var($request->input($key), FILTER_VALIDATE_INT);
        [$year, $month, $day] = [$part('year'), $part('month'), $part('date')];

        if ($year < 1380 || $year > 1470 || $month < 1 || $month > 12 || $day < 1 || $day > Jalali::monthLength($year, $month)) {
            throw ValidationException::withMessages(['day' => 'این روز در تقویم نیست؛ تاریخ را دوباره انتخاب کنید.']);
        }

        return Jalali::create($year, $month, $day)->toDateString();
    }

    /** "۱٬۵۰۰٬۰۰۰" as typed on a Persian keyboard to "1500000". */
    private function plainNumber($value): string
    {
        return is_scalar($value)
            ? str_replace([',', '٬', '،', ' ', '٫'], ['', '', '', '', '.'], Jalali::toLatinDigits((string) $value)) : '';
    }

    private function done(string $day, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'url' => route('sms-notifications.compact', ['tab' => 'dates', 'day' => $day]),
        ]);
    }
}
