<?php

namespace Tests\Feature\Reports;

use App\Models\Banking\Transaction;
use App\Models\Common\Report;
use App\Reports\CashFlowStatement;
use Tests\Feature\FeatureTestCase;

class CashFlowStatementTest extends FeatureTestCase
{
    protected function makeReport(array $settings = ['period' => 'quarterly']): CashFlowStatement
    {
        $report = Report::create([
            'company_id' => company_id(),
            'class' => CashFlowStatement::class,
            'name' => 'Cash Flow Statement',
            'description' => 'Test cash flow',
            'settings' => $settings,
            'created_from' => 'core::test',
            'created_by' => $this->user->id,
        ]);

        return new CashFlowStatement($report);
    }

    protected function seedCashMovement(): void
    {
        Transaction::factory()->income()->create([
            'company_id' => $this->company->id,
            'amount' => 750,
            'paid_at' => now()->startOfMonth(),
        ]);

        Transaction::factory()->expense()->create([
            'company_id' => $this->company->id,
            'amount' => 250,
            'paid_at' => now()->startOfMonth(),
        ]);
    }

    public function testItProducesTheThreeActivitySections(): void
    {
        $class = $this->makeReport();

        $this->assertSame(
            [CashFlowStatement::OPERATING, CashFlowStatement::INVESTING, CashFlowStatement::FINANCING],
            array_keys($class->tables)
        );
    }

    public function testClosingCashIsOpeningCashPlusNetFlow(): void
    {
        $this->seedCashMovement();

        $class = $this->makeReport();

        $this->assertNotEmpty($class->dates);

        foreach ($class->dates as $date) {
            $this->assertEqualsWithDelta(
                $class->opening_cash[$date] + $class->net_cash_flow[$date],
                $class->closing_cash[$date],
                0.01,
                "Cash did not reconcile for {$date}"
            );
        }
    }

    public function testEachPeriodOpensWhereThePreviousOneClosed(): void
    {
        $this->seedCashMovement();

        $class = $this->makeReport(['period' => 'monthly']);

        $dates = $class->dates;

        for ($i = 1; $i < count($dates); $i++) {
            $this->assertEqualsWithDelta(
                $class->closing_cash[$dates[$i - 1]],
                $class->opening_cash[$dates[$i]],
                0.01,
                "Period {$dates[$i]} did not open where {$dates[$i - 1]} closed"
            );
        }
    }

    public function testItRecordsMovementInTheOperatingSection(): void
    {
        $this->seedCashMovement();

        $class = $this->makeReport(['period' => 'yearly']);

        $operating = $class->footer_totals[CashFlowStatement::OPERATING] ?? [];

        // 750 received less 250 paid.
        $this->assertEqualsWithDelta(500, array_sum($operating), 0.01);
    }

    public function testTransfersAreExcludedFromCashFlow(): void
    {
        $this->seedCashMovement();

        $before = array_sum($this->makeReport(['period' => 'yearly'])->net_cash_flow);

        // A transfer moves cash between own accounts, so the totals must not move.
        Transaction::factory()->income()->create([
            'company_id' => $this->company->id,
            'type' => Transaction::INCOME_TRANSFER_TYPE,
            'amount' => 5000,
            'paid_at' => now()->startOfMonth(),
        ]);

        Transaction::factory()->expense()->create([
            'company_id' => $this->company->id,
            'type' => Transaction::EXPENSE_TRANSFER_TYPE,
            'amount' => 5000,
            'paid_at' => now()->startOfMonth(),
        ]);

        $after = array_sum($this->makeReport(['period' => 'yearly'])->net_cash_flow);

        $this->assertEqualsWithDelta($before, $after, 0.01, 'Transfers changed the reported cash flow');
    }

    public function testItRendersWithoutErrors(): void
    {
        $this->seedCashMovement();

        $report = Report::create([
            'company_id' => company_id(),
            'class' => CashFlowStatement::class,
            'name' => 'Rendered Cash Flow',
            'description' => 'Render coverage',
            'settings' => ['period' => 'quarterly'],
            'created_from' => 'core::test',
            'created_by' => $this->user->id,
        ]);

        $this->loginAs()
            ->get(route('reports.show', $report->id))
            ->assertOk()
            ->assertSeeText('Rendered Cash Flow')
            ->assertSeeText(trans('reports.opening_cash'))
            ->assertSeeText(trans('reports.closing_cash'));
    }

    public function testItExportsCashTotalsInTheArrayPayload(): void
    {
        $class = $this->makeReport();

        $data = $class->array();

        $this->assertArrayHasKey('opening_cash', $data);
        $this->assertArrayHasKey('net_cash_flow', $data);
        $this->assertArrayHasKey('closing_cash', $data);
    }
}
