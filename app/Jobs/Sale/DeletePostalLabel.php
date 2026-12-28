<?php

namespace App\Jobs\Sale;

use App\Abstracts\Job;
use App\Interfaces\Job\ShouldDelete;

class DeletePostalLabel extends Job implements ShouldDelete
{
    public function handle(): bool
    {
        \DB::transaction(function () {
            $this->model->delete();
        });

        return true;
    }
}
