<?php

namespace Acme\Service;

use Acme\Entity\User;
use Psr\Log\LoggerInterface;

class Mailer
{
    private $swift;
    private $logger;

    public function __construct(\Swift_Mailer $swift, LoggerInterface $logger)
    {
        $this->swift = $swift;
        $this->logger = $logger;
    }

    public function sendWelcome($email)
    {
        $message = new \Swift_Message('Welcome');
        $message->setTo(array($email));
        $message->setBodyText('Hello');

        if (is_null($email)) {
            $this->logger->warn('No recipient');
            return false;
        }

        return $this->swift->send($message) > 0;
    }

    public function greet(User $user)
    {
        return 'Hello ' . $user->getFullName();
    }
}
