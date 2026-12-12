<?php

namespace __NAMESPACE__\Hooks;

use Antonella\Dolibarr\Application;

final class ExampleHook
{
	public function doActions(array $parameters, mixed &$object, mixed &$action, mixed $hookmanager, Application $app): int
	{
		return 0;
	}
}
