<?php

$res = 0;
if (!$res && file_exists('../../main.inc.php')) {
	$res = include '../../main.inc.php';
}
if (!$res && file_exists('../../../main.inc.php')) {
	$res = include '../../../main.inc.php';
}
if (!$res && file_exists('../../../../main.inc.php')) {
	$res = include '../../../../main.inc.php';
}
if (!$res) {
	die('Include of main fails');
}

$autoload = dirname(__DIR__).'/vendor/autoload.php';
if (!is_file($autoload)) {
	die('Composer dependencies are missing. Run composer install.');
}
require_once $autoload;

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

use Antonella\Dolibarr\Admin\AdminTabs;
use Antonella\Dolibarr\Admin\SettingsPage;
use Antonella\Dolibarr\Application;

if (!$user->admin) {
	accessforbidden();
}

$app = Application::boot(dirname(__DIR__));
$langs->loadLangs(['admin']);
SettingsPage::handle($app);

$title = $langs->trans('__MODULECLASS__Setup');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-__MODULEKEY__ page-admin');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($title, $linkback, 'title_setup');
print dol_get_fiche_head(AdminTabs::prepare($app), 'settings', $langs->trans('Module__NUMBER__Name'), -1, $app->config('picto', 'generic'));

print '<div class="fichecenter">';
print SettingsPage::render($app);
print '</div>';

print dol_get_fiche_end();
llxFooter();
$db->close();
