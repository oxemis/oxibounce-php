<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Objects;

use DateTime;

/**
 * A list of email addresses uploaded to OxiBounce (GET /list, GET /list/{id}, POST /list).
 *
 * Life cycle: IMPORTING (file being read) → WAITING (ready, call ListAPI::startList())
 * → PENDING (analysis running) → DONE. A stopped list becomes CANCELED;
 * a file in which no address was found becomes ERROR.
 *
 * @see https://api.oxibounce.com/doc/#/list
 */
class EmailList extends ApiObject
{

    /** The analysis is running. */
    public const STATUS_PENDING = "PENDING";
    /** The analysis is complete: get the results with ListAPI::getListResults(). */
    public const STATUS_DONE = "DONE";
    /** The list is imported and waits for ListAPI::startList(). */
    public const STATUS_WAITING = "WAITING";
    /** The analysis was stopped with ListAPI::stopList() (results available for the addresses already checked). */
    public const STATUS_CANCELED = "CANCELED";
    /** The file is being imported: wait until the status becomes WAITING. */
    public const STATUS_IMPORTING = "IMPORTING";
    /** The import failed (e.g. no email address found in the file). */
    public const STATUS_ERROR = "ERROR";

    private int $id = 0;
    private string $name = '';
    private ?DateTime $createdAt = null;
    private ?DateTime $startedAt = null;
    private ?DateTime $endedAt = null;
    private ?int $nbEmails = null;
    private ?int $nbEmails_InvalidFormat = null;
    private ?int $nbEmails_Empty = null;
    private ?int $nbEmails_Duplicate = null;
    private ?int $totalCost = null;
    private string $status = '';

    /**
     * Get the ID of the list.
     *
     * @return int
     */
    public function getId(): int
    {
        return $this->id;
    }

    protected function setId(mixed $id): void
    {
        $this->id = self::toInt($id);
    }

    /**
     * Get the status of the list (see the STATUS_* constants).
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    protected function setStatus(mixed $status): void
    {
        $this->status = strtoupper(trim(self::toString($status)));
    }

    /**
     * Get the name of the list (based on the file name, without its ".csv" extension).
     *
     * @return string
     */
    public function getName(): string
    {
        return $this->name;
    }

    protected function setName(mixed $name): void
    {
        $this->name = self::toString($name);
    }

    /**
     * Get the creation date of the list (time zone given by the API).
     * The API always sends it; should it be missing, 1970-01-01 is returned.
     *
     * @return DateTime
     */
    public function getCreatedAt(): DateTime
    {
        return $this->createdAt ?? new DateTime('@0');
    }

    protected function setCreatedAt(mixed $createdAt): void
    {
        $this->createdAt = self::toDateTime($createdAt);
    }

    /**
     * Get the date when the analysis has been started (null if not started yet).
     *
     * @return DateTime|null
     */
    public function getStartedAt(): ?DateTime
    {
        return $this->startedAt;
    }

    protected function setStartedAt(mixed $startedAt): void
    {
        $this->startedAt = self::toDateTime($startedAt);
    }

    /**
     * Get the date when the analysis has ended (null if not ended yet).
     *
     * @return DateTime|null
     */
    public function getEndedAt(): ?DateTime
    {
        return $this->endedAt;
    }

    protected function setEndedAt(mixed $endedAt): void
    {
        $this->endedAt = self::toDateTime($endedAt);
    }

    /**
     * Get the number of emails in the list (null while the list is IMPORTING).
     *
     * @return int|null
     */
    public function getNbEmails(): ?int
    {
        return $this->nbEmails;
    }

    protected function setNbEmails(mixed $nbEmails): void
    {
        $this->nbEmails = self::toNullableInt($nbEmails);
    }

    /**
     * Get the number of invalid emails (based on the email format) in the list
     * (null while the list is IMPORTING).
     *
     * @return int|null
     */
    public function getNbEmails_InvalidFormat(): ?int
    {
        return $this->nbEmails_InvalidFormat;
    }

    protected function setNbEmails_InvalidFormat(mixed $nbEmailsInvalid): void
    {
        $this->nbEmails_InvalidFormat = self::toNullableInt($nbEmailsInvalid);
    }

    /**
     * Get the number of empty emails in the list (null while the list is IMPORTING).
     *
     * @return int|null
     */
    public function getNbEmails_Empty(): ?int
    {
        return $this->nbEmails_Empty;
    }

    protected function setNbEmails_Empty(mixed $nbEmailsEmpty): void
    {
        $this->nbEmails_Empty = self::toNullableInt($nbEmailsEmpty);
    }

    /**
     * Get the number of duplicate emails in the list (null while the list is IMPORTING).
     *
     * @return int|null
     */
    public function getNbEmails_Duplicate(): ?int
    {
        return $this->nbEmails_Duplicate;
    }

    protected function setNbEmails_Duplicate(mixed $nbEmailsDuplicate): void
    {
        $this->nbEmails_Duplicate = self::toNullableInt($nbEmailsDuplicate);
    }

    /**
     * Get the total cost of the list, in credits: the addresses that will really be checked
     * (empty lines, duplicates and invalid formats are not charged). Null while the list is IMPORTING.
     *
     * @return int|null
     */
    public function getTotalCost(): ?int
    {
        return $this->totalCost;
    }

    protected function setTotalCost(mixed $totalCost): void
    {
        $this->totalCost = self::toNullableInt($totalCost);
    }

}
