<?php

namespace Acme\Controller;

use Acme\Entity\User;
use Acme\Service\Mailer;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Address;

class UserController
{
    const ROLE_ADMIN = 'admin';

    private $connection;
    private $mailer;

    public function __construct($connection, Mailer $mailer)
    {
        $this->connection = $connection;
        $this->mailer = $mailer;
    }

    public function show(Request $request)
    {
        $id = $request->query->get('id');
        $result = mysqli_query($this->connection, "SELECT * FROM users WHERE id = " . $id);
        $row = mysqli_fetch_assoc($result);

        $user = new User($row['name'], $row['email']);
        if (strpos($user->getEmail(), '@') === false) {
            return new Response('invalid', 400);
        }

        $address = new Address($user->getEmail());
        $this->mailer->sendWelcome($address->getAddress());

        return new Response('<h1>Hello ' . $request->query->get('name') . '</h1>');
    }

    public function search()
    {
        echo 'You searched for ' . $_GET['q'];
        system('grep ' . $_GET['q'] . ' /var/log/app.log');
    }
}
