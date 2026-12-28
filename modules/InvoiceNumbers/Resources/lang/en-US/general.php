<?php

return [

    'name' => 'Random invoice numbers',
    'description' => 'Random invoice numbers that are never reused',

    'settings' => [
        'title' => 'Invoice numbers',
        'random' => 'Use random invoice numbers',
        'random_hint' => 'The prefix comes from the invoice settings, followed by a random number. No number is ever used twice, not even after an invoice is deleted. When off, numbers are sequential.',
        'digits' => 'Digits',
        'digits_hint' => 'From :min to :max digits.',
        'reserved' => 'Numbers used: :count',
        'save' => 'Save',
        'saved' => 'Invoice number settings saved.',
    ],

    'errors' => [
        'used' => 'This invoice number has already been used and cannot be used again.',
        'exhausted' => 'No free invoice number was found; increase the digits in the invoice number settings.',
    ],

];
