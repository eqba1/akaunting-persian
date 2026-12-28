<?php

namespace Tests\Feature\Localisation;

use App\Http\Middleware\DateFormat;
use App\Utilities\Jalali;
use Illuminate\Http\Request;
use Tests\Feature\FeatureTestCase;

class JalaliDateInputTest extends FeatureTestCase
{
    protected function useCalendar(string $calendar): void
    {
        setting()->set('localisation.calendar', $calendar);
        setting()->save();

        Jalali::forget();
    }

    /**
     * Push a request through the middleware and read back a field.
     */
    protected function passThrough(array $input, string $field): ?string
    {
        $request = Request::create('/test', 'POST', $input);

        (new DateFormat())->handle($request, fn ($r) => $r);

        return $request->get($field);
    }

    public function testItStoresATypedJalaliDateAsGregorian(): void
    {
        $this->useCalendar(Jalali::JALALI);

        $stored = $this->passThrough(['issued_at' => '1405-06-05'], 'issued_at');

        $this->assertStringStartsWith('2026-08-27', $stored);
    }

    public function testItAcceptsPersianDigitsAndSlashes(): void
    {
        $this->useCalendar(Jalali::JALALI);

        $this->assertStringStartsWith('2026-08-27', $this->passThrough(['paid_at' => '۱۴۰۵/۰۶/۰۵'], 'paid_at'));
        $this->assertStringStartsWith('2026-03-21', $this->passThrough(['paid_at' => '1405/01/01'], 'paid_at'));
    }

    public function testItLeavesGregorianInputAlone(): void
    {
        $this->useCalendar(Jalali::JALALI);

        // Imports and API clients may still submit Gregorian; that must survive.
        $this->assertStringStartsWith('2026-08-27', $this->passThrough(['due_at' => '2026-08-27'], 'due_at'));
    }

    public function testItConvertsEveryHandledDateField(): void
    {
        $this->useCalendar(Jalali::JALALI);

        $fields = ['paid_at', 'due_at', 'issued_at', 'started_at', 'ended_at', 'expire_at'];

        foreach ($fields as $field) {
            $this->assertStringStartsWith(
                '2026-08-27',
                $this->passThrough([$field => '1405-06-05'], $field),
                "Field {$field} was not converted"
            );
        }
    }

    public function testItDoesNotTouchDatesWhenTheCalendarIsGregorian(): void
    {
        $this->useCalendar(Jalali::GREGORIAN);

        $this->assertStringStartsWith('2026-08-27', $this->passThrough(['issued_at' => '2026-08-27'], 'issued_at'));
    }

    public function testItRoundTripsThroughDisplayFormatting(): void
    {
        $this->useCalendar(Jalali::JALALI);
        setting()->set('localisation.persian_digits', false);
        setting()->save();

        $stored = $this->passThrough(['issued_at' => '1405-06-05'], 'issued_at');

        // What is stored must render back as the same Jalali date the user typed.
        $this->assertSame('1405-06-05', Jalali::format(\App\Utilities\Date::parse($stored), 'Y-m-d'));
    }
}
