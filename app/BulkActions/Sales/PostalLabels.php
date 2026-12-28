<?php

namespace App\BulkActions\Sales;

use App\Abstracts\BulkAction;
use App\Jobs\Sale\DeletePostalLabel;
use App\Models\Sale\PostalLabel;
use App\Utilities\PostalLabels as Labels;

class PostalLabels extends BulkAction
{
    public $model = PostalLabel::class;

    public $text = 'postal_labels.postal_labels';

    public $path = [
        'group' => 'sales',
        // The controller resolves the class with ucfirst(type), so the type is the class name in camel case.
        'type' => 'postalLabels',
    ];

    public $actions = [
        'download' => [
            'icon'          => 'picture_as_pdf',
            'name'          => 'postal_labels.download_labels',
            'message'       => '',
            'permission'    => 'read-sales-postal-labels',
            'type'          => 'download',
        ],
        'delete' => [
            'icon'          => 'delete',
            'name'          => 'general.delete',
            'message'       => 'bulk_actions.message.delete',
            'permission'    => 'delete-sales-postal-labels',
        ],
    ];

    public function download($request)
    {
        $labels = PostalLabel::whereIn('id', $this->getSelectedInput($request))->orderBy('id')->get();

        return response()->download(Labels::storePdf($labels), Labels::fileName($labels))->deleteFileAfterSend();
    }

    public function destroy($request)
    {
        foreach ($this->getSelectedRecords($request) as $label) {
            try {
                $this->dispatch(new DeletePostalLabel($label));
            } catch (\Exception $e) {
                flash($e->getMessage())->error()->important();
            }
        }
    }
}
