<?php

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

return (new Config())->setRiskyAllowed(true)->setUsingCache(false)->setRules([
    '@PSR12' => true,
    'single_blank_line_at_eof' => false,
    'ordered_imports' => ['imports_order' => ['class', 'function', 'const']],
    'native_function_invocation' => ['include' => ['@all'], 'scope' => 'namespaced'],
    'no_unused_imports' => true,
    'fully_qualified_strict_types' => ['import_symbols' => true],
    'global_namespace_import' => ['import_classes' => true, 'import_functions' => true],
    'blank_line_before_statement' => ['statements' => ['if', 'foreach', 'switch', 'for', 'while', 'try']],
])->setFinder(Finder::create()->in([__DIR__.'/src', __DIR__.'/migrations']));
