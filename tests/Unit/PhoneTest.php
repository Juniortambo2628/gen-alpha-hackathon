<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public function test_kenyan_numbers_normalise_to_plus_254(): void
    {
        foreach (['0712345678', '0712 345 678', '712345678', '254712345678', '+254 712 345 678', '+254-712-345-678', '0112345678'] as $in) {
            $this->assertMatchesRegularExpression('/^\+254[71]\d{8}$/', (string) Phone::normaliseKenyan($in), $in);
        }
        $this->assertSame('+254712345678', Phone::normaliseKenyan('0712 345 678'));
    }

    public function test_non_kenyan_or_short_numbers_are_rejected(): void
    {
        foreach (['', '12345', '0812345678', '+1 415 555 0100', '07123456789'] as $in) {
            $this->assertNull(Phone::normaliseKenyan($in), $in);
        }
    }
}
