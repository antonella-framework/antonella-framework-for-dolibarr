<?php

namespace __NAMESPACE__\Controllers;

use Antonella\Dolibarr\Controller\Controller;
use Antonella\Dolibarr\Http\Request;
use Antonella\Dolibarr\Http\Response;

final class HomeController extends Controller
{
	public function index(Request $request, array $params): Response
	{
		return $this->render('home', [
			'moduleName' => $this->app->moduleClass(),
			'actionUrl' => $this->app->url(),
			'enabled' => $this->enabled(),
		]);
	}

	public function store(Request $request, array $params): Response
	{
		if (!$this->enabled()) {
			return $this->redirect($this->app->url());
		}

		$message = (string) $request->input('example_message', '', 'alphanohtml');
		if ($message !== '' && function_exists('setEventMessages')) {
			setEventMessages($message, null, 'mesgs');
		}

		return $this->redirect($this->app->url());
	}

	private function enabled(): bool
	{
		if (function_exists('getDolGlobalString')) {
			return getDolGlobalString('__MODULEKEY_UPPER___ENABLED', '1') === '1';
		}
		global $conf;
		return !isset($conf->global->__MODULEKEY_UPPER___ENABLED) || (string) $conf->global->__MODULEKEY_UPPER___ENABLED === '1';
	}
}
