<?php

namespace Tests\Unit;

use App\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    /**
     * @return array<string, array{0: string|null, 1: string|null}>
     */
    public static function numbers(): array
    {
        return [
            'pasted from WhatsApp with hidden marks' => ["\u{202A}+62 812-3105-5581\u{202C}", '+6281231055581'],
            'non-breaking space and hyphen' => ["+62\u{00A0}812\u{2011}3105\u{2011}5581", '+6281231055581'],
            'local 08' => ['0812-3105-5581', '+6281231055581'],
            'without plus' => ['62 812 3105 5581', '+6281231055581'],
            'starting at 8' => ['81231055581', '+6281231055581'],
            'foreign' => ['+65 9123 4567', '+6591234567'],
            'empty' => ['  ', null],
        ];
    }

    #[DataProvider('numbers')]
    public function test_normalize(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
    }

    public function test_whatsapp_link(): void
    {
        $this->assertSame('https://wa.me/6281231055581', PhoneNumber::whatsappLink('0812-3105-5581'));
        $this->assertNull(PhoneNumber::whatsappLink('123'));
    }
}
