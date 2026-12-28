<?php

namespace Modules\Cheques\Support;

use App\Utilities\Date;
use Modules\Cheques\Models\Cheque;

class Due
{
    /**
     * Open cheques due until today + $days (overdue ones included).
     */
    public static function upcoming(int $days)
    {
        return Cheque::with('contact')
            ->where(function ($query) {
                $query->where(fn ($q) => $q->where('direction', Cheque::RECEIVED)->whereIn('status', [Cheque::IN_HAND, Cheque::DEPOSITED]))
                    ->orWhere(fn ($q) => $q->where('direction', Cheque::ISSUED)->where('status', Cheque::OUTSTANDING));
            })
            ->whereDate('due_at', '<=', Date::today()->addDays($days)->toDateString())
            ->orderBy('due_at');
    }
}
