<?php

namespace App\AI;

use App\Enum\ContentGenerationErrorCategory;
use App\Repository\GeminiDailyUsageRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class GeminiUsageTracker
{
    private const TIMEZONE = 'Europe/Paris';

    public function __construct(
        private readonly GeminiDailyUsageRepository $usageRepository,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly int $dailyLimit,
    ) {
        if ($dailyLimit < 1) {
            throw new \InvalidArgumentException('The Gemini daily limit must be a positive integer.');
        }
    }

    public function recordCallOrFail(): void
    {
        if (!$this->usageRepository->incrementIfBelowLimit($this->today(), $this->dailyLimit)) {
            throw new ContentGenerationException($this->translator->trans('ai.error.daily_limit_reached', ['%limit%' => $this->dailyLimit], 'messages'), ContentGenerationErrorCategory::DailyLimitReached);
        }
    }

    public function getTodayCallCount(): int
    {
        return $this->usageRepository->countForDate($this->today());
    }

    public function getDailyLimit(): int
    {
        return $this->dailyLimit;
    }

    private function today(): \DateTimeImmutable
    {
        return $this->clock->now()
            ->setTimezone(new \DateTimeZone(self::TIMEZONE))
            ->setTime(0, 0);
    }
}
