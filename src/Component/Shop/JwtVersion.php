<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Entity\User;
use App\Repository\UserRepository;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTDecodedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class JwtVersion
{
    public function __construct(private UserRepository $users)
    {
    }

    #[AsEventListener(event: Events::JWT_CREATED)]
    public function attachVersion(JWTCreatedEvent $event): void
    {
        $user = $event->getUser();

        if ($user instanceof User) {
            $claims = $event->getData();
            $claims['version'] = $user->authVersion;
            $event->setData($claims);
        }
    }

    #[AsEventListener(event: Events::JWT_DECODED)]
    public function verifyVersion(JWTDecodedEvent $event): void
    {
        $claims = (object) $event->getPayload();
        $user = $this->users->findOneByEmail($claims->username ?? '');

        if ($user === null || $user->isDeleted() || $user->authVersion !== ($claims->version ?? null)) {
            $event->markAsInvalid();
        }
    }
}

