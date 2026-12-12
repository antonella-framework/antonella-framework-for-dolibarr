#!/usr/bin/env php
<?php

$autoload = __DIR__.'/vendor/autoload.php';
if (!is_file($autoload)) {
	fwrite(STDERR, "Composer dependencies are missing. Run composer install first.\n");
	exit(1);
}
require $autoload;

$reflection = new ReflectionClass(Antonella\Dolibarr\Console\ConsoleApplication::class);
$frameworkRoot = dirname($reflection->getFileName(), 3);

exit((new Antonella\Dolibarr\Console\ConsoleApplication($frameworkRoot))->run($argv));
