<?php

namespace Modules\SmsNotifications\Tests\Unit;

use Modules\SmsNotifications\Support\IranianMobile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IranianMobileTest extends TestCase
{
    public static function numbers(): array
    {
        return [
            'plain' => ['09121234567', '09121234567'],
            'Persian digits' => ['۰۹۱۲۱۲۳۴۵۶۷', '09121234567'],
            'Arabic digits' => ['٠٩١٢١٢٣٤٥٦٧', '09121234567'],
            'spaces and dashes' => ['0912 123-45 67', '09121234567'],
            '+98' => ['+989121234567', '09121234567'],
            '0098' => ['00989121234567', '09121234567'],
            '98' => ['989121234567', '09121234567'],
            'without leading zero' => ['9121234567', '09121234567'],
            'parentheses and dots' => ['(0912) 123.4567', '09121234567'],
            'landline' => ['02112345678', null],
            'too short' => ['0912123456', null],
            'too long' => ['091212345678', null],
            'letters' => ['0912abc4567', null],
            'foreign' => ['+14155550123', null],
            'empty' => ['', null],
            'null' => [null, null],
        ];
    }

    #[DataProvider('numbers')]
    public function testNormalize(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, IranianMobile::normalize($input));
    }

    public function testMaskKeepsOnlyPrefixAndLastDigits(): void
    {
        $this->assertSame('0912•••4567', IranianMobile::mask('09121234567'));
    }
}
