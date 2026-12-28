<?php

return [

    'whoops'        => 'آخ!',
    'hello'         => 'سلام!',
    'salutation'    => 'با احترام،<br>:company_name ',
    'subcopy'       => 'اگر شما هنگام کلیک کردن دکمه ":text" مشکل دارید ، آدرس URL را کپی کرده و در مرورگر وب خود بازنشانی کنید: [:url](:url)',
    'mark_read'     => 'علامت‌گذاری به عنوان خوانده‌شده',
    'mark_read_all' => 'علامت‌گذاری همه به عنوان خوانده‌شده',
    'empty'         => 'عالی، هیچ اعلانی ندارید!',
    'new_apps'      => ':app در دسترس است. <a href=":url">همین حالا ببینید</a>!',

    'update' => [

        'mail' => [
            'title'       => '⚠️ به‌روزرسانی در :domain ناموفق بود',
            'description' => 'به‌روزرسانی :alias از نسخه :current_version به :new_version در مرحله <strong>:step</strong> با پیام زیر ناموفق بود: :error_message',
        ],

        'slack' => [
            'description' => 'به‌روزرسانی در :domain ناموفق بود',
        ],
    ],

    'download' => [

        'completed' => [
            'title'       => 'دانلود آماده است',
            'description' => 'فایل از طریق پیوند زیر آماده دانلود است:',
        ],

        'failed' => [
            'title'       => 'دانلود ناموفق بود',
            'description' => 'به دلیل مشکل زیر امکان ایجاد فایل وجود نداشت:',
        ],
    ],

    'import' => [

        'completed' => [
            'title'       => 'درون‌ریزی تکمیل شد',
            'description' => 'درون‌ریزی تکمیل شد و رکوردها در پنل شما در دسترس است.',
        ],

        'failed' => [
            'title'       => 'درون‌ریزی ناموفق بود',
            'description' => 'به دلیل مشکلات زیر امکان درون‌ریزی فایل وجود نداشت:',
        ],
    ],

    'export' => [

        'completed' => [
            'title'       => 'برون‌ریزی آماده است',
            'description' => 'فایل برون‌ریزی از طریق پیوند زیر آماده دانلود است:',
        ],

        'failed' => [
            'title'       => 'برون‌ریزی ناموفق بود',
            'description' => 'به دلیل مشکل زیر امکان ایجاد فایل برون‌ریزی وجود نداشت:',
        ],
    ],

    'email' => [

        'invalid' => [
            'title'       => 'ایمیل نامعتبر :type',
            'description' => 'نشانی ایمیل :email نامعتبر گزارش شده و این شخص غیرفعال شده است. لطفاً پیام خطای زیر را بررسی و نشانی ایمیل را اصلاح کنید:',
        ],
    ],

    'menu' => [

        'download_completed' => [
            'title'       => 'دانلود آماده است',
            'description' => 'فایل <strong>:type</strong> شما آماده <a href=":url" target="_blank"><strong>دانلود</strong></a> است.',
        ],

        'download_failed' => [
            'title'       => 'دانلود ناموفق بود',
            'description' => 'به دلیل چند مشکل امکان ایجاد فایل وجود نداشت. جزئیات را در ایمیل خود ببینید.',
        ],

        'export_completed' => [
            'title'       => 'برون‌ریزی آماده است',
            'description' => 'فایل برون‌ریزی <strong>:type</strong> شما آماده <a href=":url" target="_blank"><strong>دانلود</strong></a> است.',
        ],

        'export_failed' => [
            'title'       => 'برون‌ریزی ناموفق بود',
            'description' => 'به دلیل چند مشکل امکان ایجاد فایل برون‌ریزی وجود نداشت. جزئیات را در ایمیل خود ببینید.',
        ],

        'import_completed' => [
            'title'       => 'درون‌ریزی تکمیل شد',
            'description' => '<strong>:type</strong> شما با <strong>:count</strong> داده با موفقیت درون‌ریزی شد.',
        ],

        'import_failed' => [
            'title'       => 'درون‌ریزی ناموفق بود',
            'description' => 'به دلیل چند مشکل امکان درون‌ریزی فایل وجود نداشت. جزئیات را در ایمیل خود ببینید.',
        ],

        'new_apps' => [
            'title'       => 'افزونه جدید',
            'description' => 'افزونه <strong>:name</strong> منتشر شد. برای مشاهده جزئیات <a href=":url">اینجا کلیک کنید</a>.',
        ],

        'invoice_new_customer' => [
            'title'       => 'فاکتور جدید',
            'description' => 'فاکتور <strong>:invoice_number</strong> ایجاد شد. برای مشاهده جزئیات و انجام پرداخت <a href=":invoice_portal_link">اینجا کلیک کنید</a>.',
        ],

        'invoice_remind_customer' => [
            'title'       => 'فاکتور سررسید گذشته',
            'description' => 'سررسید فاکتور <strong>:invoice_number</strong> در تاریخ <strong>:invoice_due_date</strong> بوده است. برای مشاهده جزئیات و انجام پرداخت <a href=":invoice_portal_link">اینجا کلیک کنید</a>.',
        ],

        'invoice_remind_admin' => [
            'title'       => 'فاکتور سررسید گذشته',
            'description' => 'سررسید فاکتور <strong>:invoice_number</strong> در تاریخ <strong>:invoice_due_date</strong> بوده است. برای مشاهده جزئیات <a href=":invoice_admin_link">اینجا کلیک کنید</a>.',
        ],

        'invoice_recur_customer' => [
            'title'       => 'فاکتور تکرارشونده جدید',
            'description' => 'فاکتور <strong>:invoice_number</strong> بر اساس چرخه تکرار شما ایجاد شد. برای مشاهده جزئیات و انجام پرداخت <a href=":invoice_portal_link">اینجا کلیک کنید</a>.',
        ],

        'invoice_recur_admin' => [
            'title'       => 'فاکتور تکرارشونده جدید',
            'description' => 'فاکتور <strong>:invoice_number</strong> بر اساس چرخه تکرار <strong>:customer_name</strong> ایجاد شد. برای مشاهده جزئیات <a href=":invoice_admin_link">اینجا کلیک کنید</a>.',
        ],

        'invoice_view_admin' => [
            'title'       => 'فاکتور مشاهده شد',
            'description' => '<strong>:customer_name</strong> فاکتور <strong>:invoice_number</strong> را مشاهده کرد. برای مشاهده جزئیات <a href=":invoice_admin_link">اینجا کلیک کنید</a>.',
        ],

        'revenue_new_customer' => [
            'title'       => 'پرداخت دریافت شد',
            'description' => 'از پرداخت شما برای فاکتور <strong>:invoice_number</strong> سپاسگزاریم. برای مشاهده جزئیات <a href=":invoice_portal_link">اینجا کلیک کنید</a>.',
        ],

        'invoice_payment_customer' => [
            'title'       => 'پرداخت دریافت شد',
            'description' => 'از پرداخت شما برای فاکتور <strong>:invoice_number</strong> سپاسگزاریم. برای مشاهده جزئیات <a href=":invoice_portal_link">اینجا کلیک کنید</a>.',
        ],

        'invoice_payment_admin' => [
            'title'       => 'پرداخت دریافت شد',
            'description' => ':customer_name پرداختی برای فاکتور <strong>:invoice_number</strong> ثبت کرد. برای مشاهده جزئیات <a href=":invoice_admin_link">اینجا کلیک کنید</a>.',
        ],

        'bill_remind_admin' => [
            'title'       => 'صورت‌حساب خرید سررسید گذشته',
            'description' => 'سررسید صورت‌حساب <strong>:bill_number</strong> در تاریخ <strong>:bill_due_date</strong> بوده است. برای مشاهده جزئیات <a href=":bill_admin_link">اینجا کلیک کنید</a>.',
        ],

        'bill_recur_admin' => [
            'title'       => 'صورت‌حساب خرید تکرارشونده جدید',
            'description' => 'صورت‌حساب <strong>:bill_number</strong> بر اساس چرخه تکرار <strong>:vendor_name</strong> ایجاد شد. برای مشاهده جزئیات <a href=":bill_admin_link">اینجا کلیک کنید</a>.',
        ],

        'invalid_email' => [
            'title'       => 'ایمیل نامعتبر :type',
            'description' => 'نشانی ایمیل <strong>:email</strong> نامعتبر گزارش شده و این شخص غیرفعال شده است. لطفاً نشانی ایمیل را بررسی و اصلاح کنید.',
        ],
    ],

    'messages' => [
        'mark_read'     => ':type این اعلان را خواند!',
        'mark_read_all' => ':type همه اعلان‌ها را خواند!',
    ],

    'browser' => [

        'firefox' => [
            'title'       => 'پیکربندی آیکون‌ها در فایرفاکس',
            'description' => '<span class="font-medium">اگر آیکون‌ها نمایش داده نمی‌شوند، لطفاً:</span> <br /> <span class="font-medium">به صفحه‌ها اجازه دهید به‌جای انتخاب‌های بالا، قلم خود را انتخاب کنند</span> <br /><br /> <span class="font-bold"> تنظیمات (Preferences) > Fonts > Advanced </span>',
        ],
    ],

];
