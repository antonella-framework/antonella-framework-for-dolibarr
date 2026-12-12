<?php

namespace Antonella\Dolibarr\Migration;

use Antonella\Dolibarr\Application;

interface MigrationInterface
{
	public function up(mixed $db, Application $app): void;
}
