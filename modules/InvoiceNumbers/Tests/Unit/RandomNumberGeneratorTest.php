<?php

namespace Modules\InvoiceNumbers\Tests\Unit;

use Modules\InvoiceNumbers\Exceptions\NumberSpaceExhausted;
use Modules\InvoiceNumbers\Support\RandomNumberGenerator;
use Modules\InvoiceNumbers\Tests\Support\SequenceNumberSource;
use PHPUnit\Framework\TestCase;

class RandomNumberGeneratorTest extends TestCase
{
    public function testNumberHasThePrefixAndExactlyTheRequestedDigits(): void
    {
        $generator = new RandomNumberGenerator(new SequenceNumberSource([42]));

        $this->assertSame('INV-00000042', $generator->generate('INV-', 8, fn () => false));
    }

    public function testTakenNumbersAreSkipped(): void
    {
        $generator = new RandomNumberGenerator(new SequenceNumberSource([7, 7, 8]));
        $taken = ['INV-000007'];

        $this->assertSame('INV-000008', $generator->generate('INV-', 6, fn (string $number) => in_array($number, $taken, true)));
    }

    public function testDrawsStayWithinTheDigitRange(): void
    {
        $source = new SequenceNumberSource([5]);
        $generator = new RandomNumberGenerator($source);

        $generator->generate('', 6, fn () => false);

        $this->assertSame([[0, 999999]], $source->ranges);
    }

    public function testGivesUpClearlyWhenEveryDrawIsTaken(): void
    {
        $generator = new RandomNumberGenerator(new SequenceNumberSource(array_fill(0, 100, 3)));

        $this->expectException(NumberSpaceExhausted::class);

        $generator->generate('INV-', 6, fn () => true);
    }

    public function testRealSourceDoesNotRepeatInPractice(): void
    {
        $generator = new RandomNumberGenerator();
        $seen = [];

        for ($i = 0; $i < 200; $i++) {
            $seen[] = $generator->generate('INV-', 8, fn () => false);
        }

        $this->assertCount(200, array_unique($seen));
        $this->assertMatchesRegularExpression('/^INV-\d{8}$/', $seen[0]);

        $sorted = $seen;
        sort($sorted);
        $this->assertNotSame($sorted, $seen, 'numbers must not come out in order');
    }
}
