<?php

namespace App\EventSubscriber;

use App\Entity\Exercise;
use App\Entity\Lesson;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;

#[AsDoctrineListener(event: Events::prePersist)]
#[AsDoctrineListener(event: Events::preUpdate)]
final class AuditMetadataListener
{
    public function __construct(
        private readonly Security $security,
        private readonly ClockInterface $clock,
    ) {
    }

    public function prePersist(PrePersistEventArgs $event): void
    {
        $entity = $event->getObject();
        if (!$entity instanceof Lesson && !$entity instanceof Exercise) {
            return;
        }

        $entity->initializeTimestamps($this->clock->now());
        $entity->initializeBlame($this->security->getUser()?->getUserIdentifier());
    }

    public function preUpdate(PreUpdateEventArgs $event): void
    {
        $entity = $event->getObject();
        if (!$entity instanceof Lesson && !$entity instanceof Exercise) {
            return;
        }

        $entity->touchUpdatedAt($this->clock->now());
        $entity->updateBlame($this->security->getUser()?->getUserIdentifier());

        $objectManager = $event->getObjectManager();
        $objectManager->getUnitOfWork()->recomputeSingleEntityChangeSet(
            $objectManager->getClassMetadata($entity::class),
            $entity
        );
    }
}
