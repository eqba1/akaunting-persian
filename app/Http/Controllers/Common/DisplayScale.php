<?php
namespace App\Http\Controllers\Common;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class DisplayScale extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate(['scale' => ['required', 'integer', Rule::in(\App\Utilities\DisplayScale::VALUES)]]);
        setting()->set('localisation.display_scale', (int) $data['scale']);
        setting()->save();
        return redirect()->back();
    }
}
