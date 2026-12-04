<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Test\Unit\Model\WebAuthn;

use FalconMedia\AdminPasskey\Model\WebAuthn\Base64UrlEncoder;
use FalconMedia\AdminPasskey\Model\WebAuthn\CredentialIdNormalizer;
use FalconMedia\AdminPasskey\Model\WebAuthn\Exception\WebAuthnVerificationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for credential id canonicalisation.
 */
class CredentialIdNormalizerTest extends TestCase
{
    private CredentialIdNormalizer $normalizer;

    private Base64UrlEncoder $encoder;

    protected function setUp(): void
    {
        $this->encoder = new Base64UrlEncoder();
        $this->normalizer = new CredentialIdNormalizer($this->encoder);
    }

    public function testCanonicalIdIsUnchanged(): void
    {
        $id = $this->encoder->encode(random_bytes(32));

        $this->assertSame($id, $this->normalizer->normalize($id));
    }

    public function testPaddedIdIsCanonicalised(): void
    {
        $raw = "\x01\x02\x03\x04";
        $canonical = $this->encoder->encode($raw);

        $this->assertSame($canonical, $this->normalizer->normalize($canonical . '=='));
    }

    public function testNonCanonicalTrailingBitsMapToTheSameId(): void
    {
        // "AQ" and "AR" decode to the same single byte 0x01 (only trailing bits differ).
        $this->assertSame('AQ', $this->normalizer->normalize('AR'));
    }

    /**
     * @return array<string,array{0:string}>
     */
    public static function invalidIds(): array
    {
        return [
            'empty' => [''],
            'standard base64 chars' => ['ab+/cd'],
            'whitespace' => ['abc def'],
            'too long' => [str_repeat('A', 520)],
        ];
    }

    /**
     * @dataProvider invalidIds
     */
    #[DataProvider('invalidIds')]
    public function testInvalidIdIsRejected(string $id): void
    {
        $this->expectException(WebAuthnVerificationException::class);
        $this->normalizer->normalize($id);
    }
}
