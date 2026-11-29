<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Tests;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Oxemis\OxiBounce\Components\CheckAPI;
use Oxemis\OxiBounce\Objects\EmailCheck;
use Oxemis\OxiBounce\Objects\EmailCheckResult;
use Oxemis\OxiBounce\OxiBounceException;

final class CheckAPITest extends TestCase
{
    public function testRunCheckAsyncSendsAddressesInTheBody(): void
    {
        $client = $this->client([self::json([['ID' => 11, 'Email' => 'a@example.com'], ['ID' => 12, 'Email' => 'b@example.com']])]);
        $checks = $client->checkAPI->runCheckAsync('a@example.com; b@example.com;');

        $request = $this->request();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/check', $request->getUri()->getPath());
        self::assertSame('', $request->getUri()->getQuery(), 'No address in the URL');
        self::assertSame(['email' => 'a@example.com;b@example.com'], self::form($request));

        self::assertCount(2, $checks);
        self::assertInstanceOf(EmailCheck::class, $checks[0]);
        self::assertSame(11, $checks[0]->getId());
        self::assertSame('a@example.com', $checks[0]->getEmail());
        self::assertSame(EmailCheck::STATUS_PENDING, $checks[0]->getStatus());
    }

    public function testRunCheckAsyncAdvancedAndArray(): void
    {
        $client = $this->client([self::json([['ID' => 11, 'Email' => 'a@example.com']])]);
        $client->checkAPI->runCheckAsync(['a@example.com', 'b@example.com'], true);

        self::assertSame(['email' => 'a@example.com;b@example.com', 'adv' => '1'], self::form($this->request()));
    }

    public function testGetCheckResultMapsEveryField(): void
    {
        $client = $this->client([self::json([
            self::doneCheck(11, 'a@example.com', 'NOTSURE', [
                'Domain' => 'example.com',
                'IsRole' => true,
                'IsFreemail' => true,
                'IsDisposable' => true,
                'IsRisky' => true,
                'IsRobot' => true,
                'IsFormatValid' => true,
                'Reason' => 'ACCEPT_ALL',
                'MailSystem' => 'Microsoft',
                'Suggestion' => 'a@example.org',
            ]),
            ['ID' => 12, 'Email' => 'b@example.com', 'Status' => 'PENDING'],
        ])]);

        $results = $client->checkAPI->getCheckResultAsyncFromId('11;12');
        self::assertSame(['id' => '11;12'], self::query($this->request()));

        $a = $results['a@example.com'];
        self::assertTrue($a->isDone());
        self::assertSame(11, $a->getId());
        self::assertSame(EmailCheckResult::RESULT_NOTSURE, $a->getResult());
        self::assertSame(EmailCheckResult::REASON_ACCEPT_ALL, $a->getReason());
        self::assertTrue($a->isRole(), 'IsRole was never mapped up to 2.0.0');
        self::assertTrue($a->isFreemail());
        self::assertTrue($a->isDisposable());
        self::assertTrue($a->isRisky());
        self::assertTrue($a->isRobot());
        self::assertTrue($a->isFormatValid());
        self::assertSame('example.com', $a->getDomain());
        self::assertSame('Microsoft', $a->getMailSystem());
        self::assertSame('a@example.org', $a->getSuggestion());

        // A pending check: getters must not fail
        $b = $results['b@example.com'];
        self::assertTrue($b->isPending());
        self::assertSame('', $b->getResult());
        self::assertSame('', $b->getReason());
        self::assertFalse($b->isRole());
    }

    public function testPartialOrNullDetailsDoNotFail(): void
    {
        $client = $this->client([self::json([
            ['ID' => 1, 'Email' => 'a@example.com', 'Status' => 'DONE', 'Result' => 'KO', 'ResultDetails' => ['Reason' => 'ERR_INVALID_FORMAT', 'Suggestion' => null]],
            ['ID' => 2, 'Email' => 'b@example.com', 'Status' => 'DONE', 'Result' => null, 'ResultDetails' => null],
        ])]);

        $results = $client->checkAPI->getCheckResultAsyncFromId('1;2');
        self::assertSame('ERR_INVALID_FORMAT', $results['a@example.com']->getReason());
        self::assertSame('', $results['a@example.com']->getDomain());
        self::assertSame('', $results['a@example.com']->getSuggestion());
        self::assertSame('', $results['b@example.com']->getResult());
    }

    public function testYesNoBooleansAreUnderstood(): void
    {
        $client = $this->client([self::json([self::doneCheck(1, 'a@example.com', 'OK', ['IsRole' => 'Yes', 'IsFreemail' => 'No'])])]);
        $result = $client->checkAPI->getCheckResultAsyncFromId('1')['a@example.com'];

        self::assertTrue($result->isRole());
        self::assertFalse($result->isFreemail());
    }

    public function testMoreThan100IdsAreSplit(): void
    {
        $ids = range(1, 250);
        $answers = [];
        foreach (array_chunk($ids, 100) as $chunk) {
            $answers[] = self::json(array_map(static fn (int $id): array => self::doneCheck($id, "user$id@example.com"), $chunk));
        }
        $client = $this->client($answers);

        $checks = array_map(static fn (int $id): int => $id, $ids);
        $results = $client->checkAPI->getCheckResultAsync($checks);

        self::assertCount(3, $this->history);
        self::assertCount(100, explode(';', self::query($this->request(0))['id']));
        self::assertCount(100, explode(';', self::query($this->request(1))['id']));
        self::assertCount(50, explode(';', self::query($this->request(2))['id']));
        self::assertCount(250, $results);
    }

    public function testNotFoundBatchIsSkippedWhenOthersHaveResults(): void
    {
        $client = $this->client([
            self::json(array_map(static fn (int $id): array => self::doneCheck($id, "user$id@example.com"), range(1, 100))),
            self::error(404, "Can't find the requested tests ids"),
        ]);

        $results = $client->checkAPI->getCheckResultAsyncFromId(implode(';', range(1, 101)));
        self::assertCount(100, $results);
    }

    public function testNotFoundEverywhereThrows(): void
    {
        $client = $this->client([self::error(404, "Can't find the requested tests ids")]);

        $this->expectException(OxiBounceException::class);
        $this->expectExceptionCode(404);
        $client->checkAPI->getCheckResultAsyncFromId('999');
    }

    public function testGetCheckResultAsyncFromEmailChecks(): void
    {
        $client = $this->client([
            self::json([['ID' => 5, 'Email' => 'a@example.com']]),
            self::json([self::doneCheck(5, 'a@example.com')]),
        ]);
        $checks = $client->checkAPI->runCheckAsync('a@example.com');
        $results = $client->checkAPI->getCheckResultAsync($checks);

        self::assertSame(['id' => '5'], self::query($this->request(1)));
        self::assertSame(EmailCheckResult::RESULT_OK, $results['a@example.com']->getResult());
    }

    public function testCheckEmailsPollsUntilDone(): void
    {
        $client = $this->client([
            self::json([['ID' => 1, 'Email' => 'a@example.com']]),
            self::json([['ID' => 1, 'Email' => 'a@example.com', 'Status' => 'PENDING']]),
            self::json([self::doneCheck(1, 'a@example.com', 'KO', ['Reason' => 'ERR_DOESNOTEXIST'])]),
        ]);

        $results = $client->checkAPI->checkEmails('a@example.com', 0, true);

        self::assertSame(['email' => 'a@example.com', 'adv' => '1'], self::form($this->request(0)));
        self::assertSame([1.0, 1.0], $this->sleeps);
        self::assertSame(EmailCheckResult::RESULT_KO, $results['a@example.com']->getResult());
        self::assertSame(EmailCheckResult::REASON_DOES_NOT_EXIST, $results['a@example.com']->getReason());
    }

    public function testCheckEmailsStopsAtTimeout(): void
    {
        $pending = self::json([['ID' => 1, 'Email' => 'a@example.com', 'Status' => 'PENDING']]);
        $client = $this->client([self::json([['ID' => 1, 'Email' => 'a@example.com']]), $pending, clone $pending, clone $pending]);

        $results = $client->checkAPI->checkEmails('a@example.com', 2);

        self::assertCount(3, $this->history, 'One POST, then one GET per second until the timeout');
        self::assertSame(EmailCheck::STATUS_PENDING, $results['a@example.com']->getStatus());
    }

    public function testCheckEmailsKeepsWaitingAfterTransientFailures(): void
    {
        $client = $this->client([
            self::json([['ID' => 1, 'Email' => 'a@example.com']]),
            self::error(502, 'Bad gateway'),
            new ConnectException('Operation timed out', new Request('GET', '/check')),
            self::json([self::doneCheck(1, 'a@example.com', 'OK')]),
        ]);

        $results = $client->checkAPI->checkEmails('a@example.com', 60);

        self::assertSame([1.0, 1.0, 1.0], $this->sleeps, 'One poll per second, failures included');
        self::assertSame(EmailCheckResult::RESULT_OK, $results['a@example.com']->getResult());
    }

    public function testCheckEmailsStopsOnAClientError(): void
    {
        $client = $this->client([
            self::json([['ID' => 1, 'Email' => 'a@example.com']]),
            self::error(401, 'Unauthorized'),
        ]);

        try {
            $client->checkAPI->checkEmails('a@example.com', 60);
            self::fail('No exception');
        } catch (OxiBounceException $e) {
            self::assertSame(401, $e->getHttpStatus());
        }
    }

    public function testCheckEmailsGivesUpAfterTooManyFailures(): void
    {
        $failures = array_map(static fn (): mixed => self::error(503, 'Unavailable'), range(1, CheckAPI::MAX_POLL_FAILURES));
        $client = $this->client(array_merge([self::json([['ID' => 1, 'Email' => 'a@example.com']])], $failures));

        try {
            $client->checkAPI->checkEmails('a@example.com');
            self::fail('No exception');
        } catch (OxiBounceException $e) {
            self::assertSame(503, $e->getHttpStatus());
            self::assertCount(CheckAPI::MAX_POLL_FAILURES, $this->sleeps);
        }
    }

    public function testCheckEmailsWithMoreThan100Addresses(): void
    {
        $emails = array_map(static fn (int $i): string => "user$i@example.com", range(1, 150));
        $client = $this->client([
            self::json(array_map(static fn (int $i): array => ['ID' => $i, 'Email' => "user$i@example.com"], range(1, 150))),
            self::json(array_map(static fn (int $i): array => self::doneCheck($i, "user$i@example.com"), range(1, 100))),
            self::json(array_map(static fn (int $i): array => self::doneCheck($i, "user$i@example.com"), range(101, 150))),
        ]);

        $results = $client->checkAPI->checkEmails($emails);

        self::assertCount(150, $results);
        self::assertCount(3, $this->history);
    }
}
