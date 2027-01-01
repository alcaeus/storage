<?php

declare(strict_types=1);

/*
 * Rewrites a composer.json so that only requirements and suggested packages are installed. Suggested packages are
 * optional dependencies of the source, so they move from "require-dev", which holds their version constraints, to
 * "require". Used by bin/check-package.
 */

$file = $argv[1];
$composer = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

$optional = array_intersect_key($composer['require-dev'] ?? [], $composer['suggest'] ?? []);
$composer['require'] = [...$composer['require'], ...$optional];
unset($composer['require-dev'], $composer['autoload-dev']);

file_put_contents($file, json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
