<?php

namespace App\Controller;

use App\AI\GeminiUsageTracker;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_dashboard')]
    public function index(GeminiUsageTracker $usageTracker): Response
    {
        $todayCallCount = $usageTracker->getTodayCallCount();
        $dailyLimit = $usageTracker->getDailyLimit();

        return $this->render('dashboard/index.html.twig', [
            'gemini_usage' => [
                'calls' => $todayCallCount,
                'limit' => $dailyLimit,
                'remaining' => max(0, $dailyLimit - $todayCallCount),
                'progress_value' => min($todayCallCount, $dailyLimit),
            ],
        ]);
    }
}
