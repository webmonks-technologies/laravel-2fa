<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Utilities;

use WebMonks\Laravel2FA\Tests\UnitTestCase;
use WebMonks\Laravel2FA\Exceptions\InvalidPhoneNumberException;
use WebMonks\Laravel2FA\Utilities\PhoneNumberFormatter;

class PhoneNumberFormatterTest extends UnitTestCase
{
    public function test_formats_us_phone_number_correctly(): void
    {
        $formatted = PhoneNumberFormatter::format('(555) 123-4567', 'US');
        $this->assertEquals('+15551234567', $formatted);
    }

    public function test_formats_us_phone_number_with_country_code(): void
    {
        $formatted = PhoneNumberFormatter::format('+1 555 123 4567');
        $this->assertEquals('+15551234567', $formatted);
    }

    public function test_formats_uk_phone_number(): void
    {
        $formatted = PhoneNumberFormatter::format('07700 900123', 'GB');
        $this->assertEquals('+447700900123', $formatted);
    }

    public function test_formats_international_number_already_formatted(): void
    {
        $formatted = PhoneNumberFormatter::format('+447700900123');
        $this->assertEquals('+447700900123', $formatted);
    }

    public function test_throws_exception_for_empty_number(): void
    {
        $this->expectException(InvalidPhoneNumberException::class);
        PhoneNumberFormatter::format('');
    }

    public function test_throws_exception_for_invalid_format(): void
    {
        $this->expectException(InvalidPhoneNumberException::class);
        PhoneNumberFormatter::format('invalid-phone');
    }

    public function test_validates_e164_format(): void
    {
        $this->assertTrue(PhoneNumberFormatter::isValidE164('+15551234567'));
        $this->assertTrue(PhoneNumberFormatter::isValidE164('+447700900123'));
        $this->assertFalse(PhoneNumberFormatter::isValidE164('5551234567'));
        $this->assertFalse(PhoneNumberFormatter::isValidE164('+1'));
    }

    public function test_validates_phone_numbers(): void
    {
        $this->assertTrue(PhoneNumberFormatter::isValid('+15551234567'));
        $this->assertTrue(PhoneNumberFormatter::isValid('(555) 123-4567', 'US'));
        $this->assertFalse(PhoneNumberFormatter::isValid('invalid'));
        $this->assertFalse(PhoneNumberFormatter::isValid(''));
    }

    public function test_gets_supported_country_codes(): void
    {
        $codes = PhoneNumberFormatter::getSupportedCountryCodes();
        $this->assertIsArray($codes);
        $this->assertContains('US', $codes);
        $this->assertContains('GB', $codes);
        $this->assertContains('CA', $codes);
    }

    public function test_gets_country_info(): void
    {
        $info = PhoneNumberFormatter::getCountryInfo('US');
        $this->assertIsArray($info);
        $this->assertEquals('+1', $info['code']);
        $this->assertArrayHasKey('pattern', $info);
        $this->assertArrayHasKey('format', $info);
    }

    public function test_extracts_country_code(): void
    {
        $this->assertEquals('US', PhoneNumberFormatter::extractCountryCode('+15551234567'));
        $this->assertEquals('GB', PhoneNumberFormatter::extractCountryCode('+447700900123'));
        $this->assertNull(PhoneNumberFormatter::extractCountryCode('5551234567'));
    }

    public function test_handles_numbers_with_leading_zero(): void
    {
        $formatted = PhoneNumberFormatter::format('07700900123', 'GB');
        $this->assertEquals('+447700900123', $formatted);
    }

    public function test_handles_various_number_formats(): void
    {
        $testCases = [
            ['input' => '555-123-4567', 'country' => 'US', 'expected' => '+15551234567'],
            ['input' => '(555) 123 4567', 'country' => 'US', 'expected' => '+15551234567'],
            ['input' => '555.123.4567', 'country' => 'US', 'expected' => '+15551234567'],
            ['input' => '5551234567', 'country' => 'US', 'expected' => '+15551234567'],
        ];

        foreach ($testCases as $case) {
            $formatted = PhoneNumberFormatter::format($case['input'], $case['country']);
            $this->assertEquals($case['expected'], $formatted, "Failed for input: {$case['input']}");
        }
    }

    public function test_detects_country_from_number_itself(): void
    {
        // Test with US number without explicit country code
        $formatted = PhoneNumberFormatter::format('5551234567');
        $this->assertEquals('+15551234567', $formatted);
    }

    public function test_handles_international_prefixes(): void
    {
        $testCases = [
            ['input' => '0015551234567', 'expected' => '+15551234567'], // International prefix
            ['input' => '+1 (555) 123-4567', 'expected' => '+15551234567'], // Already international
        ];

        foreach ($testCases as $case) {
            $formatted = PhoneNumberFormatter::format($case['input']);
            $this->assertEquals($case['expected'], $formatted, "Failed for input: {$case['input']}");
        }
    }
}