<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Tests;

final class UserAPITest extends TestCase
{
    public function testGetUser(): void
    {
        $client = $this->client([self::json(['Email' => 'me@example.com', 'Credits' => 1250, 'CreditsValidBefore' => '2026-12-31'])]);
        $user = $client->userAPI->getUser();

        self::assertSame('GET', $this->request()->getMethod());
        self::assertSame('/user', $this->request()->getUri()->getPath());
        self::assertSame('me@example.com', $user->getEmail());
        self::assertSame(1250, $user->getCredits());

        $lastDay = $user->getCreditsValidBefore();
        self::assertNotNull($lastDay);
        self::assertSame('2026-12-31 00:00:00', $lastDay->format('Y-m-d H:i:s'));
        self::assertSame('Europe/Paris', $lastDay->getTimezone()->getName());
    }

    public function testCreditsValidBeforeEmptyOrMissing(): void
    {
        $client = $this->client([
            self::json(['Email' => 'me@example.com', 'Credits' => 0, 'CreditsValidBefore' => '']),
            self::json(['Email' => null, 'Credits' => null]),
        ]);

        self::assertNull($client->userAPI->getUser()->getCreditsValidBefore());

        $user = $client->userAPI->getUser();
        self::assertNull($user->getCreditsValidBefore());
        self::assertSame('', $user->getEmail());
        self::assertSame(0, $user->getCredits());
    }

    public function testKeysAreCaseInsensitive(): void
    {
        $client = $this->client([self::json(['email' => 'me@example.com', 'CREDITS' => '7', 'creditsvalidbefore' => '2027-01-15'])]);
        $user = $client->userAPI->getUser();

        self::assertSame('me@example.com', $user->getEmail());
        self::assertSame(7, $user->getCredits());
        self::assertSame('2027-01-15', $user->getCreditsValidBefore()?->format('Y-m-d'));
    }
}
