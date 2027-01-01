<?php

namespace App\DataFixtures;

use App\Entity\LearningDomain;
use App\Entity\Subject;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        // Domains
        $languages = new LearningDomain();
        $languages->setName('Langues');
        $languages->setSlug('langues');
        $languages->setDescription('Apprentissage des langues étrangères.');

        $music = new LearningDomain();
        $music->setName('Musique');
        $music->setSlug('musique');
        $music->setDescription('Solfège et théorie musicale.');

        $manager->persist($languages);
        $manager->persist($music);

        // Subjects
        $english = new Subject();
        $english->setName('Anglais');
        $english->setSlug('anglais');
        $english->setDescription('Apprentissage de la langue anglaise.');
        $english->setLearningDomain($languages);
        $english->setIsActive(true);

        $japanese = new Subject();
        $japanese->setName('Japonais');
        $japanese->setSlug('japonais');
        $japanese->setDescription('Apprentissage de la langue japonaise.');
        $japanese->setLearningDomain($languages);
        $japanese->setIsActive(true);

        $musicSolf = new Subject();
        $musicSolf->setName('Solfège');
        $musicSolf->setSlug('solfege');
        $musicSolf->setDescription('Apprentissage du solfège et de la théorie musicale.');
        $musicSolf->setLearningDomain($music);
        $musicSolf->setIsActive(true);

        $musicTheory = new Subject();
        $musicTheory->setName('Théorie musicale');
        $musicTheory->setSlug('theorie-musicale');
        $musicTheory->setDescription('Comprendre les principes de la musique.');
        $musicTheory->setLearningDomain($music);
        $musicTheory->setIsActive(true);

        $chess = $manager->getRepository(Subject::class)->findOneBy(['slug' => 'echecs']);
        if (!$chess instanceof Subject) {
            $games = $manager->getRepository(LearningDomain::class)->findOneBy(['slug' => 'jeux']);
            if (!$games instanceof LearningDomain) {
                $games = (new LearningDomain())
                    ->setName('Jeux')
                    ->setSlug('jeux')
                    ->setDescription('Apprentissage des jeux de stratégie.');
                $manager->persist($games);
            }

            $chess = (new Subject())
                ->setName('Échecs')
                ->setSlug('echecs')
                ->setDescription('Apprentissage du jeu d’échecs.')
                ->setIsActive(true);
            $chess->setLearningDomain($games);
            $manager->persist($chess);
        }

        $manager->persist($english);
        $manager->persist($japanese);
        $manager->persist($musicTheory);
        $manager->persist($musicSolf);

        $manager->flush();
    }
}
