<?php

namespace App\Jobs\Sale;

use App\Abstracts\Job;
use App\Interfaces\Job\ShouldUpdate;
use App\Models\Sale\PostalLabel;
use App\Utilities\PostalLabels;

class UpdatePostalLabel extends Job implements ShouldUpdate
{
    public function handle(): PostalLabel
    {
        \DB::transaction(function () {
            $attributes = $this->request->only(array_merge(PostalLabel::SENDER_FIELDS, PostalLabel::RECEIVER_FIELDS, ['reference', 'notes', 'template']));

            if (array_key_exists('template', $attributes) && ! PostalLabels::isTemplate($attributes['template'])) {
                $attributes['template'] = null;
            }

            $this->model->update($attributes);
        });

        return $this->model;
    }
}
