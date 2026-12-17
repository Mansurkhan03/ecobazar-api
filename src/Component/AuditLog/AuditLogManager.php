<?php

declare(strict_types=1);

namespace App\Component\AuditLog;

use App\Entity\AuditLog;
use Doctrine\DBAL\Connection;

use function json_encode;

use const JSON_THROW_ON_ERROR;

final readonly class AuditLogManager
{
    public function __construct(private Connection $db)
    {
    }

    public function append(AuditLog $row): void
    {
        $this->db->executeStatement('INSERT INTO shop_audit_log
          (actor_id,actor_email,actor_roles,action,entity_type,entity_id,changes,ip_address,created_at)
          VALUES (?,?,?,?,?,?,?,?,?)', [
            $row->actorId,$row->actorEmail,json_encode($row->actorRoles, JSON_THROW_ON_ERROR),
            $row->action,$row->entityType,$row->entityId,json_encode($row->changes, JSON_THROW_ON_ERROR),
            $row->ipAddress,$row->createdAt,
        ]);
    }
}
