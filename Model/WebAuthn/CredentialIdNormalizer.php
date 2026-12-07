<?php
/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace FalconMedia\AdminPasskey\Model\WebAuthn;

use FalconMedia\AdminPasskey\Model\WebAuthn\Exception\WebAuthnVerificationException;

/**
 * Canonicalise a client-supplied base64url credential id.
 *
 * Base64 decoding is lenient (padding, non-zero trailing bits), so several strings
 * can decode to the same credential bytes. The module always stores and looks up the
 * canonical unpadded base64url form of the raw bytes, which keeps the unique
 * constraint meaningful. The raw length is capped so the encoded id always fits the
 * credential_id column (varchar 512).
 *
 * @internal Admin-only WebAuthn support; not part of a public web API contract.
 */
class CredentialIdNormalizer
{
    /**
     * Maximum raw credential id length in bytes (512 base64url characters).
     */
    public const MAX_RAW_LENGTH = 384;

    public function __construct(
        private readonly Base64UrlEncoder $base64UrlEncoder
    ) {
    }

    /**
     * Return the canonical base64url form of the credential id.
     *
     * @param string $encodedCredentialId
     * @return string
     * @throws WebAuthnVerificationException
     */
    public function normalize(string $encodedCredentialId): string
    {
        if ($encodedCredentialId === '' || preg_match('/^[A-Za-z0-9_-]+={0,2}$/', $encodedCredentialId) !== 1) {
            throw new WebAuthnVerificationException(__('The passkey credential id is invalid.'));
        }

        $raw = $this->base64UrlEncoder->decode(rtrim($encodedCredentialId, '='));
        if ($raw === '' || strlen($raw) > self::MAX_RAW_LENGTH) {
            throw new WebAuthnVerificationException(__('The passkey credential id is invalid.'));
        }

        return $this->base64UrlEncoder->encode($raw);
    }
}
