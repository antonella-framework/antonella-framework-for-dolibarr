<?php

namespace Antonella\Dolibarr\Hooks;

use Antonella\Dolibarr\Application;

abstract class HookActions extends \CommonHookActions
{
	public $db;
	public $error = '';
	public $errors = [];
	public $warnings = [];
	public $results = [];
	public $resprints;
	public $priority = 50;

	private ?Application $app = null;

	abstract protected function moduleRoot(): string;

	public function __construct($db)
	{
		$this->db = $db;
		$this->app = Application::boot($this->moduleRoot());
	}

	protected function executeAntonellaHook(string $method, array $parameters, mixed &$object, mixed &$action, mixed $hookmanager = null): int
	{
		$payload = $this->app->make(HookDispatcher::class)->dispatch($method, $parameters, $object, $action, $hookmanager, $this->app);
		$this->results = $payload['results'];
		$this->resprints = $payload['print'];
		return (int) $payload['result'];
	}
}
