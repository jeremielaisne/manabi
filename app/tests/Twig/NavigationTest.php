<?php

namespace App\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\SecurityExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;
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
            'currentPath' => '/courses/japanese',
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
        self::assertStringContainsString('href="/courses/english"', $navigation);
        self::assertStringContainsString('href="/courses/japanese"', $navigation);
        self::assertStringContainsString('href="/courses/chess"', $navigation);
        self::assertStringContainsString('href="/courses/music-theory"', $navigation);
        self::assertStringContainsString('aria-current="page"', $navigation);
        self::assertStringNotContainsString('ADMINISTRATION', $navigation);
        self::assertStringNotContainsString('/app_course_index', $navigation);
        self::assertStringNotContainsString('/app_course_generation', $navigation);
    }

    public function testAdministratorNavigationContainsOnlyLessonAndExerciseGeneration(): void
    {
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::once())
            ->method('isGranted')
            ->with('ROLE_ADMIN')
            ->willReturn(true);

        $navigation = $this->twig($authorizationChecker)->render('partials/_main_navigation.html.twig', [
            'currentPath' => '/admin/lesson-generation',
        ]);

        self::assertStringContainsString('LANGUE', $navigation);
        self::assertStringContainsString('AUTRE', $navigation);
        self::assertStringContainsString('ADMINISTRATION', $navigation);
        self::assertStringContainsString('Générer une leçon', $navigation);
        self::assertStringContainsString('Générer un exercice', $navigation);
        self::assertStringNotContainsString('Matières', $navigation);
        self::assertStringNotContainsString('Cours</a>', $navigation);
        self::assertStringNotContainsString('Leçons</a>', $navigation);
        self::assertStringNotContainsString('Exercices</a>', $navigation);
        self::assertStringNotContainsString('app_subject_index', $navigation);
        self::assertStringNotContainsString('app_course_index', $navigation);
        self::assertStringNotContainsString('app_lesson_index', $navigation);
        self::assertStringNotContainsString('app_exercise_index', $navigation);
        self::assertStringContainsString('href="/admin/lesson-generation"', $navigation);
        self::assertStringContainsString('href="/admin/exercise-generation"', $navigation);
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
        $translator = new Translator('fr');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', [
            'navigation.primary_label' => 'Navigation principale',
            'navigation.languages' => 'LANGUE',
            'navigation.english' => 'Anglais',
            'navigation.japanese' => 'Japonais',
            'navigation.other' => 'AUTRE',
            'navigation.chess' => 'Échecs',
            'navigation.solfege' => 'Solfège',
            'navigation.administration' => 'ADMINISTRATION',
            'navigation.generate_lesson' => 'Générer une leçon',
            'navigation.generate_exercise' => 'Générer un exercice',
        ], 'fr', 'messages');
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addFunction(new TwigFunction('path', static function (string $route, array $parameters = []): string {
            if ('app_learning_space_lessons' === $route) {
                return '/courses/'.$parameters['slug'];
            }
            if ('app_lesson_generation' === $route) {
                return '/admin/lesson-generation';
            }
            if ('app_exercise_generation' === $route) {
                return '/admin/exercise-generation';
            }

            return '/'.$route;
        }));

        return $twig;
    }
}
