<?php

namespace Modules\Cheques\Jobs;

use App\Abstracts\Job;
use App\Interfaces\Job\ShouldDelete;
use Exception;
use Modules\Cheques\Models\ChequeLeaf;

/**
 * C-08 / K-03: void (ابطال) an unused leaf. The leaf stays for the archive.
 */
class VoidLeaf extends Job implements ShouldDelete
{
    public function handle(): ChequeLeaf
    {
        if ($this->model->status !== ChequeLeaf::UNUSED) {
            throw new Exception(trans('cheques::general.errors.leaf_unavailable'));
        }

        $this->model->update(['status' => ChequeLeaf::VOID]);

        return $this->model;
    }
}
