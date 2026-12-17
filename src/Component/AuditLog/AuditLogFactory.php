<?php

declare(strict_types=1);

namespace App\Component\AuditLog;

use App\Entity\AuditLog;
use App\Entity\User;

use function array_values;
use function time;

final class AuditLogFactory
{
    public function create(?User $actor, ?string $ip): AuditLog
    {
        $row = new AuditLog();
        $row->createdAt = time();
        $row->ipAddress = $ip;
        $row->actorId = $actor?->getId() ?? 0;
        $row->actorEmail = $actor?->getEmail() ?? 'console@localhost';
        $row->actorRoles = array_values($actor?->getRoles() ?? []);
        return $row;
    }
}
