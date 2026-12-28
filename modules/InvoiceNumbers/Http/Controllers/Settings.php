<?php

namespace Modules\InvoiceNumbers\Http\Controllers;

use App\Abstracts\Http\Controller;
use Modules\InvoiceNumbers\Http\Requests\Setting as Request;
use Modules\InvoiceNumbers\Support\InvoiceNumberSettings;

class Settings extends Controller
{
    public function edit()
    {
        return redirect()->route('settings.invoice.edit');
    }

    public function update(Request $request)
    {
        setting()->set([
            InvoiceNumberSettings::PREFIX . 'random' => $request->boolean('random') ? '1' : '0',
            InvoiceNumberSettings::PREFIX . 'digits' => (string) (int) $request->input('digits'),
        ]);

        setting()->save();

        flash(trans('invoice-numbers::general.settings.saved'))->success();

        return redirect()->route('settings.invoice.edit');
    }
}
