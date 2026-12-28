<?php

namespace Modules\Cheques\Jobs;

use App\Abstracts\Job;
use App\Interfaces\Job\HasOwner;
use App\Interfaces\Job\HasSource;
use App\Interfaces\Job\ShouldCreate;
use Exception;
use Modules\Cheques\Models\ChequeBook;
use Modules\Cheques\Models\ChequeLeaf;

/**
 * K-01, K-02: a cheque book and its leaves.
 */
class CreateChequeBook extends Job implements HasOwner, HasSource, ShouldCreate
{
    public function handle(): ChequeBook
    {
        $count = (int) $this->request->get('leaves_count');
        $start = (string) $this->request->get('serial_start');

        if ($count < 1 || $count > 500 || ! ctype_digit($start)) {
            throw new Exception(trans('cheques::general.errors.book_fields'));
        }

        $sayad_ids = array_values(array_filter(preg_split('/[\s,]+/', (string) $this->request->get('sayad_ids', ''))));

        foreach ($sayad_ids as $sayad_id) {
            if (! preg_match('/^\d{16}$/', $sayad_id)) {
                throw new Exception(trans('cheques::general.errors.sayad_format'));
            }
        }

        \DB::transaction(function () use ($count, $start, $sayad_ids) {
            $this->model = ChequeBook::create([
                'company_id' => company_id(),
                'account_id' => $this->request->get('account_id'),
                'serial_start' => $start,
                'leaves_count' => $count,
                'received_at' => $this->request->get('received_at'),
                'description' => $this->request->get('description'),
                'created_from' => $this->request->get('created_from'),
                'created_by' => $this->request->get('created_by'),
            ]);

            for ($i = 0; $i < $count; $i++) {
                ChequeLeaf::create([
                    'company_id' => company_id(),
                    'book_id' => $this->model->id,
                    'serial_number' => ChequeLeaf::serialAt($start, $i),
                    'sayad_id' => $sayad_ids[$i] ?? null,
                    'status' => ChequeLeaf::UNUSED,
                    'created_from' => $this->request->get('created_from'),
                    'created_by' => $this->request->get('created_by'),
                ]);
            }
        });

        return $this->model;
    }
}
