<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Objects;

use stdClass;

/**
 * Result of the check of one email address (GET /check, or one line of GET /list/{id}/results).
 *
 * While the status is PENDING, the result fields keep their default values
 * ("" for strings, false for booleans).
 *
 * @see https://api.oxibounce.com/doc/#/check/get_check
 */
class EmailCheckResult extends EmailCheck
{

    /** The tests indicate that the address is valid and works. */
    public const RESULT_OK = "OK";
    /** The address does not work (or no longer works), or is classified as dangerous. */
    public const RESULT_KO = "KO";
    /**
     * Impossible to know whether the address works without really sending a message
     * (see getReason(), e.g. REASON_ACCEPT_ALL).
     *
     * The value sent by the API is "NOTSURE" (versions up to 2.0.0 of this library
     * wrongly used "NOT_SURE", which never matched).
     */
    public const RESULT_NOTSURE = "NOTSURE";
    /** List results only: the line of the file was empty. */
    public const RESULT_EMPTY = "EMPTY";
    /** List results only: the list was stopped before this address was checked. */
    public const RESULT_CANCELED = "CANCELED";

    /** The address is valid. */
    public const REASON_OK = "OK";
    /** The server accepts every address of the domain, even invented ones (result NOTSURE, the address can be used). */
    public const REASON_ACCEPT_ALL = "ACCEPT_ALL";
    /** The recipient server says that the mailbox does not exist. */
    public const REASON_DOES_NOT_EXIST = "ERR_DOESNOTEXIST";
    /** The domain has no mail server. */
    public const REASON_NO_MX = "ERR_NO_MX";
    /** The address has an invalid format. */
    public const REASON_INVALID_FORMAT = "ERR_INVALID_FORMAT";
    /** Disposable address. */
    public const REASON_DISPOSABLE = "ERR_DISPOSABLE";
    /** Prefix of the codes of dangerous addresses (ERR_DONOTSEND_1, ERR_DONOTSEND_99…): do not send. */
    public const REASON_DO_NOT_SEND_PREFIX = "ERR_DONOTSEND_";
    /** The mail server of the domain is known as dangerous. */
    public const REASON_MX_LISTED = "ERR_MX_LISTED";
    /** Domain known to trap unsolicited emails. */
    public const REASON_SVD = "ERR_SVD";
    /** The recipient server did not answer our check. */
    public const REASON_BL = "ERR_BL";
    /** The server delays its answer on purpose (greylisting): the address is probably valid. */
    public const REASON_GREYLIST = "ERR_GREYLIST";
    /** The server refuses that its addresses are checked. */
    public const REASON_CANT_CHECK_ONLINE = "ERR_CANTCHECKONLINE";
    /** The server did not answer in time. */
    public const REASON_TIMEOUT = "ERR_TIMEOUT";
    /** Connection to the server impossible. */
    public const REASON_CONNECTION = "ERR_CNX";
    /** The server closed the connection before the end of the check. */
    public const REASON_DISCONNECTED = "ERR_DISCONNECTED";
    /** The tests could not conclude. */
    public const REASON_NO_RESULT = "ERR_NORESULT";
    /** A previous sending to this address already bounced. */
    public const REASON_BOUNCE = "ERR_BOUNCE";
    /** Temporary bounce (mailbox full, server unavailable). */
    public const REASON_SOFT_BOUNCE = "ERR_SOFTBOUNCE";
    /** Bounce of unknown cause. */
    public const REASON_UNKNOWN_BOUNCE = "ERR_UNKNOWN_BOUNCE";
    /** No test server was available. */
    public const REASON_NO_SERVER_AVAILABLE = "ERR_NOSERVERAVAILABLE";
    /** Internal error on OxiBounce side: the address was not judged. */
    public const REASON_INTERNAL = "ERR_INTERNAL";
    /** Prefix of the internal error codes (SYSERR_CANTCHECKONLINE, SYSERR_DISCONNECTED…). */
    public const REASON_SYSTEM_ERROR_PREFIX = "SYSERR_";
    /** List results only: the list was stopped before this address was checked. */
    public const REASON_CANCELED = "CANCELED";
    /** List results only: empty line. */
    public const REASON_EMPTY = "EMPTY";

    private string $result = '';
    private string $domain = '';
    private bool $isDisposable = false;
    private bool $isFormatValid = false;
    private bool $isFreemail = false;
    private bool $isRisky = false;
    private bool $isRobot = false;
    private bool $isRole = false;
    private string $mailSystem = '';
    private string $reason = '';
    private string $suggestion = '';

    /**
     * Get the result of the test: RESULT_OK, RESULT_KO or RESULT_NOTSURE
     * (list results can also be RESULT_EMPTY or RESULT_CANCELED). "" while the test is PENDING.
     * For more details, see getReason().
     *
     * OK : The various tests performed by OxiBounce seem to indicate
     * that the address is valid and functional.
     * KO : The tests indicate that the address does not work (or no longer
     * works) and that it is not able to receive messages. This code is also
     * returned when the address is classified as “dangerous” (see the
     * associated detailed code for more information).
     * NOTSURE : The tests carried out do not make it possible to know if
     * the address works or not without carrying out a real sending. The
     * detailed code gives more indication of the reason for this
     * uncertainty.
     *
     * @return string
     */
    public function getResult(): string
    {
        return $this->result;
    }

    protected function setResult(mixed $result): void
    {
        $this->result = strtoupper(trim(self::toString($result)));
    }

    /**
     * Get the domain associated to the email address.
     *
     * @return string
     */
    public function getDomain(): string
    {
        return $this->domain;
    }

    protected function setDomain(mixed $domain): void
    {
        $this->domain = self::toString($domain);
    }

    /**
     * Indicates that the address is a disposable address. Disposable
     * addresses can be dangerous because they are not necessarily
     * associated with a single recipient (it is sometimes enough to know
     * the address to consult its contents). Never send messages
     * containing confidential information to such addresses.
     *
     * @return bool
     */
    public function isDisposable(): bool
    {
        return $this->isDisposable;
    }

    protected function setIsDisposable(mixed $isDisposable): void
    {
        $this->isDisposable = self::toBool($isDisposable);
    }

    /**
     * Indicates whether the address format is valid or not.
     *
     * @return bool
     */
    public function isFormatValid(): bool
    {
        return $this->isFormatValid;
    }

    protected function setIsFormatValid(mixed $isFormatValid): void
    {
        $this->isFormatValid = self::toBool($isFormatValid);
    }

    /**
     * Indicates that the address is a “free” address, therefore not
     * associated with a particular company.
     *
     * @return bool
     */
    public function isFreemail(): bool
    {
        return $this->isFreemail;
    }

    protected function setIsFreemail(mixed $isFreemail): void
    {
        $this->isFreemail = self::toBool($isFreemail);
    }

    /**
     * Indicates that the address or its domain is identified as potentially
     * dangerous. It is strongly recommended not to send to these
     * addresses to preserve your reputation.
     *
     * @return bool
     */
    public function isRisky(): bool
    {
        return $this->isRisky;
    }

    protected function setIsRisky(mixed $isRisky): void
    {
        $this->isRisky = self::toBool($isRisky);
    }

    /**
     * Indicates that the e-mail address appears to be associated with a
     * robot and not with a real person or a department of a company.
     * Behind some of these addresses are hidden spamtraps. So be very
     * careful.
     *
     * @return bool
     */
    public function isRobot(): bool
    {
        return $this->isRobot;
    }

    protected function setIsRobot(mixed $isRobot): void
    {
        $this->isRobot = self::toBool($isRobot);
    }

    /**
     * Indicates that the address is that of a department of a company or
     * that it is a generic address (type contact@…).
     *
     * @return bool
     */
    public function isRole(): bool
    {
        return $this->isRole;
    }

    protected function setIsRole(mixed $isRole): void
    {
        $this->isRole = self::toBool($isRole);
    }

    /**
     * Contains, if identified, the email system used by the owner of the
     * email address (e.g. "Microsoft"), else "".
     *
     * @return string
     */
    public function getMailSystem(): string
    {
        return $this->mailSystem;
    }

    protected function setMailSystem(mixed $mailSystem): void
    {
        $this->mailSystem = self::toString($mailSystem);
    }

    /**
     * The detailed reason for the result (see the REASON_* constants), e.g.
     * "ACCEPT_ALL" (domain that accepts every address), "ERR_DOESNOTEXIST", "ERR_NO_MX"…
     * Full list: https://faq.oxemis.com/en/faq/oxibounce/documentation-oxibounce-return-codes
     *
     * @return string
     */
    public function getReason(): string
    {
        return $this->reason;
    }

    protected function setReason(mixed $reason): void
    {
        $this->reason = self::toString($reason);
    }

    /**
     * In case of an invalid address, OxiBounce will be able to suggest a
     * correction (gmial.com at the link of gmail.com for example). To be
     * used with caution and manual validation of course. "" when there is none.
     *
     * @return string
     */
    public function getSuggestion(): string
    {
        return $this->suggestion;
    }

    protected function setSuggestion(mixed $suggestion): void
    {
        $this->suggestion = self::toString($suggestion);
    }

    /**
     * Maps the "ResultDetails" sub-object (GET /check and list results).
     * Every field is optional: a missing field keeps its default value.
     */
    protected function myMapFromStdClass(stdClass $test): void
    {

        $details = self::readField($test, 'ResultDetails', 'ResultDetail');
        if (!$details instanceof stdClass) {
            return;
        }

        $map = [
            'setDomain' => ['Domain'],
            'setIsDisposable' => ['IsDisposable'],
            'setIsFormatValid' => ['IsFormatValid'],
            'setIsFreemail' => ['IsFreemail'],
            'setIsRisky' => ['IsRisky'],
            'setIsRobot' => ['IsRobot'],
            'setIsRole' => ['IsRole'],
            'setMailSystem' => ['MailSystem', 'ResultMailSystem'],
            'setReason' => ['Reason', 'ResultDetail'],
            'setSuggestion' => ['Suggestion'],
        ];
        foreach ($map as $setter => $keys) {
            $value = self::readField($details, ...$keys);
            if ($value !== null) {
                $this->{$setter}($value);
            }
        }

    }

}
