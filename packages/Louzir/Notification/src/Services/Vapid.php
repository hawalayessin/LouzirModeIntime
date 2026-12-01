<?php

namespace Webkul\Notification\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Webkul\Core\Models\CoreConfig;

/**
 * Identity of the shop towards push services (RFC 8292). The key pair is created once and must be kept:
 * replacing it invalidates every subscription. The private part is encrypted with APP_KEY.
 */
class Vapid
{
    public const CODE = 'louzir.push.vapid';

    private ?array $keys = null;

    private array $tokens = [];

    /** Base64url public key given to browsers, created on first use. */
    public function publicKey(): string
    {
        return $this->keys()['public'];
    }

    public function authorization(string $endpoint): string
    {
        $parts = parse_url($endpoint);
        $audience = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        $token = $this->tokens[$audience] ??= $this->sign([
            'aud' => $audience,
            'exp' => time() + 12 * 3600,
            'sub' => $this->subject(),
        ]);

        return 'vapid t='.$token.', k='.$this->publicKey();
    }

    private function sign(array $claims): string
    {
        $input = WebPushEncryption::encode('{"typ":"JWT","alg":"ES256"}').'.'.WebPushEncryption::encode(json_encode($claims, JSON_UNESCAPED_SLASHES));

        if (! openssl_sign($input, $der, $this->keys()['private'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Push key cannot sign.');
        }

        return $input.'.'.WebPushEncryption::encode(self::rawSignature($der));
    }

    /** OpenSSL answers in DER, JWT wants the two 32 byte numbers side by side. */
    private static function rawSignature(string $der): string
    {
        $offset = 2;
        $raw = '';
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $raw .= str_pad(ltrim(substr($der, $offset + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $raw;
    }

    private function subject(): string
    {
        $url = (string) config('app.url');

        return str_starts_with($url, 'https://') ? $url : 'mailto:push@example.com';
    }

    private function keys(): array
    {
        return $this->keys ??= $this->load() ?? Cache::lock('louzir-push-vapid', 10)->block(5, fn () => $this->load() ?? $this->create());
    }

    private function load(): ?array
    {
        $value = CoreConfig::where('code', self::CODE)->value('value');
        if (! $value) {
            return null;
        }

        $stored = json_decode($value, true);
        $private = openssl_pkey_get_private(Crypt::decryptString($stored['private']));

        return ['public' => $stored['public'], 'private' => $private];
    }

    private function create(): array
    {
        [$private, $point] = WebPushEncryption::keyPair();
        openssl_pkey_export($private, $pem);
        $public = WebPushEncryption::encode($point);

        CoreConfig::create(['code' => self::CODE, 'value' => json_encode(['public' => $public, 'private' => Crypt::encryptString($pem)])]);

        return ['public' => $public, 'private' => $private];
    }
}
