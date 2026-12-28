<?php

namespace Tests\Unit\View;

use App\View\Components\Layouts\Wizard\Scripts;
use Tests\TestCase;

class WizardFeaturedModulesTest extends TestCase
{
    public function testFeaturedMarketplaceCardsAreLocalizedForThePersianWizard(): void
    {
        app()->setLocale('fa-IR');

        $modules = (object) [
            'data' => [
                (object) ['slug' => 'double-entry', 'name' => 'Double-Entry', 'description' => 'Chart of Accounts', 'action' => '/apps/double-entry'],
                (object) ['slug' => 'estimates-quotes', 'name' => 'Estimates (Quotes)', 'description' => 'Create estimates', 'action' => '/apps/estimates-quotes'],
                (object) ['slug' => 'custom-fields', 'name' => 'Custom Fields', 'description' => 'Custom fields', 'action' => '/apps/custom-fields'],
                (object) ['slug' => 'inventory', 'name' => 'Inventory', 'description' => 'Inventory management', 'action' => '/apps/inventory'],
                (object) ['slug' => 'payroll', 'name' => 'Payroll', 'description' => 'Employee salaries', 'action' => '/apps/payroll'],
            ],
        ];

        $component = new class extends Scripts {
            public function localize($modules)
            {
                return $this->localizeFeaturedModules($modules);
            }
        };

        $localized = $component->localize($modules);
        $contents = collect($localized->data)->map(fn ($module) => $module->name . ' ' . $module->description)->implode(' ');

        $this->assertStringContainsString('حسابداری دوطرفه', $contents);
        $this->assertStringContainsString('پیش‌فاکتور و پیشنهاد قیمت', $contents);
        $this->assertStringContainsString('فیلدهای سفارشی', $contents);
        $this->assertStringContainsString('مدیریت موجودی', $contents);
        $this->assertStringContainsString('حقوق و دستمزد', $contents);
        $this->assertDoesNotMatchRegularExpression('/Double-Entry|Estimates \(Quotes\)|Custom Fields|Inventory|Payroll|Chart of Accounts|Employee salaries/', $contents);
        $this->assertSame('/apps/double-entry', $localized->data[0]->action);
        $this->assertSame('Double-Entry', $modules->data[0]->name, 'The cached marketplace response must not be mutated.');
    }

    public function testRemoteContentIsUntouchedOutsideThePersianLocale(): void
    {
        app()->setLocale('en-GB');
        $modules = (object) ['data' => [(object) ['slug' => 'inventory', 'name' => 'Inventory', 'description' => 'Inventory management']]];

        $component = new class extends Scripts {
            public function localize($modules)
            {
                return $this->localizeFeaturedModules($modules);
            }
        };

        $localized = $component->localize($modules);

        $this->assertSame('Inventory', $localized->data[0]->name);
        $this->assertSame('Inventory management', $localized->data[0]->description);
    }
}
