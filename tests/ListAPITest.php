<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Tests;

use Oxemis\OxiBounce\Objects\EmailCheck;
use Oxemis\OxiBounce\Objects\EmailCheckResult;
use Oxemis\OxiBounce\Objects\EmailList;
use Oxemis\OxiBounce\OxiBounceException;
use Psr\Http\Message\RequestInterface;

final class ListAPITest extends TestCase
{
    /**
     * A list, as returned by the API.
     *
     * @return array<string, mixed>
     */
    private static function apiList(int $id, string $status = 'DONE'): array
    {
        return [
            'Name' => 'My list',
            'ID' => $id,
            'Status' => $status,
            'CreatedAt' => '2026-11-29 10:00:00 CET',
            'StartedAt' => '2026-11-29 10:05:00 CET',
            'EndedAt' => null,
            'NbEmails' => 100,
            'NbEmails_Empty' => 2,
            'NbEmails_Duplicate' => 3,
            'NbEmails_InvalidFormat' => 5,
            'TotalCost' => 90,
        ];
    }

    public function testGetLists(): void
    {
        $client = $this->client([self::json([self::apiList(1), self::apiList(2, 'WAITING')])]);
        $lists = $client->listAPI->getLists();

        self::assertSame('/list', $this->request()->getUri()->getPath());
        self::assertCount(2, $lists);
        $list = $lists[0];
        self::assertSame(1, $list->getId());
        self::assertSame('My list', $list->getName());
        self::assertSame(EmailList::STATUS_DONE, $list->getStatus());
        self::assertSame('2026-11-29 10:00:00', $list->getCreatedAt()->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-29 10:05:00', $list->getStartedAt()?->format('Y-m-d H:i:s'));
        self::assertNull($list->getEndedAt());
        self::assertSame(100, $list->getNbEmails());
        self::assertSame(2, $list->getNbEmails_Empty());
        self::assertSame(3, $list->getNbEmails_Duplicate());
        self::assertSame(5, $list->getNbEmails_InvalidFormat());
        self::assertSame(90, $list->getTotalCost());
        self::assertSame(EmailList::STATUS_WAITING, $lists[1]->getStatus());
    }

    public function testGetListsWithoutAnyList(): void
    {
        // The API answers 404 "List not found" (or 204) when the account has no list
        $client = $this->client([self::error(404, 'List not found'), new \GuzzleHttp\Psr7\Response(204)]);

        $after404 = $client->listAPI->getLists();
        $after204 = $client->listAPI->getLists();

        self::assertSame([], $after404);
        self::assertSame([], $after204);
        self::assertCount(2, $this->history);
    }

    public function testGetListsOtherErrorsAreThrown(): void
    {
        $client = $this->client([self::error(401, 'Invalid credentials')]);

        $this->expectException(OxiBounceException::class);
        $this->expectExceptionCode(401);
        $client->listAPI->getLists();
    }

    public function testGetListWhileImporting(): void
    {
        $client = $this->client([self::json(['Name' => 'x', 'ID' => 3, 'Status' => 'IMPORTING', 'CreatedAt' => '2026-11-29 10:00:00 CET',
            'StartedAt' => null, 'EndedAt' => null, 'NbEmails' => null, 'NbEmails_Empty' => null,
            'NbEmails_Duplicate' => null, 'NbEmails_InvalidFormat' => null, 'TotalCost' => null])]);
        $list = $client->listAPI->getList('3');

        self::assertSame('/list/3', $this->request()->getUri()->getPath());
        self::assertSame(EmailList::STATUS_IMPORTING, $list->getStatus());
        self::assertNull($list->getNbEmails());
        self::assertNull($list->getTotalCost());
    }

    public function testMissingFieldsDoNotBreakGetters(): void
    {
        $client = $this->client([self::json(['ID' => 3])]);
        $list = $client->listAPI->getList('3');

        self::assertSame('', $list->getName());
        self::assertSame('', $list->getStatus());
        self::assertSame(0, $list->getCreatedAt()->getTimestamp());
    }

    public function testAddJsonList(): void
    {
        $client = $this->client([self::json(self::apiList(7, 'IMPORTING'))]);
        $list = $client->listAPI->addList(__DIR__ . '/fixtures/list.json');

        $request = $this->request();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/list', $request->getUri()->getPath());
        $body = (string)$request->getBody();
        self::assertStringContainsString('name="file"; filename="list.json"', $body);
        self::assertStringContainsString('Content-Type: application/json', $body);
        self::assertStringContainsString('alice@example.com', $body);
        self::assertSame(7, $list->getId());
    }

    public function testAddCsvListWithName(): void
    {
        $client = $this->client([self::json(self::apiList(8, 'IMPORTING')), self::json(self::apiList(9, 'IMPORTING'))]);
        $client->listAPI->addList(__DIR__ . '/fixtures/list.csv');
        $client->listAPI->addList(__DIR__ . '/fixtures/list.csv', 'Customers 2026');

        $first = (string)$this->request(0)->getBody();
        self::assertStringContainsString('filename="list.csv"', $first);
        self::assertStringContainsString('Content-Type: text/csv', $first);
        self::assertStringContainsString('filename="Customers 2026.csv"', (string)$this->request(1)->getBody());
    }

    public function testAddListDetectsCsvContentWithoutExtension(): void
    {
        $client = $this->client([self::json(self::apiList(8, 'IMPORTING'))]);
        $client->listAPI->addList(__DIR__ . '/fixtures/emails.txt');

        $body = (string)$this->request()->getBody();
        self::assertStringContainsString('filename="emails.txt.csv"', $body, 'The API only accepts CSV names ending with .csv');
        self::assertStringContainsString('Content-Type: text/csv', $body);
    }

    public function testAddListRejectsInvalidFiles(): void
    {
        $client = $this->client([]);

        foreach ([__DIR__ . '/fixtures/missing.csv', __DIR__ . '/fixtures/not-an-array.json'] as $file) {
            try {
                $client->listAPI->addList($file);
                self::fail('No exception for ' . $file);
            } catch (OxiBounceException $e) {
                self::assertSame(OxiBounceException::CODE_LIBRARY, $e->getCode());
            }
        }
        self::assertCount(0, $this->history);
    }

    public function testAddListUploadErrorFromApi(): void
    {
        $client = $this->client([self::error(400, 'Le format de votre fichier est invalide')]);

        try {
            $client->listAPI->addList(__DIR__ . '/fixtures/list.csv');
            self::fail('No exception');
        } catch (OxiBounceException $e) {
            self::assertSame(400, $e->getCode());
            self::assertSame('Le format de votre fichier est invalide', $e->getMessage());
        }
    }

    public function testRetriedUploadSendsTheWholeFileAgain(): void
    {
        $client = $this->client([new \GuzzleHttp\Psr7\Response(429, ['Retry-After' => '0']), self::json(self::apiList(8, 'IMPORTING'))]);
        $client->listAPI->addList(__DIR__ . '/fixtures/list.csv');

        self::assertCount(2, $this->history);
        self::assertStringContainsString('bob@example.com', (string)$this->request(1)->getBody());
    }

    public function testStartStopDelete(): void
    {
        $ok = self::json(['Code' => 200, 'Message' => 'OK']);
        $client = $this->client([$ok, clone $ok, clone $ok, clone $ok]);

        self::assertTrue($client->listAPI->startList('5'));
        self::assertTrue($client->listAPI->startList('5', true));
        self::assertTrue($client->listAPI->stopList('5'));
        self::assertTrue($client->listAPI->deleteList('5'));

        self::assertSame(['POST', '/list/5/start', ''], self::describe($this->request(0)));
        self::assertSame(['POST', '/list/5/start', 'adv=1'], self::describe($this->request(1)));
        self::assertSame(['POST', '/list/5/stop', ''], self::describe($this->request(2)));
        self::assertSame(['DELETE', '/list/5', ''], self::describe($this->request(3)));
    }

    public function testStartListNotEnoughCredit(): void
    {
        $client = $this->client([self::error(402, 'Not enough credit')]);

        $this->expectException(OxiBounceException::class);
        $this->expectExceptionCode(402);
        $this->expectExceptionMessage('Not enough credit');
        $client->listAPI->startList('5');
    }

    public function testGetListResults(): void
    {
        // Lines as returned by GET /list/{id}/results
        $rows = [
            ['ID' => 1, 'Email' => 'ok@example.com', 'Status' => 'DONE', 'Result' => 'OK', 'ResultDetails' => [
                'Domain' => 'example.com', 'IsRole' => true, 'IsRisky' => false, 'IsRobot' => false, 'IsFreemail' => false,
                'Suggestion' => '', 'IsDisposable' => false, 'Reason' => 'OK', 'IsFormatValid' => true, 'MailSystem' => 'Google',
            ]],
            ['ID' => 2, 'Email' => 'catchall@example.com', 'Status' => 'DONE', 'Result' => 'NOTSURE', 'ResultDetails' => ['Reason' => 'ACCEPT_ALL']],
            ['ID' => 3, 'Email' => 'not-an-address', 'Status' => 'INVALID', 'Result' => 'KO', 'ResultDetails' => ['Reason' => 'ERR_INVALID_FORMAT']],
            ['ID' => 4, 'Email' => 'ok@example.com', 'Status' => 'DUPLICATE', 'Result' => null, 'ResultDetails' => null],
        ];
        $client = $this->client([self::json(self::apiList(5)), self::json($rows)]);

        $results = $client->listAPI->getListResults('5');

        self::assertSame('/list/5/results', $this->request(1)->getUri()->getPath());
        self::assertSame('', $this->request(1)->getUri()->getQuery());
        self::assertCount(3, $results, 'Up to 2.0.0 the results were always empty; the duplicate has no result');
        self::assertSame('ok@example.com', $results[0]->getEmail());
        self::assertSame(EmailCheckResult::RESULT_OK, $results[0]->getResult());
        self::assertTrue($results[0]->isRole());
        self::assertSame('Google', $results[0]->getMailSystem());
        self::assertSame(EmailCheckResult::RESULT_NOTSURE, $results[1]->getResult());
        self::assertSame(EmailCheckResult::REASON_ACCEPT_ALL, $results[1]->getReason());
        self::assertSame(EmailCheck::STATUS_INVALID, $results[2]->getStatus());
        self::assertSame(EmailCheckResult::REASON_INVALID_FORMAT, $results[2]->getReason());
    }

    public function testGetListResultsFilter(): void
    {
        $client = $this->client([
            self::json(self::apiList(5)), self::json([]),
            self::json(self::apiList(5)), self::json([]),
            self::json(self::apiList(5)), new \GuzzleHttp\Psr7\Response(204),
        ]);

        self::assertSame([], $client->listAPI->getListResults('5', EmailCheckResult::RESULT_NOTSURE));
        self::assertSame([], $client->listAPI->getListResults('5', 'NOT_SURE'));
        self::assertSame([], $client->listAPI->getListResults('5', 'ko'));

        self::assertSame(['filter' => 'NOTSURE'], self::query($this->request(1)));
        self::assertSame(['filter' => 'NOTSURE'], self::query($this->request(3)), 'Legacy NOT_SURE is translated');
        self::assertSame(['filter' => 'KO'], self::query($this->request(5)));
    }

    public function testGetListResultsInvalidFilter(): void
    {
        $client = $this->client([]);

        $this->expectException(OxiBounceException::class);
        $this->expectExceptionMessage('Filter must be OK, KO or NOTSURE');
        $client->listAPI->getListResults('5', 'MAYBE');
    }

    public function testGetListResultsOfAListNotFinished(): void
    {
        $client = $this->client([self::json(self::apiList(5, 'PENDING'))]);

        $this->expectException(OxiBounceException::class);
        $this->expectExceptionMessage('The list must be DONE or CANCELED');
        $client->listAPI->getListResults('5');
    }

    /**
     * @return array{string, string, string}
     */
    private static function describe(RequestInterface $request): array
    {
        return [$request->getMethod(), $request->getUri()->getPath(), $request->getUri()->getQuery()];
    }
}
