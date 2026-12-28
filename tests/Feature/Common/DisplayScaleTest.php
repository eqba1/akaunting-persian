<?php
namespace Tests\Feature\Common;

use App\Models\Auth\Role;
use App\Utilities\DisplayScale;
use Tests\Feature\FeatureTestCase;

class DisplayScaleTest extends FeatureTestCase
{
    public function testScaleIsSavedAndInvalidValuesAreRejected(): void
    {
        $this->loginAs();
        $this->withExceptionHandling();
        $this->post(route('dashboards.display-scale'), ['scale' => 1000000])->assertRedirect();
        $this->assertSame(1000000, DisplayScale::divisor());
        $this->assertDatabaseHas('settings', [
            'company_id' => $this->company->id,
            'key' => 'localisation.display_scale',
            'value' => '1000000',
        ]);
        $this->postJson(route('dashboards.display-scale'), ['scale' => 0])->assertStatus(422);
        $this->assertSame(1000000, DisplayScale::divisor());
    }

    public function testUserWithoutDashboardUpdatePermissionCannotChangeScale(): void
    {
        $restricted = user_model_class()::create([
            'name' => 'Restricted scale user',
            'email' => 'restricted-scale@example.test',
            'password' => bcrypt('password'),
            'locale' => 'en-GB',
            'enabled' => true,
            'landing_page' => 'dashboard',
            'created_from' => 'core::test',
        ]);
        $restricted->companies()->attach($this->company->id);
        $restricted->roles()->attach(Role::where('name', 'accountant')->firstOrFail()->id);

        setting()->set('localisation.display_scale', 1);
        setting()->save();

        $this->loginAs($restricted);
        $this->withExceptionHandling();
        $this->postJson(route('dashboards.display-scale'), ['scale' => 1000])->assertForbidden();
        $this->assertSame(1, DisplayScale::divisor());
    }

    public function testFormattingChangesDisplayOnly(): void
    {
        $amount = money(19000000, 'IRT');
        $before = $amount->getAmount();
        foreach ([1000 => '19,000', 1000000 => '19', 1000000000 => '0.019'] as $scale => $number) {
            setting()->set('localisation.display_scale', $scale);
            $formatted = \App\Utilities\Jalali::toLatinDigits(DisplayScale::format($amount));
            $this->assertStringContainsString($number, $formatted);
            $this->assertSame($before, $amount->getAmount());
        }
        setting()->set('localisation.display_scale', 1);
        $this->assertSame($amount->format(), DisplayScale::format($amount));
    }
}
