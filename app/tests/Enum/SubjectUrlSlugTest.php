<?php

namespace App\Tests\Enum;

use App\Enum\SubjectUrlSlug;
use PHPUnit\Framework\TestCase;

final class SubjectUrlSlugTest extends TestCase
{
    public function testEnglishUrlSlugsMapToExistingSubjectSlugs(): void
    {
        self::assertSame('anglais', SubjectUrlSlug::English->databaseSlug());
        self::assertSame('japonais', SubjectUrlSlug::Japanese->databaseSlug());
        self::assertSame('echecs', SubjectUrlSlug::Chess->databaseSlug());
        self::assertSame('solfege', SubjectUrlSlug::MusicTheory->databaseSlug());
        self::assertSame('theorie-musicale', SubjectUrlSlug::MusicalTheory->databaseSlug());
    }

    public function testDatabaseSubjectSlugsResolveToEnglishUrlSlugs(): void
    {
        self::assertSame(SubjectUrlSlug::English, SubjectUrlSlug::fromDatabaseSlug('anglais'));
        self::assertSame(SubjectUrlSlug::Japanese, SubjectUrlSlug::fromDatabaseSlug('japonais'));
        self::assertSame(SubjectUrlSlug::Chess, SubjectUrlSlug::fromDatabaseSlug('echecs'));
        self::assertSame(SubjectUrlSlug::MusicTheory, SubjectUrlSlug::fromDatabaseSlug('solfege'));
        self::assertSame(SubjectUrlSlug::MusicalTheory, SubjectUrlSlug::fromDatabaseSlug('theorie-musicale'));
        self::assertNull(SubjectUrlSlug::fromDatabaseSlug('unknown'));
    }
}
