<?php

return [

    // Random part of an invoice number: prefix (from the invoice settings) + this many digits.
    'digits' => [
        'default' => 8,
        'min' => 6,
        'max' => 12,
    ],

    // Draws before giving up. With 8 digits and even a million invoices, the chance that 100 draws in a
    // row are all taken is (10^6 / 10^8)^100 — never in practice; hitting the limit means the digits are too few.
    'max_attempts' => 100,

];
