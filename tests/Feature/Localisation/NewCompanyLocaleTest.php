<?php

namespace Tests\Feature\Localisation;

use App\Jobs\Common\CreateCompany;
use Illuminate\Support\Facades\DB;
use Tests\Feature\FeatureTestCase;

class NewCompanyLocaleTest extends FeatureTestCase
{
    protected function company(): int
    {
        return $this->dispatch(new CreateCompany([
            'name' => 'تازه', 'email' => 'new@example.test', 'currency' => 'IRT', 'locale' => 'fa-IR', 'enabled' => '1',
        ]))->id;
    }

    protected function title(int $company_id): ?string
    {
        return DB::table('settings')->where('company_id', $company_id)->where('key', 'invoice.title')->value('value');
    }

    public function testAPersianCompanyIsSeededInPersian(): void
    {
        $id = $this->company();

        $this->assertSame('فاکتور', $this->title($id));
        $this->assertSame([], DB::table('reports')->where('company_id', $id)->pluck('name')->filter(fn ($name) => preg_match('/[A-Za-z]/', $name))->all());
    }

    public function testExistingPersianCompaniesGetThePersianTitleUnlessTheyChoseOne(): void
    {
        $id = $this->company();
        $migration = require database_path('migrations/2026_12_28_000001_persian_invoice_title.php');

        foreach (['Invoice' => 'فاکتور', 'Tax Invoice' => 'Tax Invoice'] as $stored => $expected) {
            DB::table('settings')->where('company_id', $id)->where('key', 'invoice.title')->update(['value' => $stored]);
            $migration->up();
            $this->assertSame($expected, $this->title($id));
        }
    }
}
