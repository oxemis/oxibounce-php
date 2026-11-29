<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Components;

use Oxemis\OxiBounce\OxiBounceClient;
use Oxemis\OxiBounce\OxiBounceException;
use Oxemis\OxiBounce\Objects\User;

/**
 * Class for https://api.oxibounce.com/doc/#/user
 */
class UserAPI extends Component
{

    public function __construct(OxiBounceClient $apiClient)
    {
        parent::__construct($apiClient);
    }

    /**
     * Get informations about your account: email, remaining credits and
     * last day of validity of the credits (inclusive, Paris time).
     *
     * Route: GET /user — https://api.oxibounce.com/doc/#/user/get_user
     *
     * @return User             Current user information.
     * @throws OxiBounceException 401 when the API login / password are invalid, 0 on network error.
     */
    public function getUser(): User
    {
        $o = $this->expectObject($this->request("GET", "/user"), "/user");
        return User::mapFromStdClass($o);
    }

}
