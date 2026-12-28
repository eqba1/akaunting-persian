<?php

return [

    'options' => [
        'receipt' => 'Send receipt',
        'cheque' => 'Pay by cheque',
        'bank_transfer' => 'Bank transfer',
        'cash' => 'Cash',
    ],

    'hints' => [
        'receipt' => 'Card-to-card transfer with a receipt',
        'cheque' => 'Send the cheque details for review',
        'bank_transfer' => 'Send the transfer details for review',
        'cash' => 'Declare a cash payment for review',
    ],

    'admin' => [
        'title' => 'Customer payment methods',
        'description' => 'Choose how the customer may pay this invoice.',
        'undecided' => 'Choose and save the payment methods before sending this invoice. You may leave all of them unticked.',
        'none' => 'No payment method is offered to the customer.',
        'unavailable' => 'not enabled in the settings',
        'save' => 'Save payment methods',
        'saved' => 'Invoice payment methods saved.',
        'locked' => 'Payment methods of a paid or cancelled invoice cannot be changed.',
        'send_blocked' => 'Choose the payment methods of this invoice before sending it.',
    ],

    'cash' => [
        'title' => 'Cash payment',
        'description' => 'You record a cash payment and approve it once the money is received; customers do not see this option.',
        'expected_at' => 'Receipt date',
        'submit' => 'Record cash payment (awaiting receipt)',
        'declared' => 'Cash payment recorded. It is applied to the invoice when you approve it.',
        'approve' => 'Confirm cash received',
        'cancel' => 'Cancel cash payment',
    ],

    'review' => [
        'title' => 'Customer payment request',
        'submitted_at' => 'Submitted',
        'method' => 'Payment method',
        'amount' => 'Amount',
        'account' => 'Deposit account',
        'account_cheque' => 'Cheque holding account',
        'note' => 'Review note',
        'reject_note' => 'Reason (shown to the customer)',
        'approve' => 'Approve and record payment',
        'reject' => 'Reject',
        'approved' => 'Payment request approved and payment recorded.',
        'rejected' => 'Payment request rejected.',
        'cheque_hint' => 'Approving records the cheque as "in hand" in Receipts & Payments.',
        'no_account' => 'There is no enabled account in :currency; create one first.',
        'by_admin' => 'recorded by the seller',
        'open_card' => 'Review receipt and approve',
        'history' => 'Earlier requests',
    ],

    'badges' => [
        'receipt' => 'Receipt awaiting approval',
        'cheque' => 'Cheque awaiting approval',
        'bank_transfer' => 'Transfer awaiting approval',
        'cash' => 'Cash awaiting approval',
    ],

    'statuses' => [
        'pending' => 'Awaiting review',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ],

    'customer' => [
        'intro' => [
            'cheque' => 'Enter the cheque details. The payment is applied to the invoice after the seller approves it.',
            'bank_transfer' => 'After making the transfer, enter its details so the seller can review and approve it.',
            'cash' => 'If you paid or will pay in cash, declare it so the seller can review and approve it.',
        ],
        'pending_admin' => 'A :method payment of :amount awaits the seller\'s approval.',
        'payee_title' => 'Cheque payee',
        'payee_hint' => 'Register the cheque in Sayad to the payee below, then enter the cheque details.',
        'payee_name' => 'Full name',
        'payee_national_id' => 'National ID',
        'accounts_title' => 'Transfer to',
        'accounts_pick' => 'Pick a bank to see its account details.',
        'account_missing' => 'First pick the bank you transferred to.',
        'receipt_text_placeholder' => 'Paste the bank SMS or online receipt here, e.g. amount, date and tracking number.',
        'accounts_hint' => 'Transfer the amount to one of the accounts below, then enter the transfer details.',
        'holder' => 'Account holder',
        'bank' => 'Bank',
        'account_number' => 'Account number',
        'iban' => 'Sheba',
        'no_accounts' => 'The seller\'s account details are not set; please contact the seller.',
        'amount_due' => 'Amount due',
        'submit' => 'Send for review',
        'submit_receipt' => 'Submit payment',
        'pending' => 'Your payment request (:method, :amount) is awaiting the seller\'s approval.',
        'rejected' => 'Your previous request was rejected: :note',
        'history' => 'Your requests',
        'date_hint' => 'e.g. :example',
    ],

    'fields' => [
        'payment_method' => 'Payment method',
        'amount' => 'Amount',
        'paid_at' => 'Payment date',
        'due_at' => 'Cheque due date',
        'reference' => 'Tracking number',
        'cheque_number' => 'Cheque number',
        'sayad_id' => 'Sayad ID',
        'bank_name' => 'Bank',
        'owner_name' => 'Account holder',
        'payer_name' => 'Payer name',
        'account' => 'Destination account',
        'destination_account_id' => 'Destination account',
        'receipt_text' => 'Receipt text',
        'note' => 'Notes',
    ],

    'refused' => [
        'method' => 'This payment method is not offered on this invoice.',
        'not_payable' => 'This invoice cannot be paid in its current status.',
        'nothing_due' => 'Nothing is due on this invoice.',
        'pending' => 'A payment request is awaiting review; a new one cannot be sent until it is decided.',
        'account' => 'This account is not available for transfers; pick one of the accounts shown.',
        'exceeds_balance' => 'The amount is more than the invoice balance.',
        'already_approved' => 'This request was already approved.',
        'already_rejected' => 'This request was already rejected.',
        'record_failed' => 'The payment could not be recorded.',
    ],

    'submitted' => 'Payment request sent. It is applied to the invoice once the seller approves it.',

    // Removed gateways: labels of transactions recorded with them.
    'retired' => [
        'paypal' => 'PayPal (removed)',
        'zarinpal' => 'Zarinpal (removed)',
    ],

];
