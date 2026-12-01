<?php

namespace Webkul\Notification\Services;

use RuntimeException;

/**
 * Message encryption for Web Push (RFC 8291, "aes128gcm" content coding of RFC 8188).
 */
final class WebPushEncryption
{
    private const RECORD_SIZE = 4096;

    /** Push services accept 4096 bytes; padding and headers leave this much for the text. */
    public const MAX_PAYLOAD = 3500;

    /** DER prefix of an uncompressed P-256 public key. */
    private const SPKI = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function encode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    public static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), false);
    }

    /** @return array{0: \OpenSSLAsymmetricKey, 1: string} Private key and its 65 byte public point. */
    public static function keyPair(): array
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if (! $key) {
            throw new RuntimeException('OpenSSL cannot create a P-256 key.');
        }

        return [$key, self::point($key)];
    }

    public static function point(\OpenSSLAsymmetricKey $key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'];

        return "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    /** Public key from its raw point, or null when it is not a point of the curve. */
    public static function publicKey(string $point): ?\OpenSSLAsymmetricKey
    {
        if (strlen($point) !== 65 || $point[0] !== "\x04") {
            return null;
        }

        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin(self::SPKI).$point), 64, "\n")."-----END PUBLIC KEY-----\n";

        return openssl_pkey_get_public($pem) ?: null;
    }

    /** @param array{0: \OpenSSLAsymmetricKey, 1: string}|null $sender */
    public static function encrypt(string $payload, string $p256dh, string $auth, ?array $sender = null, ?string $salt = null): string
    {
        [$private, $public] = $sender ?? self::keyPair();
        $salt ??= random_bytes(16);
        $receiver = self::decode($p256dh);
        $peer = self::publicKey($receiver);
        $secret = $peer ? openssl_pkey_derive($peer, $private, 32) : false;

        if ($secret === false || strlen($payload) > self::MAX_PAYLOAD) {
            throw new RuntimeException('Invalid push key or payload.');
        }

        $ikm = hash_hkdf('sha256', str_pad($secret, 32, "\0", STR_PAD_LEFT), 32, "WebPush: info\0".$receiver.$public, self::decode($auth));
        $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        // 0x02 marks the last (here the only) record.
        $cipher = openssl_encrypt($payload."\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);

        return $salt.pack('N', self::RECORD_SIZE).chr(strlen($public)).$public.$cipher.$tag;
    }
}
