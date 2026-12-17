<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly:true)]
#[ORM\Table(name:'shop_audit_log')]
class AuditLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type:'bigint')]
    public ?int $id = null;
    #[ORM\Column]
    public int $actorId;
    #[ORM\Column]
    public string $actorEmail;
    #[ORM\Column(type:'json')]
    public array $actorRoles;
    #[ORM\Column(length:80)]
    public string $action;
    #[ORM\Column(length:50)]
    public string $entityType;
    #[ORM\Column]
    public int $entityId;
    #[ORM\Column(type:'json')]
    public mixed $changes;
    #[ORM\Column(length:45, nullable:true)]
    public ?string $ipAddress;
    #[ORM\Column(type:'bigint')]
    public int $createdAt;
}
