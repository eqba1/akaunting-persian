<?php

namespace Tests\Feature\Reports;

use App\Models\Common\Report;
use App\Models\Document\Document;
use App\Reports\BalanceSheet;
use Tests\Feature\FeatureTestCase;

class BalanceSheetTest extends FeatureTestCase
{
    protected function makeReport(array $settings = ['period' => 'quarterly']): BalanceSheet
    {
        $report = Report::create([
            'company_id' => company_id(),
            'class' => BalanceSheet::class,
            'name' => 'Balance Sheet',
            'description' => 'Test balance sheet',
            'settings' => $settings,
            'created_from' => 'core::test',
            'created_by' => $this->user->id,
        ]);

        return new BalanceSheet($report);
    }

    protected function seedActivity(): void
    {
        // An unpaid invoice creates a receivable; an unpaid bill creates a payable.
        Document::factory()->invoice()->create([
            'company_id' => $this->company->id,
            'status' => 'sent',
            'amount' => 1000,
            'issued_at' => now()->startOfMonth(),
        ]);

        Document::factory()->bill()->create([
            'company_id' => $this->company->id,
            'status' => 'received',
            'amount' => 400,
            'issued_at' => now()->startOfMonth(),
        ]);
    }

    public function testItProducesTheThreeStandardSections(): void
    {
        $class = $this->makeReport();

        $this->assertSame(
            [BalanceSheet::ASSETS, BalanceSheet::LIABILITIES, BalanceSheet::EQUITY],
            array_keys($class->tables)
        );
    }

    public function testAssetsEqualLiabilitiesPlusEquityWithNoActivity(): void
    {
        $class = $this->makeReport();

        $this->assertNotEmpty($class->dates);

        foreach ($class->dates as $date) {
            $this->assertEqualsWithDelta(
                $class->total_assets[$date],
                $class->total_liabilities_and_equity[$date],
                0.01,
                "Balance sheet did not balance for {$date}"
            );
        }
    }

    public function testAssetsEqualLiabilitiesPlusEquityWithActivity(): void
    {
        $this->seedActivity();

        $class = $this->makeReport();

        foreach ($class->dates as $date) {
            $this->assertEqualsWithDelta(
                $class->total_assets[$date],
                $class->total_liabilities_and_equity[$date],
                0.01,
                "Balance sheet did not balance for {$date}"
            );
        }
    }

    public function testItBalancesAcrossEveryPeriodGranularity(): void
    {
        $this->seedActivity();

        foreach (['monthly', 'quarterly', 'yearly'] as $period) {
            $class = $this->makeReport(['period' => $period]);

            foreach ($class->dates as $date) {
                $this->assertEqualsWithDelta(
                    $class->total_assets[$date],
                    $class->total_liabilities_and_equity[$date],
                    0.01,
                    "Balance sheet did not balance for {$date} at {$period} granularity"
                );
            }
        }
    }

    public function testEveryLineItemIsPresent(): void
    {
        $class = $this->makeReport();

        $this->assertArrayHasKey(BalanceSheet::RECEIVABLES, $class->row_names[BalanceSheet::ASSETS]);
        $this->assertArrayHasKey(BalanceSheet::PAYABLES, $class->row_names[BalanceSheet::LIABILITIES]);
        $this->assertArrayHasKey(BalanceSheet::TAX_PAYABLE, $class->row_names[BalanceSheet::LIABILITIES]);
        $this->assertArrayHasKey(BalanceSheet::OPENING_BALANCE, $class->row_names[BalanceSheet::EQUITY]);
        $this->assertArrayHasKey(BalanceSheet::RETAINED_EARNINGS, $class->row_names[BalanceSheet::EQUITY]);
    }

    public function testItRendersWithoutErrors(): void
    {
        $this->seedActivity();

        $report = Report::create([
            'company_id' => company_id(),
            'class' => BalanceSheet::class,
            'name' => 'Rendered Balance Sheet',
            'description' => 'Render coverage',
            'settings' => ['period' => 'quarterly'],
            'created_from' => 'core::test',
            'created_by' => $this->user->id,
        ]);

        $this->loginAs()
            ->get(route('reports.show', $report->id))
            ->assertOk()
            ->assertSeeText('Rendered Balance Sheet')
            ->assertSeeText(trans('reports.total_assets'))
            ->assertSeeText(trans('reports.total_liabilities_and_equity'));
    }

    public function testItExportsTotalsInTheArrayPayload(): void
    {
        $class = $this->makeReport();

        $data = $class->array();

        $this->assertArrayHasKey('total_assets', $data);
        $this->assertArrayHasKey('total_liabilities', $data);
        $this->assertArrayHasKey('total_equity', $data);
        $this->assertArrayHasKey('total_liabilities_and_equity', $data);
    }
}
