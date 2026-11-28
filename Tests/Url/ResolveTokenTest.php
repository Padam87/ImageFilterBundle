<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Url;

use Padam87\ImageFilterBundle\Url\ResolveToken;
use PHPUnit\Framework\TestCase;

final class ResolveTokenTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $token = new ResolveToken('secret');

        self::assertSame(['/app/public/uploads/a b.pdf', 2, 'thumbnail'], $token->decode($token->encode('/app/public/uploads/a b.pdf', 2, 'thumbnail')));
    }

    public function testDeterministicAndUrlSafe(): void
    {
        $token = new ResolveToken('secret');
        $encoded = $token->encode('/app/a.png', 1, 'original');

        self::assertSame($encoded, $token->encode('/app/a.png', 1, 'original'));
        self::assertNotSame($encoded, $token->encode('/app/a.png', 2, 'original'));
        self::assertMatchesRegularExpression('~^[A-Za-z0-9_-]+$~', $encoded);
        self::assertStringNotContainsString('app', base64_decode(strtr($encoded, '-_', '+/')), 'the path is not readable from it');
    }

    public function testAChangedKeyIsRejected(): void
    {
        $token = new ResolveToken('secret');
        $encoded = $token->encode('/app/a.png', 1, 'original');
        $changed = substr($encoded, 0, -2) . ('A' === $encoded[-2] ? 'B' : 'A') . $encoded[-1];

        self::assertNull($token->decode($changed));
        self::assertNull($token->decode('not a token'));
        self::assertNull($token->decode(''));
    }

    public function testAnotherSecretsKeyIsRejected(): void
    {
        self::assertNull(new ResolveToken('secret')->decode(new ResolveToken('other')->encode('/app/a.png', 1, 'original')));
    }

    public function testEncodedForAnotherHost(): void
    {
        $encoded = new ResolveToken('local')->encode('/app/a.png', 1, 'original', 'remote');

        self::assertSame(['/app/a.png', 1, 'original'], new ResolveToken('remote')->decode($encoded));
    }
}
