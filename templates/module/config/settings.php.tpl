<?php

return [
	'info' => true,
	'sections' => [
		'general' => [
			'title' => '__MODULECLASS__SettingsGeneral',
			'fields' => [
				[
					'constant' => '__MODULEKEY_UPPER___ENABLED',
					'type' => 'yesno',
					'label' => '__MODULECLASS__Enabled',
					'help' => '__MODULECLASS__EnabledHelp',
					'default' => '1',
				],
			],
		],
	],
];
