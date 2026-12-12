<?php

namespace Antonella\Dolibarr\Database;

abstract class Model extends \CommonObject
{
	public function __construct(\DoliDB $db)
	{
		$this->db = $db;
	}

	public function create(\User $user, $notrigger = 0)
	{
		return $this->createCommon($user, $notrigger);
	}

	public function fetch($id, $ref = null, $noextrafields = 0, $nolines = 0)
	{
		return $this->fetchCommon($id, $ref, '', $noextrafields);
	}

	public function update(\User $user, $notrigger = 0)
	{
		return $this->updateCommon($user, $notrigger);
	}

	public function delete(\User $user, $notrigger = 0, $forcechilddeletion = 0)
	{
		return $this->deleteCommon($user, $notrigger, $forcechilddeletion);
	}

	public function fetchAll($sortorder = '', $sortfield = '', $limit = 100, $offset = 0, string $filter = '')
	{
		$records = [];
		$sql = 'SELECT '.$this->getFieldList('t');
		$sql .= ' FROM '.$this->db->prefix().$this->table_element.' as t';
		$sql .= ' WHERE 1 = 1';
		if (!empty($this->ismultientitymanaged) && (int) $this->ismultientitymanaged === 1) {
			$sql .= ' AND t.entity IN ('.getEntity($this->element).')';
		}

		$errormessage = '';
		if (function_exists('forgeSQLFromUniversalSearchCriteria')) {
			$sql .= forgeSQLFromUniversalSearchCriteria($filter, $errormessage);
			if ($errormessage) {
				$this->errors[] = $errormessage;
				return -1;
			}
		}
		if ($sortfield) {
			$sql .= $this->db->order($sortfield, $sortorder);
		}
		if ($limit) {
			$sql .= $this->db->plimit((int) $limit, (int) $offset);
		}

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = 'Error '.$this->db->lasterror();
			return -1;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$record = new static($this->db);
			$record->setVarsFromFetchObj($obj);
			$records[$record->id] = $record;
		}
		$this->db->free($resql);
		return $records;
	}
}
