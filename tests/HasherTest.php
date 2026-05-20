<?php

declare(strict_types=1);

namespace App\Tests;

use App\Hasher;
use PHPUnit\Framework\TestCase;

final class HasherTest extends TestCase
{
    public function testBcryptHashIsVerifiable(): void
    {
        $hash = Hasher::hash('CorrectHorseBattery!', Hasher::ALGO_BCRYPT, ['cost' => 4]);

        self::assertSame(Hasher::ALGO_BCRYPT, Hasher::detectAlgo($hash));
        self::assertTrue(Hasher::verify('CorrectHorseBattery!', $hash));
        self::assertFalse(Hasher::verify('wrong', $hash));

        $info = Hasher::info($hash);
        self::assertSame(4, $info['cost']);
    }

    public function testArgon2idHashIsVerifiable(): void
    {
        $hash = Hasher::hash('CorrectHorseBattery!', Hasher::ALGO_ARGON2ID, [
            'memory_cost' => 8,
            'time_cost' => 1,
            'threads' => 1,
        ]);

        self::assertSame(Hasher::ALGO_ARGON2ID, Hasher::detectAlgo($hash));
        self::assertTrue(Hasher::verify('CorrectHorseBattery!', $hash));
        self::assertFalse(Hasher::verify('wrong', $hash));

        $info = Hasher::info($hash);
        self::assertSame(Hasher::ALGO_ARGON2ID, $info['algo']);
        self::assertArrayHasKey('memory_cost', $info);
        self::assertArrayHasKey('time_cost', $info);
        self::assertArrayHasKey('threads', $info);
    }

    public function testUnknownPrefixReturnsUnknown(): void
    {
        self::assertSame('unknown', Hasher::detectAlgo('plaintext'));
    }

    public function testInvalidBcryptCostThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Hasher::hash('x', Hasher::ALGO_BCRYPT, ['cost' => 99]);
    }
}
