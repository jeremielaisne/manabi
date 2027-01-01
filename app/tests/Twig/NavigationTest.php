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
    public function testLearningSpacesAreVisibleToNonAdministratorsAndAdminLinksAreHidden(): void
    {
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::once())
            ->method('isGranted')
            ->with('ROLE_ADMIN')
            ->willReturn(false);

        $navigation = $this->twig($authorizationChecker)->render('partials/_main_navigation.html.twig', [
            'currentPath' => '/mes-cours/japonais',
        ]);

        self::assertStringContainsString('sidebar-navigation', $navigation);
        self::assertStringContainsString('LANGUE', $navigation);
        self::assertStringContainsString('AUTRE', $navigation);
        self::assertStringContainsString('Anglais', $navigation);
        self::assertStringContainsString('Japonais', $navigation);
        self::assertStringContainsString('Échecs', $navigation);
        self::assertStringContainsString('Solfège', $navigation);
        self::assertStringContainsString('🇬🇧</span> Anglais', $navigation);
        self::assertStringContainsString('🇯🇵</span> Japonais', $navigation);
        self::assertStringContainsString('♞</span> Échecs', $navigation);
        self::assertStringContainsString('🎼</span> Solfège', $navigation);
        self::assertStringContainsString('href="/mes-cours/anglais"', $navigation);
        self::assertStringContainsString('href="/mes-cours/japonais"', $navigation);
        self::assertStringContainsString('href="/mes-cours/echecs"', $navigation);
        self::assertStringContainsString('href="/mes-cours/solfege"', $navigation);
        self::assertStringContainsString('aria-current="page"', $navigation);
        self::assertStringNotContainsString('ADMINISTRATION', $navigation);
        self::assertStringNotContainsString('/app_course_index', $navigation);
        self::assertStringNotContainsString('/app_course_generation', $navigation);
    }

    public function testAdministratorNavigationContainsOnlyCourseGeneration(): void
    {
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::once())
            ->method('isGranted')
            ->with('ROLE_ADMIN')
            ->willReturn(true);

        $navigation = $this->twig($authorizationChecker)->render('partials/_main_navigation.html.twig', [
            'currentPath' => '/admin/course-generation',
        ]);

        self::assertStringContainsString('LANGUE', $navigation);
        self::assertStringContainsString('AUTRE', $navigation);
        self::assertStringContainsString('ADMINISTRATION', $navigation);
        self::assertStringContainsString('Générer un cours', $navigation);
        self::assertStringNotContainsString('Matières', $navigation);
        self::assertStringNotContainsString('Cours</a>', $navigation);
        self::assertStringNotContainsString('Leçons</a>', $navigation);
        self::assertStringNotContainsString('Exercices</a>', $navigation);
        self::assertStringNotContainsString('app_subject_index', $navigation);
        self::assertStringNotContainsString('app_course_index', $navigation);
        self::assertStringNotContainsString('app_lesson_index', $navigation);
        self::assertStringNotContainsString('app_exercise_index', $navigation);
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
        $twig->addFunction(new TwigFunction('path', static function (string $route, array $parameters = []): string {
            if ('app_learning_space_lessons' === $route) {
                return '/mes-cours/'.$parameters['slug'];
            }

            return '/'.$route;
        }));

        return $twig;
    }
}
