<?php

return [
	[
		'type' => 'top',
		'title' => 'Module__MODULECLASS__Name',
		'mainmenu' => '__MODULEKEY__',
		'route' => '/',
		'permission' => '1',
		'position' => 1000,
	],
	[
		'type' => 'left',
		'title' => '__MODULECLASS__Home',
		'mainmenu' => '__MODULEKEY__',
		'leftmenu' => '__MODULEKEY___home',
		'route' => '/',
		'permission' => '$user->hasRight("__MODULEKEY__", "example", "read")',
		'position' => 1001,
	],
];
