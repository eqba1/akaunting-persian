<?php

return [

    // Receipts are stored on the non-public "local" disk and served only by authorised controllers.
    'receipt' => [
        'disk' => 'local',
        'directory' => 'bank-transfer/receipts',
        'max_kilobytes' => (int) env('BANK_TRANSFER_RECEIPT_MAX_KB', 5120),
        // Checked against the file content (finfo), not the client-supplied name or type.
        'mimetypes' => [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/pdf' => 'pdf',
        ],
    ],

    // How long a receipt link on a signed (not logged-in) invoice page stays valid.
    'signed_receipt_minutes' => 30,

];
