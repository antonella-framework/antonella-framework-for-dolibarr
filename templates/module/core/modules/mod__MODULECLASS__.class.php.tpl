<?php

include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions.lib.php';

$autoload = dirname(__DIR__, 2).'/vendor/autoload.php';
if (is_file($autoload)) {
	require_once $autoload;
}

if (class_exists(\Antonella\Dolibarr\Module\ModuleDescriptor::class)) {
	class mod__MODULECLASS__ extends \Antonella\Dolibarr\Module\ModuleDescriptor
	{
		protected function moduleRoot(): string
		{
			return dirname(__DIR__, 2);
		}
	}
} else {
	class mod__MODULECLASS__ extends \DolibarrModules
	{
		public function __construct($db)
		{
			parent::__construct($db);

			$this->numero = __NUMBER__;
			$this->rights_class = '__MODULEKEY__';
			$this->family = 'other';
			$this->module_position = '90';
			$this->name = preg_replace('/^mod/i', '', get_class($this));
			$this->description = '__MODULECLASS__ cannot be activated because Composer dependencies are missing. Run composer install in the module directory or install a packaged release.';
			$this->descriptionlong = $this->description;
			$this->version = '0.1.0';
			$this->const_name = 'MAIN_MODULE_'.dol_strtoupper($this->name);
			$this->picto = 'generic';
			$this->phpmin = [8, 0];
			$this->need_dolibarr_version = [18, 0];
			$this->langfiles = ['__MODULEKEY__@__MODULEKEY__'];
		}

		public function init($options = '')
		{
			$this->error = 'Composer dependencies are missing. Run composer install in the module directory or install a packaged release.';
			$this->errors[] = $this->error;
			return -1;
		}
	}
}
