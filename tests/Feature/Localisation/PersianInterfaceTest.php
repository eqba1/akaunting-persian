<?php

namespace Tests\Feature\Localisation;

use App\Models\Common\Report;
use App\Reports\BalanceSheet;
use App\Utilities\Jalali;
use Tests\Feature\FeatureTestCase;

class PersianInterfaceTest extends FeatureTestCase
{
    protected function usePersian(): void
    {
        app()->setLocale('fa-IR');

        setting()->set('localisation.calendar', Jalali::JALALI);
        setting()->set('localisation.persian_digits', false);
        setting()->save();

        Jalali::forget();
    }

    public function testTheLanguageIsRegisteredAsRightToLeft(): void
    {
        $this->usePersian();

        $this->assertSame('rtl', language()->direction());
        $this->assertSame('کالاها', trans_choice('general.items', 2));
    }

    public function testEveryEnglishLanguageFileHasAPersianCounterpart(): void
    {
        $en = array_map('basename', glob(lang_path('en-US/*.php')));
        $fa = array_map('basename', glob(lang_path('fa-IR/*.php')));

        $this->assertEmpty(array_diff($en, $fa), 'Some language files have no Persian version');
    }

    public function testNoPersianTranslationKeyIsMissing(): void
    {
        $flatten = function (array $a, string $prefix = '') use (&$flatten): array {
            $out = [];
            foreach ($a as $k => $v) {
                $key = $prefix === '' ? (string) $k : $prefix . '.' . $k;
                $out += is_array($v) ? $flatten($v, $key) : [$key => $v];
            }
            return $out;
        };

        $missing = [];

        foreach (glob(lang_path('en-US/*.php')) as $file) {
            $name = basename($file);
            $fa_file = lang_path('fa-IR/' . $name);

            $en_keys = $flatten(include $file);
            $fa_keys = file_exists($fa_file) ? $flatten(include $fa_file) : [];

            foreach (array_keys(array_diff_key($en_keys, $fa_keys)) as $key) {
                $missing[] = $name . ':' . $key;
            }
        }

        $this->assertEmpty($missing, 'Missing Persian keys: ' . implode(', ', array_slice($missing, 0, 20)));
    }

    public function testReportsRenderPersianHeadingsAndJalaliPeriods(): void
    {
        $this->usePersian();

        $report = Report::create([
            'company_id' => company_id(),
            'class' => BalanceSheet::class,
            'name' => 'ترازنامه',
            'description' => 'آزمون',
            'settings' => ['period' => 'monthly'],
            'created_from' => 'core::test',
            'created_by' => $this->user->id,
        ]);

        $class = new BalanceSheet($report);

        // Section headings come from the Persian language file.
        $this->assertSame('دارایی‌ها', $class->tables[BalanceSheet::ASSETS]);
        $this->assertSame('بدهی‌ها', $class->tables[BalanceSheet::LIABILITIES]);
        $this->assertSame('حقوق صاحبان سهام', $class->tables[BalanceSheet::EQUITY]);

        // Column labels are Jalali months, not Gregorian ones.
        $months = array_values(Jalali::months());

        foreach ($class->dates as $date) {
            $matched = false;

            foreach ($months as $month) {
                if (str_contains($date, $month)) {
                    $matched = true;
                    break;
                }
            }

            $this->assertTrue($matched, "Period label '{$date}' is not a Jalali month");
        }
    }

    public function testTheFinancialYearRunsFromNowruzUnderPersianSettings(): void
    {
        $this->usePersian();

        $report = Report::create([
            'company_id' => company_id(),
            'class' => BalanceSheet::class,
            'name' => 'ترازنامه',
            'description' => 'آزمون',
            'settings' => ['period' => 'yearly'],
            'created_from' => 'core::test',
            'created_by' => $this->user->id,
        ]);

        $class = new BalanceSheet($report);

        [$start, $end] = $class->getStartAndEndDates($class->year);

        // 1 Farvardin always falls on 20 or 21 March.
        $this->assertSame('03', $start->format('m'));
        $this->assertContains($start->format('d'), ['20', '21']);
    }

    public function testDefaultCurrencyIsTomanAndTheRialHasNoSubunit(): void
    {
        // The runtime default follows the current company (Overrider rewrites it),
        // so assert the value this fork ships for new companies instead.
        $this->assertSame('IRT', config('setting.fallback.default.currency'));

        $irr = config('money.currencies.IRR');

        // Values may arrive as ints when sourced from the currencies table.
        $this->assertSame(0, (int) $irr['precision']);
        $this->assertSame(1, (int) $irr['subunit']);
        $this->assertSame('ریال', $irr['symbol']);
        $this->assertFalse((bool) $irr['symbol_first']);
    }

    public function testVazirmatnIsSelfHostedAndReferencedByLayouts(): void
    {
        $this->assertFileExists(public_path('vendor/vazirmatn/css/vazirmatn.css'));
        $this->assertFileExists(public_path('vendor/vazirmatn/fonts/Vazirmatn-Regular.woff2'));

        $head = file_get_contents(resource_path('views/components/layouts/admin/head.blade.php'));

        $this->assertStringContainsString('vazirmatn/css/vazirmatn.css', $head);
        $this->assertStringContainsString('css/persian.css', $head);
    }
}
