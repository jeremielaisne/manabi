<?php

namespace App\Entity\Traits;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

trait TimestampableTrait
{
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function initializeTimestamps(\DateTimeImmutable $timestamp): void
    {
        $this->createdAt = $timestamp;
        $this->updatedAt = $timestamp;
    }

    public function touchUpdatedAt(\DateTimeImmutable $timestamp): void
    {
        $this->updatedAt = $timestamp;
    }
}
