<?php
namespace Tests\Feature\Localisation;

use App\Models\Common\Report;
use App\Models\Setting\Currency;
use App\Utilities\PersianLabels;
use Tests\Feature\FeatureTestCase;

class StoredLabelsTest extends FeatureTestCase
{
    public function testEnglishSeedLabelsAreTranslatedWithoutChangingStoredValues(): void
    {
        app()->setLocale('fa-IR');
        $report = new Report(['name' => 'Income Summary', 'description' => 'Monthly income summary by category.']);
        $this->assertSame('خلاصه درآمد', $report->name);
        $this->assertSame('درآمد ماهیانه بر اساس دسته‌بندی.', $report->description);
        $this->assertSame('Income Summary', $report->getAttributes()['name']);
        $report->name = 'My custom report';
        $this->assertSame('My custom report', $report->name);
        $report->name = 'reports.balance_sheet';
        $this->assertSame('ترازنامه', $report->name);
        $currency = new Currency(['code' => 'IRT', 'name' => 'Iranian Toman']);
        $this->assertSame('تومان ایران', $currency->name);
        $this->assertSame('یورو', (new Currency(['code' => 'EUR', 'name' => config('money.currencies.EUR.name')]))->name);
        $this->assertSame(['cash' => 'نقدی', 'bank' => 'حواله بانکی'], PersianLabels::paymentMethods(['cash'=>'Cash', 'bank'=>'Bank Transfer']));
        app()->setLocale('en-GB');
        $this->assertSame('Iranian Toman', $currency->name);
    }
}
