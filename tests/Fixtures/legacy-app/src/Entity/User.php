<?php

namespace Acme\Entity;

use Acme\Controller\UserController;

class User
{
    private $name;
    private $email;
    private $roles = array();

    public function __construct($name, $email)
    {
        $this->name = $name;
        $this->email = $email;
        $this->roles = array(UserController::ROLE_ADMIN);
    }

    public function getName()
    {
        return $this->name;
    }

    public function getEmail()
    {
        return $this->email;
    }

    public function isAdmin()
    {
        return in_array(UserController::ROLE_ADMIN, $this->roles);
    }

    /**
     * @deprecated use getName() instead
     */
    public function getFullName()
    {
        return $this->name;
    }

    private function legacyHash($value)
    {
        return md5($value);
    }
}
