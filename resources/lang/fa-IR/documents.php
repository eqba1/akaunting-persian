<?php

return [

    'edit_columns'              => 'ویرایش ستون‌ها',
    'empty_items'               => 'هیچ قلمی اضافه نکرده‌اید.',
    'grand_total'               => 'جمع کل',
    'accept_payment_online'     => 'پذیرش پرداخت آنلاین',
    'transaction'               => 'پرداختی به مبلغ :amount با استفاده از :account انجام شد.',
    'portal_transaction'        => 'پرداختی به مبلغ :amount با استفاده از :payment_method انجام شد.',
    'billing'                   => 'صورت‌حساب',
    'advanced'                  => 'پیشرفته',

    'item_price_hidden'         => 'این ستون در :type شما پنهان است.',

    'actions' => [
        'cancel'                => 'لغو',
    ],

    'invoice_detail' => [
        'marked'                => '<b>شما</b> این فاکتور را علامت‌گذاری کردید به عنوان',
        'services'              => 'خدمات',
        'another_item'          => 'قلم دیگر',
        'another_description'   => 'و شرح دیگر',
        'more_item'             => '+:count قلم بیشتر',
    ],

    'statuses' => [
        'draft'                 => 'پیش‌نویس',
        'sent'                  => 'ارسال‌شده',
        'expired'               => 'منقضی‌شده',
        'viewed'                => 'مشاهده‌شده',
        'approved'              => 'تأییدشده',
        'received'              => 'دریافت‌شده',
        'refused'               => 'ردشده',
        'restored'              => 'بازیابی‌شده',
        'reversed'              => 'برگشت‌خورده',
        'partial'               => 'پرداخت جزئی',
        'paid'                  => 'پرداخت‌شده',
        'pending'               => 'در انتظار',
        'invoiced'              => 'فاکتور صادرشده',
        'overdue'               => 'سررسید گذشته',
        'unpaid'                => 'پرداخت‌نشده',
        'cancelled'             => 'لغوشده',
        'voided'                => 'ابطال‌شده',
        'completed'             => 'تکمیل‌شده',
        'shipped'               => 'ارسال‌شده',
        'refunded'              => 'مسترد‌شده',
        'failed'                => 'ناموفق',
        'denied'                => 'رد‌شده',
        'processed'             => 'پردازش‌شده',
        'open'                  => 'باز',
        'closed'                => 'بسته',
        'billed'                => 'صورت‌حساب صادرشده',
        'delivered'             => 'تحویل‌شده',
        'returned'              => 'مرجوع‌شده',
        'drawn'                 => 'صادرشده',
        'not_billed'            => 'صورت‌حساب صادرنشده',
        'issued'                => 'صادرشده',
        'not_invoiced'          => 'فاکتور صادرنشده',
        'confirmed'             => 'تأییدشده',
        'not_confirmed'         => 'تأییدنشده',
        'active'                => 'فعال',
        'ended'                 => 'پایان‌یافته',
    ],

    'form_description' => [
        'companies'             => 'نشانی، لوگو و سایر اطلاعات شرکت خود را تغییر دهید.',
        'billing'               => 'جزئیات صورت‌حساب در سند شما نمایش داده می‌شود.',
        'advanced'              => 'دسته‌بندی را انتخاب کنید، پاورقی را اضافه یا ویرایش کنید و به :type خود پیوست اضافه کنید.',
        'attachment'            => 'دانلود فایل‌های پیوست‌شده به این :type',
    ],

    'slider' => [
        'create'            => ':user این :type را در تاریخ :date ایجاد کرد',
        'create_recurring'  => ':user این الگوی تکرارشونده را در تاریخ :date ایجاد کرد',
        'send'              => ':user این :type را در تاریخ :date ارسال کرد',
        'schedule'          => 'تکرار هر :interval :frequency از تاریخ :date',
        'children'          => ':count :type به‌صورت خودکار ایجاد شد',
        'cancel'            => ':user این :type را در تاریخ :date لغو کرد',
    ],

    'messages' => [
        'email_sent'            => 'ایمیل :type ارسال شد!',
        'restored'              => ':type بازیابی شد!',
        'marked_as'             => ':type به عنوان :status علامت‌گذاری شد!',
        'marked_sent'           => ':type به عنوان ارسال‌شده علامت‌گذاری شد!',
        'marked_paid'           => ':type به عنوان پرداخت‌شده علامت‌گذاری شد!',
        'marked_viewed'         => ':type به عنوان مشاهده‌شده علامت‌گذاری شد!',
        'marked_cancelled'      => ':type به عنوان لغوشده علامت‌گذاری شد!',
        'marked_received'       => ':type به عنوان دریافت‌شده علامت‌گذاری شد!',
    ],

    'recurring' => [
        'auto_generated'        => 'تولیدشده خودکار',

        'tooltip' => [
            'document_date'     => 'تاریخ :type به‌صورت خودکار بر اساس زمان‌بندی و تناوب :type تعیین می‌شود.',
            'document_number'   => 'شماره :type هنگام تولید هر :type تکرارشونده به‌صورت خودکار تعیین می‌شود.',
        ],
    ],

    'empty_attachments'         => 'هیچ فایلی به این :type پیوست نشده است.',
];
