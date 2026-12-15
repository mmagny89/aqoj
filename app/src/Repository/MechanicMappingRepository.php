<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MechanicMapping;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class MechanicMappingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MechanicMapping::class);
    }

    /** @return array<string, array{action: ?string, attribute: ?string}> bggMechanic => verbe / attribut */
    public function getMappings(): array
    {
        $rows = $this->createQueryBuilder('m')
            ->select('m.bggMechanic', 'm.action', 'm.attribute')
            ->getQuery()
            ->getArrayResult();

        $map = [];
        foreach ($rows as $row) {
            $map[$row['bggMechanic']] = ['action' => $row['action'], 'attribute' => $row['attribute']];
        }

        return $map;
    }
}
