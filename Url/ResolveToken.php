<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Url;

/**
 * The resolve key of the url of a file not generated yet: a signature of the file's path under the media directory,
 * which names the preset, its version, the source and the page. The MediaController finds the source from the path,
 * so the key only proves that this server made the url: an HMAC-SHA256, its first 16 bytes, 22 characters.
 *
 * Short on purpose: a page lists many images (a menu with hundreds of srcsets), and a key is all randomness, which
 * gzip can't compress.
 */
final class ResolveToken
{
    private const int BYTES = 16;

    public function __construct(private string $secret)
    {
    }

    /**
     * @param string $path the file's path under the media directory, with forward slashes:
     *                     <preset>[/v<version>]/<source>_<page>.<format>
     */
    public function encode(string $path, ?string $secret = null): string
    {
        return rtrim(strtr(base64_encode($this->sign($path, $secret ?? $this->secret)), '+/', '-_'), '=');
    }

    public function verify(string $path, string $token): bool
    {
        return hash_equals($this->encode($path), $token);
    }

    private function sign(string $path, string $secret): string
    {
        return substr(hash_hmac('sha256', 'padam87_image_filter:' . $path, $secret, true), 0, self::BYTES);
    }
}
