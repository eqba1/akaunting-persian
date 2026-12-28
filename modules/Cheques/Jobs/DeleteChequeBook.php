<?php

namespace Modules\Cheques\Jobs;

use App\Abstracts\Job;
use App\Interfaces\Job\ShouldDelete;
use Exception;
use Modules\Cheques\Models\ChequeLeaf;

class DeleteChequeBook extends Job implements ShouldDelete
{
    public function handle(): bool
    {
        if ($this->model->leaves()->where('status', ChequeLeaf::USED)->exists()) {
            throw new Exception(trans('cheques::general.errors.book_in_use'));
        }

        \DB::transaction(function () {
            $this->model->leaves()->delete();
            $this->model->delete();
        });

        return true;
    }
}
