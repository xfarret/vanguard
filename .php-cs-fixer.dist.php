<?php

declare(strict_types=1);

// Style de code : PSR-12, vérifié par le hook pre-commit et par la CI.
$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['var', 'vendor', 'laravel-legacy', 'docs'])
    ->notPath(['config/reference.php', 'config/bundles.php', 'importmap.php']);

return (new PhpCsFixer\Config())
    ->setRules([
        '@PSR12' => true,
        'declare_strict_types' => true,
    ])
    ->setRiskyAllowed(true)
    ->setFinder($finder);
