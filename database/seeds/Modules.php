<?php

namespace Database\Seeds;

use App\Abstracts\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class Modules extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        Model::unguard();

        $this->create();

        Model::reguard();
    }

    private function create()
    {
        $company_id = $this->command->argument('company');

        // The company has no locale setting yet and module:install switches the application to the
        // locale it gets, which the seeds that run after this one keep using.
        $locale = app()->getLocale();

        Artisan::call('module:install', [
            'alias'     => 'offline-payments',
            'company'   => $company_id,
            'locale'    => $locale,
        ]);

        // Reviewed card-to-card payments; installed switched off.
        Artisan::call('module:install', [
            'alias'     => 'bank-transfer',
            'company'   => $company_id,
            'locale'    => $locale,
        ]);

        // Random, never-repeating invoice numbers; on for new companies.
        Artisan::call('module:install', [
            'alias'     => 'invoice-numbers',
            'company'   => $company_id,
            'locale'    => $locale,
        ]);

        // Customer SMS (Kavenegar); installed switched off, nothing is sent without a key.
        Artisan::call('module:install', [
            'alias'     => 'sms-notifications',
            'company'   => $company_id,
            'locale'    => $locale,
        ]);
    }
}
