<?php

return [

    'payment_received'      => 'پرداخت دریافت شد',
    'payment_made'          => 'پرداخت انجام شد',
    'paid_by'               => 'پرداخت‌کننده',
    'paid_to'               => 'پرداخت به',
    'related_invoice'       => 'فاکتور مرتبط',
    'related_bill'          => 'صورت‌حساب خرید مرتبط',
    'recurring_income'      => 'درآمد تکرارشونده',
    'recurring_expense'     => 'هزینه تکرارشونده',
    'included_tax'          => 'مبلغ مالیات شامل‌شده',
    'connected'             => 'متصل',
    'connect_message'       => 'مالیات این :type در فرآیند اتصال محاسبه نشده است. مالیات‌ها قابل اتصال نیستند.',

    'form_description' => [
        'general'           => 'در اینجا می‌توانید اطلاعات کلی تراکنش مانند تاریخ، مبلغ، حساب، شرح و غیره را وارد کنید.',
        'assign_income'     => 'برای دقیق‌تر شدن گزارش‌ها، یک دسته‌بندی و مشتری انتخاب کنید.',
        'assign_expense'    => 'برای دقیق‌تر شدن گزارش‌ها، یک دسته‌بندی و تأمین‌کننده انتخاب کنید.',
        'other'             => 'یک شماره و مرجع وارد کنید تا تراکنش به سوابق شما مرتبط بماند.',
    ],

    'slider' => [
        'create'            => ':user این تراکنش را در تاریخ :date ایجاد کرد',
        'attachments'       => 'دانلود فایل‌های پیوست‌شده به این تراکنش',
        'create_recurring'  => ':user این الگوی تکرارشونده را در تاریخ :date ایجاد کرد',
        'schedule'          => 'تکرار هر :interval :frequency از تاریخ :date',
        'children'          => ':count تراکنش به‌صورت خودکار ایجاد شد',
        'connect'           => 'این تراکنش به :count تراکنش متصل است',
        'transfer_headline' => '<div> <span class="font-bold"> از: </span> :from_account </div> <div> <span class="font-bold"> به: </span> :to_account </div>',
        'transfer_desc'     => 'انتقال در تاریخ :date ایجاد شد.',
    ],

    'share' => [
        'income' => [
            'show_link'     => 'مشتری شما می‌تواند تراکنش را از این پیوند مشاهده کند',
            'copy_link'     => 'پیوند را کپی کنید و با مشتری خود به اشتراک بگذارید.',
        ],

        'expense' => [
            'show_link'     => 'تأمین‌کننده شما می‌تواند تراکنش را از این پیوند مشاهده کند',
            'copy_link'     => 'پیوند را کپی کنید و با تأمین‌کننده خود به اشتراک بگذارید.',
        ],
    ],

    'sticky' => [
        'description'       => 'شما در حال پیش‌نمایش نسخه وبی هستید که مشتری شما از پرداخت خواهد دید.',
    ],

    'messages' => [
        'update_document_transaction' => 'می‌توانید این تراکنش را به‌روزرسانی کنید. برای این کار به سند مربوطه بروید و آن را در همان‌جا ویرایش کنید.',
        'create_document_transaction_error' => 'این نقطه پایانی را نمی‌توان به یک سند اضافه کرد. از {{akaunting_url}}/documents/{{akaunting_document_id}}/transactions استفاده کنید',
        'update_document_transaction_error' => 'این نقطه پایانی را نمی‌توان برای یک سند به‌روزرسانی کرد. از {{akaunting_url}}/documents/{{akaunting_document_id}}/transactions/{akaunting_transaction_id} استفاده کنید',
        'delete_document_transaction_error' => 'این نقطه پایانی را نمی‌توان برای یک سند حذف کرد. از {{akaunting_url}}/documents/{{akaunting_document_id}}/transactions/{akaunting_transaction_id} استفاده کنید',
    ],

];
