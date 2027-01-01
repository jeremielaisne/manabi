<?php

namespace App\Enum;

enum SubjectUrlSlug: string
{
    case English = 'english';
    case Japanese = 'japanese';
    case Chess = 'chess';
    case MusicTheory = 'music-theory';
    case MusicalTheory = 'musical-theory';

    public function databaseSlug(): string
    {
        return match ($this) {
            self::English => 'anglais',
            self::Japanese => 'japonais',
            self::Chess => 'echecs',
            self::MusicTheory => 'solfege',
            self::MusicalTheory => 'theorie-musicale',
        };
    }

    public function translationKey(): string
    {
        return match ($this) {
            self::English => 'navigation.english',
            self::Japanese => 'navigation.japanese',
            self::Chess => 'navigation.chess',
            self::MusicTheory => 'navigation.solfege',
            self::MusicalTheory => 'subject.musical_theory',
        };
    }

    public function learningDomainTranslationKey(): string
    {
        return match ($this) {
            self::English, self::Japanese => 'learning_domain.languages',
            self::Chess => 'learning_domain.games',
            self::MusicTheory, self::MusicalTheory => 'learning_domain.music',
        };
    }

    public static function fromDatabaseSlug(?string $databaseSlug): ?self
    {
        foreach (self::cases() as $subjectUrlSlug) {
            if ($subjectUrlSlug->databaseSlug() === $databaseSlug) {
                return $subjectUrlSlug;
            }
        }

        return null;
    }
}
