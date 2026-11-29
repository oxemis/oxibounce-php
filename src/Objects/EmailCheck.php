<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Objects;

/**
 * A check started on one email address (answer of POST /check).
 * Keep it (or its ID) to get the result later.
 *
 * @see https://api.oxibounce.com/doc/#/check/post_check
 */
class EmailCheck extends ApiObject
{

    /** The check is still running. */
    public const STATUS_PENDING = "PENDING";
    /** The check is complete: the result is available. */
    public const STATUS_DONE = "DONE";
    /** List results only: the line of the file was empty (not checked, not charged). */
    public const STATUS_EMPTY = "EMPTY";
    /** List results only: the address is a duplicate of another line (not checked, not charged). */
    public const STATUS_DUPLICATE = "DUPLICATE";
    /** List results only: the address has an invalid format (not checked online, not charged). */
    public const STATUS_INVALID = "INVALID";

    private int $id = 0;
    private string $email = '';
    private string $status = self::STATUS_PENDING;

    /**
     * Get the ID of the check (needed to get the result with CheckAPI::getCheckResultAsyncFromId()).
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
     * Get the email of the check.
     *
     * @return string
     */
    public function getEmail(): string
    {
        return $this->email;
    }

    protected function setEmail(mixed $email): void
    {
        $this->email = self::toString($email);
    }

    /**
     * Get the status of the check: STATUS_PENDING or STATUS_DONE.
     * Lines of a list result can also be STATUS_EMPTY, STATUS_DUPLICATE or STATUS_INVALID.
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    protected function setStatus(mixed $status): void
    {
        $status = strtoupper(trim(self::toString($status)));
        if ($status !== '') {
            $this->status = $status;
        }
    }

    /**
     * True when the check is complete (status DONE).
     */
    public function isDone(): bool
    {
        return $this->status === self::STATUS_DONE;
    }

    /**
     * True when the check is still running (status PENDING).
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

}
