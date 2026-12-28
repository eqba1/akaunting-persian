<?php

namespace App\View\Components\Layouts\Wizard;

use Akaunting\Money\Currency as MoneyCurrency;
use App\Abstracts\View\Component;
use App\Models\Common\Media;
use App\Models\Setting\Currency;
use App\Traits\Modules;
use Illuminate\Support\Str;

class Scripts extends Component
{
    use Modules;

    public $company;

    public $translations;

    public $currencies;

    public $currency_codes;

    public $modules;

    /**
     * Get the view / contents that represent the component.
     *
     * @return \Illuminate\Contracts\View\View|string
     */
    public function render()
    {
        $this->company = $this->getCompany();

        $this->translations = $this->getTransalations();

        $this->currencies = $this->getCurrencies();

        // Prepare codes
        $this->currency_codes = $this->getCurrencyCodes();

        $this->modules = config('marketplace.enabled', false)
            ? $this->localizeFeaturedModules($this->getFeaturedModules([
                'query' => [
                    'limit' => 5
                ]
            ]))
            : (object) ['data' => []];

        return view('components.layouts.wizard.scripts');
    }

    /**
     * Marketplace titles and descriptions are remote content and may arrive only in English.
     * Keep their identity, links and media intact while localising the known onboarding cards.
     */
    protected function localizeFeaturedModules($modules)
    {
        if (app()->getLocale() !== 'fa-IR' || ! is_object($modules) || ! isset($modules->data) || ! is_array($modules->data)) {
            return $modules;
        }

        $translations = trans('modules.wizard_featured');

        if (! is_array($translations)) {
            return $modules;
        }

        $localized = clone $modules;
        $localized->data = [];

        foreach ($modules->data as $index => $module) {
            if (! is_object($module)) {
                $localized->data[$index] = $module;

                continue;
            }

            $module = clone $module;

            $keys = array_filter([
                Str::slug((string) ($module->slug ?? '')),
                Str::slug((string) ($module->alias ?? '')),
                Str::slug((string) ($module->name ?? '')),
            ]);

            foreach ($keys as $key) {
                if (! isset($translations[$key])) {
                    continue;
                }

                $module->name = $translations[$key]['name'];
                $module->description = $translations[$key]['description'];

                break;
            }

            $localized->data[$index] = $module;
        }

        return $localized;
    }

    protected function getCompany()
    {
        $company = company();

        $company->financial_start = setting('localisation.financial_start');

        $logo_id = setting('company.logo');

        $logo = false;

        if ($logo_id) {
            $logo = Media::find($logo_id);

            if ($logo) {
                $logo->path = route('uploads.get', $logo->id);
            }
        }

        $company->logo = $logo;

        return $company;
    }

    /* Wizard page transactions */
    protected function getTransalations()
    {
        return [
            'company' => [
                'title' => trans_choice('general.companies', 1),
                'form_enter' => trans('general.form.enter'),
                'tax_number' => trans('general.tax_number'),
                'financial_start' => trans('settings.localisation.financial_start'),
                'address' => trans('settings.company.address'),
                'logo' => trans('settings.company.logo'),
                'skip' => trans('companies.skip_step'),
                'save' => trans('general.save'),
                'country' => trans_choice('general.countries', 1),
                'country_warning' => trans('companies.country_warning'),
                'country_immutable' => trans('companies.error.country_immutable'),
            ],

            'currencies' => [
                'title' => trans_choice('general.currencies', 2),
                'add_new' => trans('general.add_new'),
                'no_currency' => trans('currencies.no_currency'),
                'new_currency' => trans('currencies.new_currency'),
                'create_currency' => trans('currencies.create_currency'),
                'name' => trans('general.name'),
                'code' => trans('currencies.code'),
                'rate' => trans('currencies.rate'),
                'default' => trans('currencies.default'),
                'enabled' => trans('general.enabled'),
                'actions' =>  trans('general.actions') ,
                'yes' => trans('general.yes'),
                'no' => trans('general.no'),
                'edit' => trans('general.edit'),
                'delete' => trans('general.delete'),
                'save' => trans('general.save'),
                'precision' => trans('currencies.precision'),
                'symbol' => trans('currencies.symbol.symbol'),
                'position' => trans('currencies.symbol.position'),
                'decimal_mark' => trans('currencies.decimal_mark'),
                'thousands_separator' => trans('currencies.thousands_separator'),
                'previous' => trans('pagination.previous'),
                'next' => trans('pagination.next'),
                'delete_confirm' => trans('general.delete_confirm'),
                'cancel' => trans('general.cancel'),
            ],

            'finish' => [
                'title' => trans('modules.ready'),
                'recommended_apps' => config('marketplace.enabled', false) ? trans('modules.recommended_apps') : '',
                'no_apps' =>  trans('modules.no_apps'),
                'developer' => trans('modules.developer'),
                'from' => trans('general.from'),
                'apps_managing' =>  trans('modules.apps_managing'),
                'reviews' => trans('modules.tab.reviews'),
                'previous' => trans('companies.skip_step'),
                'go_to_dashboard' => trans('general.go_to_dashboard'),
                'create_first_invoice' => trans('general.create_first_invoice'),
                'error_message' => trans('errors.title.500'),
            ]
        ];
    }

    protected function getCurrencies()
    {
        $currencies = collect();

        Currency::all()->each(function ($currency) use (&$currencies) {
            $currency->default = default_currency() == $currency->code;

            $currencies->push($currency);
        });

        return $currencies;
    }

    protected function getCurrencyCodes()
    {
        $codes = [];
        $money_currencies = MoneyCurrency::getCurrencies();

        foreach ($money_currencies as $key => $item) {
            $codes[$key] = $key;
        }

        return $codes;
    }
}
