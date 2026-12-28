<?php

namespace Tests\Feature\Localisation;

use App\Abstracts\Import;
use App\Utilities\Jalali;
use Maatwebsite\Excel\Concerns\ToModel;
use Tests\Feature\FeatureTestCase;

class JalaliImportTest extends FeatureTestCase
{
    protected function useCalendar(string $calendar): void
    {
        setting()->set('localisation.calendar', $calendar);
        setting()->save();

        Jalali::forget();
    }

    /**
     * A minimal concrete importer, since Import is abstract.
     */
    protected function importer(): Import
    {
        return new class() extends Import implements ToModel {
            public function model(array $row)
            {
                return null;
            }

            public function rules(): array
            {
                return [];
            }
        };
    }

    protected function prepare(array $row): array
    {
        return $this->importer()->map($row);
    }

    public function testItConvertsJalaliDatesFromASpreadsheet(): void
    {
        $this->useCalendar(Jalali::JALALI);

        $row = $this->prepare(['issued_at' => '1405-06-05', 'due_at' => '1405/06/15']);

        $this->assertStringStartsWith('2026-08-27', $row['issued_at']);
        $this->assertStringStartsWith('2026-09-06', $row['due_at']);
    }

    public function testItStillAcceptsGregorianSpreadsheets(): void
    {
        $this->useCalendar(Jalali::JALALI);

        // An existing Gregorian export must keep importing unchanged.
        $row = $this->prepare(['issued_at' => '2026-08-27', 'paid_at' => '2025-01-15']);

        $this->assertStringStartsWith('2026-08-27', $row['issued_at']);
        $this->assertStringStartsWith('2025-01-15', $row['paid_at']);
    }

    public function testItAcceptsPersianDigitsInASpreadsheet(): void
    {
        $this->useCalendar(Jalali::JALALI);

        $row = $this->prepare(['issued_at' => '۱۴۰۵/۰۶/۰۵']);

        $this->assertStringStartsWith('2026-08-27', $row['issued_at']);
    }

    public function testGregorianCalendarImportIsUnchanged(): void
    {
        $this->useCalendar(Jalali::GREGORIAN);

        $row = $this->prepare(['issued_at' => '2026-08-27']);

        $this->assertStringStartsWith('2026-08-27', $row['issued_at']);
    }
}
