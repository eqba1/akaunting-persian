<?php

return [

    'name' => 'Card to card',
    'description' => 'Card-to-card and bank transfers, recorded after review',
    'default_title' => 'Card to card / bank transfer',

    'customer' => [
        'intro' => 'Pick the destination bank, transfer the amount to that card and paste the text of your bank receipt below. The invoice is settled after the finance team reviews it.',
        'amount_due' => 'Amount due',
        'holder' => 'Account holder',
        'bank' => 'Bank',
        'card' => 'Card number',
        'account' => 'Account number',
        'sheba' => 'Sheba (IBAN)',
        'copy' => 'Copy',
        'copied' => 'Copied',
        'copy_failed' => 'Could not copy; select the text and copy it',
        'copy_label' => 'Copy :field',
        'form_title' => 'Report a payment',
        'submit' => 'Submit payment details',
        'receipt_text_placeholder' => 'Paste the bank SMS or online receipt here, e.g. amount, date, tracking number and source card.',
        'receipt_text_hint' => 'No image needed; just paste the receipt text.',
        'bank_prefix' => ':name Bank',
        'receipt_hint' => 'JPG/PNG image or PDF, up to :size KB',
        'history' => 'Payments reported for this invoice',
        'view_receipt' => 'View receipt',
        'unavailable' => 'Payments cannot be reported for this invoice right now.',
    ],

    'fields' => [
        'bank_account_id' => 'Destination account',
        'amount' => 'Amount transferred',
        'paid_at' => 'Transfer date',
        'payer_name' => 'Payer name',
        'reference' => 'Tracking number',
        'payer_card_last4' => 'Last 4 digits of source card',
        'receipt_text' => 'Receipt text',
        'receipt' => 'Receipt',
    ],

    'account_fields' => [
        'holder_name' => 'Account holder',
        'bank_name' => 'Bank',
        'card_number' => 'Card number',
        'account_number' => 'Account number',
        'sheba' => 'Sheba',
        'ledger_account_id' => 'Ledger account',
        'enabled' => 'Enabled',
        'sort' => 'Order',
    ],

    'validation' => [
        'card' => 'The card number is not valid (16 digits with a correct check digit).',
        'sheba' => 'The Sheba number is not valid (IR + 24 digits with correct check digits).',
        'account' => 'The account number must contain only 6 to 26 digits.',
    ],

    'statuses' => [
        'pending' => 'Awaiting review',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ],

    'events' => [
        'submitted' => 'Submitted',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'approve_refused' => 'Approval refused',
    ],

    'messages' => [
        'submitted' => 'Payment details submitted and awaiting review. The invoice is settled once accounts approve it.',
    ],

    'refused' => [
        'disabled' => 'This payment method is not available.',
        'pending' => 'Your payment report is awaiting review; a new one cannot be sent until it is decided.',
        'not_payable' => 'This invoice cannot be paid in its current status.',
        'nothing_due' => 'Nothing is due on this invoice.',
        'currency' => 'This invoice currency is not supported for card to card.',
        'account' => 'The destination account is not valid.',
        'exceeds_balance' => 'The amount is more than the invoice balance.',
        'receipt_required' => 'A receipt is required.',
        'receipt_type' => 'This receipt file type is not allowed.',
        'receipt_store' => 'The receipt could not be stored.',
    ],

    'review' => [
        'approved' => 'Payment approved and recorded.',
        'rejected' => 'Payment report rejected.',
    ],

    'review_refused' => [
        'already_approved' => 'Already approved; nothing was recorded again.',
        'already_rejected' => 'Already rejected.',
        'not_payable' => 'The invoice is not payable (paid, cancelled or currency changed); not approved.',
        'exceeds_balance' => 'The amount is more than the current balance; not approved.',
        'record_failed' => 'The accounting entry failed; not approved.',
    ],

    'settings' => [
        'title' => 'Card to card settings',
        'enabled' => 'Enabled',
        'name' => 'Title shown to customers',
        'instructions' => 'Instructions for customers',
        'receipt_required' => 'Require a receipt',
        'order' => 'Display order',
        'save' => 'Save settings',
        'saved' => 'Card to card settings saved.',
        'accounts_link' => 'Bank accounts (:count)',
        'submissions_link' => 'Reports awaiting review (:count)',
    ],

    'accounts' => [
        'title' => 'Card to card bank accounts',
        'new' => 'Add account',
        'edit' => 'Edit account',
        'save' => 'Save account',
        'delete' => 'Delete',
        'saved' => 'Bank account saved.',
        'empty' => 'No accounts yet.',
        'disabled' => 'Disabled',
    ],

    'submissions' => [
        'title' => 'Card to card payment reports',
        'empty' => 'Nothing here.',
        'invoice' => 'Invoice',
        'customer' => 'Customer',
        'details' => 'Details',
        'history' => 'History',
        'reviewer' => 'Reviewer',
        'note' => 'Note',
        'reject_note' => 'Reason (shown to the customer)',
        'approve' => 'Approve and record',
        'reject' => 'Reject',
        'receipt' => 'Receipt',
        'no_receipt' => 'No receipt uploaded.',
        'account' => 'Paid into',
        'at' => 'Time',
        'user' => 'User',
        'transaction' => 'Recorded transaction',
    ],

];
