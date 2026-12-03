<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

// Style de base de l'agence (installer-qualite-php.sh). Un projet le durcit en ajoutant des règles
// (`final_class`, par exemple) ; la porte « Style du code » de la CI lit ce fichier.
$finder = (new Finder())
    ->in(array_filter([__DIR__.'/src', __DIR__.'/tests'], 'is_dir'))
    ->exclude(['var', 'migrations']);

return (new Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        '@Symfony:risky' => true,
        'declare_strict_types' => true,
        'global_namespace_import' => false,
        'phpdoc_to_comment' => false,
    ])
    ->setFinder($finder);
