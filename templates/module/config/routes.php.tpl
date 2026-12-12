<?php

use __NAMESPACE__\Controllers\HomeController;

return [
	[
		'method' => 'GET',
		'pattern' => '/',
		'handler' => HomeController::class.'@index',
		'permission' => ['example', 'read'],
	],
	[
		'method' => 'POST',
		'pattern' => '/example',
		'handler' => HomeController::class.'@store',
		'permission' => ['example', 'write'],
	],
];
