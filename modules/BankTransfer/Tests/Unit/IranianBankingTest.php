<?php

namespace Modules\BankTransfer\Tests\Unit;

use Modules\BankTransfer\Support\IranianBanking;
use PHPUnit\Framework\TestCase;

class IranianBankingTest extends TestCase
{
    /** Builds a valid Sheba independently of the implementation (bcmath over the whole number). */
    public static function sheba(string $bban): string
    {
        $check = 98 - (int) bcmod($bban . '1827' . '00', '97');

        return 'IR' . str_pad((string) $check, 2, '0', STR_PAD_LEFT) . $bban;
    }

    public function testCardLuhn(): void
    {
        // 603799123456789 + check digit 3 (computed by hand: weighted sum 77).
        $this->assertTrue(IranianBanking::isValidCard('6037991234567893'));
        $this->assertFalse(IranianBanking::isValidCard('6037991234567894'));
        $this->assertFalse(IranianBanking::isValidCard('603799123456789'));
        $this->assertFalse(IranianBanking::isValidCard('60379912345678931'));
    }

    public function testPersianDigitsAndSeparatorsAreNormalised(): void
    {
        $this->assertSame('6037991234567893', IranianBanking::normalizeCard('۶۰۳۷-۹۹۱۲ ۳۴۵۶-۷۸۹۳'));
        $this->assertSame('6037991234567893', IranianBanking::normalizeCard('٦٠٣٧٩٩١٢٣٤٥٦٧٨٩٣'));
        $this->assertSame('12345678', IranianBanking::normalizeAccount('12.34-56 78'));
    }

    public function testShebaChecksum(): void
    {
        $valid = self::sheba('0120000000004567891234');

        $this->assertSame(26, strlen($valid));
        $this->assertTrue(IranianBanking::isValidSheba($valid));

        // One changed digit breaks the check.
        $broken = substr($valid, 0, 10) . ((int) $valid[10] + 1) % 10 . substr($valid, 11);
        $this->assertFalse(IranianBanking::isValidSheba($broken));

        $this->assertFalse(IranianBanking::isValidSheba('DE' . substr($valid, 2)));
        $this->assertFalse(IranianBanking::isValidSheba(substr($valid, 0, 25)));
    }

    public function testShebaNormalisationAcceptsSpacesLowercaseAndBareDigits(): void
    {
        $valid = self::sheba('0550000000000123456789');
        $spaced = strtolower(trim(chunk_split($valid, 4, ' ')));

        $this->assertSame($valid, IranianBanking::normalizeSheba($spaced));
        $this->assertSame($valid, IranianBanking::normalizeSheba(substr($valid, 2)));
        $this->assertSame($valid, IranianBanking::normalizeSheba(\App\Utilities\Jalali::toPersianDigits($valid)));
    }

    public function testAccountNumberRules(): void
    {
        $this->assertTrue(IranianBanking::isValidAccount('123456'));
        $this->assertFalse(IranianBanking::isValidAccount('12345'));
        $this->assertFalse(IranianBanking::isValidAccount('12a456'));
        $this->assertFalse(IranianBanking::isValidAccount(str_repeat('1', 27)));
    }
}
