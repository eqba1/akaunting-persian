<?php

return [

    'next'    => 'بعدی',
    'refresh' => 'تازه سازی',

    'steps' => [
        'requirements' => 'لطفاً از ارائه دهنده سرویس میزبانی خود بخواهید که ایراد را بر طرف کند!',
        'language'     => 'گام 1/3: انتخاب زبان',
        'database'     => 'مرحله 2/3: راه اندازی پایگاه داده',
        'settings'     => 'مرحله 3/3: شرکت و مدیریت اطلاعات',
    ],

    'language' => [
        'select' => 'انتخاب زبان',
    ],

    'requirements' => [
        'enabled'    => ':feature باید فعال باشد!',
        'disabled'   => ':feature باید غیر فعال باشد!',
        'extension'  => ':extension نیاز است افزونه نصب و بارگذاری شود!',
        'directory'  => ':directory باید فابل نوشتن باشد!',
        'executable' => 'فایل اجرایی PHP CLI تعریف نشده یا کار نمی کند یا نسخه آن :php_version یا بالاتر نیست! لطفاً از میزبان خود بخواهید متغیر محیطی PHP_BINARY یا PHP_PATH را به درستی تنظیم کند.',
        'npm'        => '<b>فایل‌های جاوااسکریپت یافت نشد!</b> <br><br><span>باید دستورهای <em class="underline">npm install</em> و <em class="underline">npm run dev</em> را اجرا کنید.</span>',
    ],

    'database' => [
        'hostname' => 'نام میزبان',
        'username' => 'نام کاربری',
        'password' => 'رمز عبور',
        'name'     => 'پایگاه داده',
    ],

    'settings' => [
        'company_name'   => 'نام شرکت',
        'company_email'  => 'ایمیل شرکت',
        'admin_email'    => 'ایمیل مدیر',
        'admin_password' => 'کلمه عبور مدیر',
    ],

    'error' => [
        'php_version' => 'خطا: از میزبان خود بخواهید که از PHP نسخهٔ :php_version یا بالاتر برای HTTP و CLI استفاده کند.',
        'connection'  => 'خطا: نمی تواند به پایگاه داده وصل شد! لطفا اطلاعات صحیح را وارد کنید.',
    ],

    'update' => [
        'core'   => 'نسخه جدید اکانتینگ منتشر شد! لطفا، جهت بروزرسانی اقدام کنید.',
        'module' => ':module  نسخه جدید اکانتینگ منتشر شد! لطفا، جهت بروزرسانی اقدام کنید.',
    ],

];
