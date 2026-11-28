<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Url;

/**
 * The resolve key of the url of a file not generated yet: the source, the page and the preset, encrypted and
 * authenticated (libsodium secretbox), so it neither shows the server's paths nor can be changed to another file.
 *
 * Deterministic (the nonce is derived from the content), so a page's urls don't change between requests.
 */
final class ResolveToken
{
    public function __construct(private string $secret)
    {
    }

    public function encode(string $path, int $page, string $preset, ?string $secret = null): string
    {
        $key = $this->key($secret ?? $this->secret);
        $message = json_encode([$path, $page, $preset], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $nonce = substr(hash_hmac('sha256', $message, $key, true), 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return sodium_bin2base64($nonce . sodium_crypto_secretbox($message, $nonce, $key), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * @return array{string, int, string}|null the source, the page and the preset; null for a key not signed by
     *                                          this secret, or changed
     */
    public function decode(string $token): ?array
    {
        try {
            $raw = sodium_base642bin($token, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (\SodiumException) {
            return null;
        }

        if (strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }

        $message = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key($this->secret),
        );

        if (false === $message) {
            return null;
        }

        $data = json_decode($message, true);

        if (!is_array($data) || !is_string($data[0] ?? null) || !is_int($data[1] ?? null) || !is_string($data[2] ?? null)) {
            return null;
        }

        return [$data[0], $data[1], $data[2]];
    }

    private function key(string $secret): string
    {
        return sodium_crypto_generichash('padam87_image_filter:' . $secret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }
}
