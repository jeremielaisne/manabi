<?php

namespace App\Entity\Traits;

use Doctrine\ORM\Mapping as ORM;

trait BlameableTrait
{
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $createdBy = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $updatedBy = null;

    public function getCreatedBy(): ?string
    {
        return $this->createdBy;
    }

    public function getUpdatedBy(): ?string
    {
        return $this->updatedBy;
    }

    public function initializeBlame(?string $userIdentifier): void
    {
        $this->createdBy = $userIdentifier;
        $this->updatedBy = $userIdentifier;
    }

    public function updateBlame(?string $userIdentifier): void
    {
        $this->updatedBy = $userIdentifier;
    }
}
