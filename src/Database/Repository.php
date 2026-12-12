<?php

namespace Antonella\Dolibarr\Database;

abstract class Repository
{
	protected \DoliDB $db;

	public function __construct(\DoliDB $db)
	{
		$this->db = $db;
	}

	protected function table(string $table): string
	{
		return $this->db->prefix().$table;
	}

	protected function fetchObject(string $sql): mixed
	{
		$result = $this->db->query($sql);
		if (!$result) {
			return null;
		}
		$object = $this->db->fetch_object($result);
		$this->db->free($result);
		return $object;
	}

	protected function fetchObjects(string $sql): array
	{
		$result = $this->db->query($sql);
		if (!$result) {
			return [];
		}
		$rows = [];
		while ($object = $this->db->fetch_object($result)) {
			$rows[] = $object;
		}
		$this->db->free($result);
		return $rows;
	}
}
