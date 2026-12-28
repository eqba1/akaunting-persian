<?php

namespace Tests\Feature\Common;

use Illuminate\Support\Facades\DB;
use Tests\Feature\FeatureTestCase;

class RetirePaypalStandardMigrationTest extends FeatureTestCase
{
    protected function migration()
    {
        return require database_path('migrations/2026_09_13_000001_retire_paypal_standard.php');
    }

    public function testItDisablesEnabledPaypalRowsAndRollsBackOnlyThose(): void
    {
        $company_id = company_id();

        // An installation from before the module was removed has PayPal enabled; add a second company whose admin had already disabled it.
        $enabled_id = DB::table('modules')->insertGetId([
            'company_id' => $company_id, 'alias' => 'paypal-standard', 'enabled' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $disabled_id = DB::table('modules')->insertGetId([
            'company_id' => 777, 'alias' => 'paypal-standard', 'enabled' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $migration = $this->migration();
        $migration->up();

        $this->assertEquals(0, DB::table('modules')->where('id', $enabled_id)->value('enabled'));
        $this->assertSame(1, DB::table('module_histories')->where('description', $migration::MARKER)->count());

        // Idempotent.
        $migration->up();
        $this->assertSame(1, DB::table('module_histories')->where('description', $migration::MARKER)->count());

        $migration->down();

        $this->assertEquals(1, DB::table('modules')->where('id', $enabled_id)->value('enabled'));
        $this->assertEquals(0, DB::table('modules')->where('id', $disabled_id)->value('enabled'), 'a company that disabled PayPal itself must stay disabled');
        $this->assertSame(0, DB::table('module_histories')->where('description', $migration::MARKER)->count());
    }
}
