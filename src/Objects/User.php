<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Objects;

use DateTime;

/**
 * Your OxiBounce account, as returned by GET /user.
 *
 * @see https://api.oxibounce.com/doc/#/user
 */
class User extends ApiObject
{

    private string $email = '';
    private int $credits = 0;
    private ?DateTime $creditsValidBefore = null;

    /**
     * Email associated with the account ("" if the account has none).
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
     * Remaining Credits (one credit = one email address checked).
     *
     * @return int
     */
    public function getCredits(): int
    {
        return $this->credits;
    }

    protected function setCredits(mixed $credits): void
    {
        $this->credits = self::toInt($credits);
    }

    /**
     * Last day of validity of your credits, **inclusive**: the credits can still be used
     * during that whole day (Paris time) and expire the next day.
     *
     * The date is returned at 00:00, Europe/Paris time zone.
     * Null when the account has never received credits.
     *
     * ```php
     * $lastDay = $user->getCreditsValidBefore();
     * if ($lastDay !== null) {
     *     echo "Credits valid until " . $lastDay->format('Y-m-d') . " (included)";
     * }
     * ```
     *
     * @return DateTime|null
     */
    public function getCreditsValidBefore(): ?DateTime
    {
        return $this->creditsValidBefore;
    }

    protected function setCreditsValidBefore(mixed $creditsValidBefore): void
    {
        $this->creditsValidBefore = self::toCalendarDay($creditsValidBefore);
    }

}
