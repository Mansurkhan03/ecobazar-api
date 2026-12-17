<?php

declare(strict_types=1);

namespace App\Component\Staff;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

use function str_starts_with;
use function substr;

final class StaffVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return str_starts_with($attribute, 'shop.');
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }
        $key = match($attribute) {
            'shop.resource' => match($subject) {
                'orders' => 'orders',
                'products','categories' => 'catalog',
                default => 'administration',
            },
            default => substr($attribute, 5),
        };
        return Permissions::getFlags($user)->$key ?? false;
    }
}
