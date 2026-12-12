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

use Antonella\Dolibarr\Application;

if (!$user->admin) {
	accessforbidden();
}

$app = Application::boot(dirname(__DIR__));
$langs->loadLangs(['__MODULEKEY__@__MODULEKEY__']);

llxHeader('', $langs->trans('__MODULECLASS__Setup'));

print load_fiche_titre($langs->trans('__MODULECLASS__Setup'), '', 'setup');
print '<div class="fichecenter">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.dolPrintHTML($langs->trans('Parameter')).'</td><td>'.dolPrintHTML($langs->trans('Value')).'</td></tr>';
print '<tr class="oddeven"><td>Module</td><td>'.dolPrintHTML($app->module()).'</td></tr>';
print '<tr class="oddeven"><td>Version</td><td>'.dolPrintHTML($app->config('version', '')).'</td></tr>';
print '<tr class="oddeven"><td>Framework</td><td>Antonella Framework for Dolibarr</td></tr>';
print '</table>';
print '</div>';

llxFooter();
