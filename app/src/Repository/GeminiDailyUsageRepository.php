<?php

namespace App\Repository;

use App\Entity\GeminiDailyUsage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GeminiDailyUsage>
 */
class GeminiDailyUsageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GeminiDailyUsage::class);
    }

    public function incrementIfBelowLimit(\DateTimeImmutable $date, int $limit): bool
    {
        $affectedRows = $this->getEntityManager()->getConnection()->executeStatement(
            <<<'SQL'
                INSERT INTO gemini_daily_usage (usage_date, call_count)
                VALUES (:usage_date, 1)
                ON CONFLICT (usage_date) DO UPDATE
                SET call_count = call_count + 1
                WHERE call_count < :daily_limit
                SQL,
            [
                'usage_date' => $date->format('Y-m-d'),
                'daily_limit' => $limit,
            ],
            [
                'usage_date' => ParameterType::STRING,
                'daily_limit' => ParameterType::INTEGER,
            ]
        );

        return 1 === $affectedRows;
    }

    public function countForDate(\DateTimeImmutable $date): int
    {
        $count = $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT call_count FROM gemini_daily_usage WHERE usage_date = :usage_date',
            ['usage_date' => $date->format('Y-m-d')],
            ['usage_date' => ParameterType::STRING]
        );

        return false === $count ? 0 : (int) $count;
    }
}
