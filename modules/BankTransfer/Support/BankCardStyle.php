<?php

namespace Modules\BankTransfer\Support;

/**
 * Colours for the bank-card picture on the card-to-card form, matched on the bank's Persian name.
 * Only decoration: an unknown bank gets the project's purple.
 */
class BankCardStyle
{
    protected const GRADIENTS = [
        'ملت' => ['#c8102e', '#6d0718'],
        'ملی' => ['#1a3d7c', '#0c1d40'],
        'صادرات' => ['#1d4f91', '#0f2a52'],
        'سپه' => ['#e09a00', '#8a5a00'],
        'تجارت' => ['#1f5aa6', '#10305c'],
        'پاسارگاد' => ['#3a3a3a', '#111111'],
        'سامان' => ['#0a6cc2', '#063a6b'],
        'پارسیان' => ['#9b1b30', '#4f0d18'],
        'رفاه' => ['#0284c7', '#034a70'],
        'کشاورزی' => ['#2e7d32', '#154018'],
        'مسکن' => ['#e65100', '#7a2b00'],
        'اقتصاد نوین' => ['#6a1b9a', '#360d4f'],
        'آینده' => ['#6d4c41', '#3b2822'],
        'شهر' => ['#c62828', '#661414'],
        'رسالت' => ['#00897b', '#00453e'],
        'سینا' => ['#1565c0', '#0a3264'],
        'دی' => ['#00838f', '#00454b'],
        'توسعه تعاون' => ['#00695c', '#003630'],
        'پست' => ['#2e7d32', '#16421a'],
    ];

    protected const DEFAULT = ['#58508f', '#2c2848'];

    /** CSS background for the card picture. */
    public static function background(?string $bank_name): string
    {
        [$from, $to] = static::colors($bank_name);

        return 'linear-gradient(135deg, ' . $from . ' 0%, ' . $to . ' 100%)';
    }

    /** @return array{0: string, 1: string} */
    public static function colors(?string $bank_name): array
    {
        $name = trim(str_replace(['بانک', 'ي', 'ك'], ['', 'ی', 'ک'], (string) $bank_name));

        // Longest names first, so "اقتصاد نوین" is not taken for a shorter match.
        $keys = array_keys(self::GRADIENTS);
        usort($keys, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        foreach ($keys as $key) {
            if ($name !== '' && mb_strpos($name, $key) !== false) {
                return self::GRADIENTS[$key];
            }
        }

        return self::DEFAULT;
    }
}
