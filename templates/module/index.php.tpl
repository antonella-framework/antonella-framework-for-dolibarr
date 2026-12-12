<?php

$res = 0;
if (!$res && file_exists('../main.inc.php')) {
	$res = include '../main.inc.php';
}
if (!$res && file_exists('../../main.inc.php')) {
	$res = include '../../main.inc.php';
}
if (!$res && file_exists('../../../main.inc.php')) {
	$res = include '../../../main.inc.php';
}
if (!$res) {
	die('Include of main fails');
}

$autoload = __DIR__.'/vendor/autoload.php';
if (!is_file($autoload)) {
	die('Composer dependencies are missing. Run composer install.');
}
require_once $autoload;

use Antonella\Dolibarr\Application;
use Antonella\Dolibarr\Http\Request;
use Antonella\Dolibarr\Http\Response;
use Antonella\Dolibarr\Routing\RouteNotFoundException;
use Antonella\Dolibarr\Routing\Router;

if (!isModEnabled('__MODULEKEY__')) {
	accessforbidden('Module not enabled');
}

$app = Application::boot(__DIR__);
$langs->loadLangs(['__MODULEKEY__@__MODULEKEY__']);

if (empty($app->config('features.external', false)) && is_object($user) && !empty($user->socid)) {
	accessforbidden('External users are not allowed');
}

/* Actions */

$router = new Router();
$router->load(require $app->path('config/routes.php'));

try {
	$response = $router->dispatch(Request::capture(), $app);
} catch (RouteNotFoundException $exception) {
	$response = Response::html($langs->trans('NotFound'), 404);
} catch (\Throwable $exception) {
	dol_syslog('__MODULECLASS__ front controller error: '.$exception->getMessage(), LOG_ERR);
	$response = Response::html('Internal Server Error', 500);
}

if ($response->isBare()) {
	$response->send();
	exit;
}

/* View */

llxHeader('', $langs->trans('__MODULECLASS__Area'), '', '', 0, 0, '', '', '', 'mod-__MODULEKEY__ page-index');

print load_fiche_titre($langs->trans('__MODULECLASS__Area'), '', $app->config('picto', 'generic'));
print $response->body();

llxFooter();
