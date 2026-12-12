<?php

return [
	[
		'type' => 'top',
		'title' => '__MODULECLASS__',
		'mainmenu' => '__MODULEKEY__',
		'route' => '/',
		'permission' => '1',
		'position' => 1000,
	],
	[
		'type' => 'left',
		'title' => 'Home',
		'mainmenu' => '__MODULEKEY__',
		'leftmenu' => '__MODULEKEY___home',
		'route' => '/',
		'permission' => '$user->hasRight("__MODULEKEY__", "example", "read")',
		'position' => 1001,
	],
];
