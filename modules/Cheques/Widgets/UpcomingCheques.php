<?php

namespace Modules\Cheques\Widgets;

use App\Abstracts\Widget;
use Modules\Cheques\Support\Due;

class UpcomingCheques extends Widget
{
    public $default_name = 'cheques::general.widget.name';

    public $description = 'cheques::general.widget.description';

    public function show()
    {
        $days = (int) setting('cheques.reminder_days', 3);

        $cheques = Due::upcoming(max($days, 7))->take(10)->get();

        return $this->view('cheques::widgets.upcoming', compact('cheques'));
    }
}
