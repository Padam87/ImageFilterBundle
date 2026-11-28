<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Url;

use Padam87\ImageFilterBundle\Url\ResolveToken;
use PHPUnit\Framework\TestCase;

final class ResolveTokenTest extends TestCase
{
    private const string PATH = 'thumbnail/v2/public/uploads/a b_1.webp';

    public function testShortUrlSafeAndDeterministic(): void
    {
        $token = new ResolveToken('secret');
        $encoded = $token->encode(self::PATH);

        self::assertSame(22, strlen($encoded));
        self::assertMatchesRegularExpression('~^[A-Za-z0-9_-]{22}$~', $encoded);
        self::assertSame($encoded, $token->encode(self::PATH));
    }

    public function testVerify(): void
    {
        $token = new ResolveToken('secret');
        $encoded = $token->encode(self::PATH);

        self::assertTrue($token->verify(self::PATH, $encoded));
        self::assertFalse($token->verify('thumbnail/v2/public/uploads/a b_2.webp', $encoded), 'another page');
        self::assertFalse($token->verify('original/public/uploads/a b_1.webp', $encoded), 'another preset');
        self::assertFalse($token->verify(self::PATH, substr($encoded, 0, -1) . ('A' === $encoded[-1] ? 'B' : 'A')), 'changed');
        self::assertFalse($token->verify(self::PATH, ''));
    }

    public function testAnotherSecretsKeyIsRejected(): void
    {
        self::assertFalse(new ResolveToken('secret')->verify(self::PATH, new ResolveToken('other')->encode(self::PATH)));
    }

    public function testEncodedForAnotherHost(): void
    {
        $encoded = new ResolveToken('local')->encode(self::PATH, 'remote');

        self::assertTrue(new ResolveToken('remote')->verify(self::PATH, $encoded));
        self::assertFalse(new ResolveToken('local')->verify(self::PATH, $encoded));
    }
}
