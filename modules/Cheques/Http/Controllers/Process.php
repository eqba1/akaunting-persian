<?php

namespace Modules\Cheques\Http\Controllers;

use App\Abstracts\Http\Controller;
use Modules\Cheques\Models\Cheque;

/**
 * Treasury process map (image 1 of the Sepidar reference).
 */
class Process extends Controller
{
    public function index()
    {
        $counts = Cheque::selectRaw('direction, status, COUNT(*) as total')
            ->groupBy('direction', 'status')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->direction . '.' . $row->status => (int) $row->total]);

        return view('cheques::process.index', compact('counts'));
    }
}
