<?php

namespace App\Entity;

use App\Repository\GeminiDailyUsageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: GeminiDailyUsageRepository::class)]
#[ORM\Table(name: 'gemini_daily_usage')]
class GeminiDailyUsage
{
    #[ORM\Id]
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $usageDate = null;

    #[ORM\Column]
    private int $callCount = 0;

    public function getUsageDate(): ?\DateTimeImmutable
    {
        return $this->usageDate;
    }

    public function setUsageDate(\DateTimeImmutable $usageDate): static
    {
        $this->usageDate = $usageDate;

        return $this;
    }

    public function getCallCount(): int
    {
        return $this->callCount;
    }

    public function setCallCount(int $callCount): static
    {
        $this->callCount = $callCount;

        return $this;
    }
}
