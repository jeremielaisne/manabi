<?php

namespace App\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\SecurityExtension;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

final class NavigationTest extends TestCase
{
    public function testPedagogicalManagementLinksAreShownOnlyToAdministrators(): void
    {
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::once())
            ->method('isGranted')
            ->with('ROLE_ADMIN')
            ->willReturn(false);

        $navigation = $this->twig($authorizationChecker)->render('partials/_main_navigation.html.twig', [
            'currentPath' => '/course',
        ]);

        self::assertStringNotContainsString('sidebar-navigation', $navigation);
        self::assertStringNotContainsString('/app_course_index', $navigation);
        self::assertStringNotContainsString('/app_course_generation', $navigation);
    }

    public function testAdministratorSeesAllContentAndCourseGenerationLinks(): void
    {
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::once())
            ->method('isGranted')
            ->with('ROLE_ADMIN')
            ->willReturn(true);

        $navigation = $this->twig($authorizationChecker)->render('partials/_main_navigation.html.twig', [
            'currentPath' => '/course/1',
        ]);

        self::assertStringContainsString('Matières', $navigation);
        self::assertStringContainsString('Cours', $navigation);
        self::assertStringContainsString('Leçons', $navigation);
        self::assertStringContainsString('Exercices', $navigation);
        self::assertStringContainsString('Générer un cours avec l’IA', $navigation);
        self::assertStringContainsString('href="/app_subject_index"', $navigation);
        self::assertStringContainsString('href="/app_course_index"', $navigation);
        self::assertStringContainsString('href="/app_lesson_index"', $navigation);
        self::assertStringContainsString('href="/app_exercise_index"', $navigation);
        self::assertStringContainsString('href="/app_course_generation"', $navigation);
        self::assertStringContainsString('aria-current="page"', $navigation);
    }

    public function testTurboDriveIsDisabledInTheStimulusControllerConfiguration(): void
    {
        $configuration = json_decode(
            file_get_contents(dirname(__DIR__, 2).'/assets/controllers.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        self::assertFalse($configuration['controllers']['@symfony/ux-turbo']['turbo-core']['enabled']);
    }

    private function twig(AuthorizationCheckerInterface $authorizationChecker): Environment
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2).'/templates'));
        $twig->addExtension(new SecurityExtension($authorizationChecker));
        $twig->addFunction(new TwigFunction('path', static fn (string $route): string => '/'.$route));

        return $twig;
    }
}
