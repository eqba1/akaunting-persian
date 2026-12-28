<?php

namespace Tests\Feature\Common;

use Tests\Feature\FeatureTestCase;

class AppsMarketplaceDisabledTest extends FeatureTestCase
{
    public function testMarketplacePagesAndActionsAreBlockedServerSide(): void
    {
        $this->withExceptionHandling();

        $this->loginAs()
            ->get(route('apps.home.index'))
            ->assertNotFound();

        $this->loginAs()
            ->get(route('apps.app.show', 'inventory'))
            ->assertNotFound();

        $this->loginAs()
            ->post(route('apps.install'), ['alias' => 'inventory'])
            ->assertNotFound();
    }

    public function testAdminMenuAndCompanyWizardExposeNoMarketplaceLink(): void
    {
        $marketplace = route('apps.home.index', ['company_id' => company_id()]);

        $this->loginAs()
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee($marketplace, false);

        $this->loginAs()
            ->get(route('wizard.finish.index'))
            ->assertOk()
            ->assertSee('var wizard_modules = {"data":[]};', false)
            ->assertDontSee(trans('modules.recommended_apps'))
            ->assertDontSee('/apps/', false);
    }
}
