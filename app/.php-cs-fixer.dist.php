<?php

$finder = (new PhpCsFixer\Finder())
    ->name(['*.php', 'console', 'phpunit'])
    ->in(__DIR__)
    ->exclude(['vendor', 'var', 'public/assets', 'public/bundles'])
    ->notPath('config/reference.php')
;

return (new PhpCsFixer\Config())
    ->setRules([
        '@Symfony' => true,
    ])
    ->setFinder($finder)
    ->setCacheFile(__DIR__.'/var/cache/.php-cs-fixer.cache')
;
