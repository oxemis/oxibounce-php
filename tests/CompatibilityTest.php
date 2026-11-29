<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Tests;

use Oxemis\OxiBounce\Components\CheckAPI;
use Oxemis\OxiBounce\Components\ListAPI;
use Oxemis\OxiBounce\Components\UserAPI;
use Oxemis\OxiBounce\Configuration;
use Oxemis\OxiBounce\Objects\EmailCheck;
use Oxemis\OxiBounce\Objects\EmailCheckResult;
use Oxemis\OxiBounce\Objects\EmailList;
use Oxemis\OxiBounce\Objects\User;
use Oxemis\OxiBounce\OxiBounceClient;
use ReflectionClass;
use ReflectionMethod;

/**
 * Everything that version 2.0.0 exposed must still exist, with the same return types.
 */
final class CompatibilityTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string, string, string, int}>
     */
    public static function publicMethodsOf200(): iterable
    {
        $methods = [
            [OxiBounceClient::class, 'getAuth', 'string', 0],
            [OxiBounceClient::class, 'getBaseURL', 'string', 0],
            [OxiBounceClient::class, 'getUserAgent', 'string', 0],
            [UserAPI::class, 'getUser', User::class, 0],
            [CheckAPI::class, 'runCheckAsync', 'array', 1],
            [CheckAPI::class, 'getCheckResultAsync', 'array', 1],
            [CheckAPI::class, 'getCheckResultAsyncFromId', 'array', 1],
            [CheckAPI::class, 'checkEmails', 'array', 1],
            [ListAPI::class, 'getLists', 'array', 0],
            [ListAPI::class, 'getList', EmailList::class, 1],
            [ListAPI::class, 'addList', EmailList::class, 1],
            [ListAPI::class, 'deleteList', 'bool', 1],
            [ListAPI::class, 'getListResults', 'array', 1],
            [ListAPI::class, 'startList', 'bool', 1],
            [ListAPI::class, 'stopList', 'bool', 1],
            [User::class, 'getEmail', 'string', 0],
            [User::class, 'getCredits', 'int', 0],
            [EmailCheck::class, 'getId', 'int', 0],
            [EmailCheck::class, 'getEmail', 'string', 0],
            [EmailCheck::class, 'getStatus', 'string', 0],
            [EmailCheckResult::class, 'getResult', 'string', 0],
            [EmailCheckResult::class, 'getDomain', 'string', 0],
            [EmailCheckResult::class, 'isDisposable', 'bool', 0],
            [EmailCheckResult::class, 'isFormatValid', 'bool', 0],
            [EmailCheckResult::class, 'isFreemail', 'bool', 0],
            [EmailCheckResult::class, 'isRisky', 'bool', 0],
            [EmailCheckResult::class, 'isRobot', 'bool', 0],
            [EmailCheckResult::class, 'isRole', 'bool', 0],
            [EmailCheckResult::class, 'getMailSystem', 'string', 0],
            [EmailCheckResult::class, 'getReason', 'string', 0],
            [EmailCheckResult::class, 'getSuggestion', 'string', 0],
            [EmailList::class, 'getId', 'int', 0],
            [EmailList::class, 'getStatus', 'string', 0],
            [EmailList::class, 'getName', 'string', 0],
            [EmailList::class, 'getCreatedAt', 'DateTime', 0],
            [EmailList::class, 'getStartedAt', '?DateTime', 0],
            [EmailList::class, 'getEndedAt', '?DateTime', 0],
            [EmailList::class, 'getNbEmails', '?int', 0],
            [EmailList::class, 'getNbEmails_InvalidFormat', '?int', 0],
            [EmailList::class, 'getNbEmails_Empty', '?int', 0],
            [EmailList::class, 'getNbEmails_Duplicate', '?int', 0],
            [EmailList::class, 'getTotalCost', '?int', 0],
        ];
        foreach ($methods as [$class, $method, $return, $required]) {
            yield $class . '::' . $method => [$class, $method, $return, $required];
        }
    }

    /**
     * @param class-string $class
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('publicMethodsOf200')]
    public function testPublicMethodStillExists(string $class, string $method, string $return, int $required): void
    {
        $reflection = new ReflectionMethod($class, $method);
        self::assertTrue($reflection->isPublic());
        self::assertSame($return, (string)$reflection->getReturnType());
        self::assertSame($required, $reflection->getNumberOfRequiredParameters(), 'No new required parameter');
    }

    public function testConstantsOf200(): void
    {
        self::assertSame('PENDING', EmailCheck::STATUS_PENDING);
        self::assertSame('DONE', EmailCheck::STATUS_DONE);
        self::assertSame('DONE', EmailCheckResult::STATUS_DONE);
        self::assertSame('OK', EmailCheckResult::RESULT_OK);
        self::assertSame('KO', EmailCheckResult::RESULT_KO);
        self::assertSame('NOTSURE', (new ReflectionClass(EmailCheckResult::class))->getConstant('RESULT_NOTSURE'), 'Value sent by the API');
        foreach (['PENDING', 'DONE', 'WAITING', 'CANCELED', 'IMPORTING', 'ERROR'] as $status) {
            self::assertSame($status, (new ReflectionClass(EmailList::class))->getConstant('STATUS_' . $status));
        }
        self::assertSame('https://api.oxibounce.com', Configuration::MAIN_URL);
        self::assertSame('oxibounce-php/', Configuration::USER_AGENT);
    }

    public function testPublicPropertiesOfTheClient(): void
    {
        $client = new OxiBounceClient('login', 'password');
        self::assertInstanceOf(UserAPI::class, $client->userAPI);
        self::assertInstanceOf(CheckAPI::class, $client->checkAPI);
        self::assertInstanceOf(ListAPI::class, $client->listAPI);
    }
}
