<?php

declare(strict_types=1);

namespace App\Component\Staff;

use App\Component\Shop\Input;
use App\Component\User\UserManager;
use App\Entity\User;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use stdClass;
use Symfony\Component\HttpFoundation\Request;

use function array_diff;
use function array_is_list;
use function array_unique;
use function array_values;
use function ctype_digit;
use function implode;
use function in_array;
use function is_array;
use function json_decode;
use function json_encode;
use function sort;
use function trim;

final readonly class Directory
{
    public function __construct(private Connection $db, private UserManager $users)
    {
    }

    public function assign(User $actor, User $target, mixed $roles): void
    {
        if ($target->isDeleted() || !is_array($roles) || !array_is_list($roles)) {
            Input::reject('roles');
        }

        foreach ($roles as $role) {
            if (!in_array($role, Permissions::ROLES, true)) {
                Input::reject('roles');
            }
        }

        if ($actor->getId() === $target->getId() && !in_array('ROLE_ADMIN', $roles, true)) {
            Input::reject('roles');
        }
        $old = array_values($target->getRoles());
        $next = array_values(array_unique([...array_diff($old, Permissions::ROLES),...$roles]));
        sort($old);
        sort($next);

        if ($old !== $next) {
            $target->setRoles(array_values(array_diff($next, ['ROLE_USER'])));
            $target->authVersion++;
            $this->users->save($target, true);
        }
    }

    public function listAccounts(Request $request, bool $staff): object
    {
        $query = $this->db->createQueryBuilder()->from('user')->where('deleted_at IS NULL');
        $email = trim($request->query->getString('email'));

        if ($staff && $email !== '') {
            $query->andWhere('email = :email')->setParameter('email', $email);
        } else {
            $conditions = [];

            foreach (Permissions::ROLES as $index => $role) {
                $conditions[] = 'JSON_CONTAINS(roles,:role'.$index.')';
                $query->setParameter('role'.$index, json_encode($role));
            }
            $query->andWhere(($staff ? '' : 'NOT ').'('.implode(' OR ', $conditions).')');
        }
        $page = $this->paginate($request, $query, $staff ? 'id,email,name,roles' : 'id,email,name');

        foreach ($page->items as $row) {
            if ($staff) {
                $row->roles = array_values((array)json_decode($row->roles));
            }
        }
        return $page;
    }

    public function listLogs(Request $request): object
    {
        $query = $this->db->createQueryBuilder()->from('shop_audit_log');

        foreach (['actor','action','entityType','entityId','from','to'] as $key) {
            $value = trim($request->query->getString($key));

            if ($value === '') {
                continue;
            }

            if ($key === 'entityId' && !ctype_digit($value)) {
                Input::reject('entityId');
            }
            $column = match($key) {
                'actor' => ctype_digit($value) ? 'actor_id' : 'actor_email',
                'action' => 'action',
                'entityType' => 'entity_type',
                'entityId' => 'entity_id',
                'from','to' => 'created_at',
            };
            $operator = '=';

            if ($key === 'from' || $key === 'to') {
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

                if ($date === false || $date->format('Y-m-d') !== $value) {
                    Input::reject($key);
                }
                $value = $date->getTimestamp() + ($key === 'to' ? 86400 : 0);
                $operator = $key === 'from' ? '>=' : '<';
            }
            $query->andWhere($column.$operator.':'.$key)->setParameter($key, $value);
        }
        $page = $this->paginate($request, $query, 'id, actor_id,actor_email,actor_roles,action,entity_type AS entityType,entity_id AS entityId,changes,ip_address AS ipAddress,created_at AS createdAt');

        foreach ($page->items as $row) {
            $row->actor = new stdClass();
            $row->actor->id = $row->actor_id;
            $row->actor->email = $row->actor_email;
            $row->actor->roles = json_decode($row->actor_roles);
            $row->changes = json_decode($row->changes);
            unset($row->actor_id,$row->actor_email,$row->actor_roles);
        }
        return $page;
    }

    private function paginate(Request $request, QueryBuilder $query, string $fields): object
    {
        $page = new stdClass();
        $page->page = Input::number($request->query->getInt('page', 1), 'page', 1);
        $page->limit = Input::number($request->query->getInt('limit', 25), 'limit', 1);

        if ($page->limit > 100) {
            Input::reject('limit');
        }
        $page->total = (int)$query->select('COUNT(*)')->fetchOne();
        $page->items = [];
        $rows = $query->select($fields)->orderBy('id', 'DESC')->setFirstResult(($page->page - 1) * $page->limit)->setMaxResults($page->limit)->executeQuery();

        foreach ($rows->iterateAssociative() as $row) {
            $page->items[] = (object)$row;
        }
        return $page;
    }
}
