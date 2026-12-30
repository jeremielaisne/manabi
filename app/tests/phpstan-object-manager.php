<?php

use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;

require __DIR__.'/bootstrap.php';

$kernel = new Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
$kernel->boot();

$doctrine = $kernel->getContainer()->get('doctrine');
$entityManager = $doctrine->getManager();
if (!$entityManager instanceof EntityManagerInterface) {
    throw new LogicException('The default Doctrine manager is not an ORM entity manager.');
}

return $entityManager;
