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
		]);
	}

	public function store(Request $request, array $params): Response
	{
		$message = (string) $request->input('example_message', '', 'alphanohtml');
		if ($message !== '' && function_exists('setEventMessages')) {
			setEventMessages($message, null, 'mesgs');
		}

		return $this->redirect($this->app->url());
	}
}
