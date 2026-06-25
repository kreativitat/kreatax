<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/class/kreataxsupplierprofile.class.php
 * \ingroup kreatax
 * \brief   Supplier withholding profile DAO.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';

/**
 * Supplier withholding profile.
 */
class KreaTaxSupplierProfile extends CommonObject
{
	public $element = 'kreatax_supplier_profile';
	public $table_element = 'kreatax_supplier_profile';
	public $picto = 'fa-percent';

	public $id;
	public $rowid;
	public $entity;
	public $fk_soc;
	public $withholding_enabled;
	public $taxpayer_type;
	public $default_tax_type;
	public $fk_default_rule;
	public $has_dispensation;
	public $dispensation_reason;
	public $dispensation_legal_reference;
	public $dispensation_valid_from;
	public $dispensation_valid_to;
	public $article_101b_small_taxpayer;
	public $article_53_civa_declaration;
	public $force_withholding;
	public $notes;
	public $active;
	public $datec;
	public $fk_user_creat;
	public $fk_user_modif;

	/**
	 * Constructor.
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Fetch profile by id.
	 *
	 * @param int $id Profile id
	 * @return int
	 */
	public function fetch($id)
	{
		$sql = $this->selectSql();
		$sql .= " WHERE rowid = ".((int) $id)." AND entity IN (".getEntity('kreatax').")";
		return $this->fetchRecordWithSql($sql);
	}

	/**
	 * Fetch supplier profile by third-party id.
	 *
	 * @param int $fkSoc Third-party id
	 * @return int
	 */
	public function fetchBySoc($fkSoc)
	{
		global $conf;

		$sql = $this->selectSql();
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_soc = ".((int) $fkSoc);
		return $this->fetchRecordWithSql($sql);
	}

	/**
	 * Create profile.
	 *
	 * @param User $user User
	 * @return int
	 */
	public function create(User $user)
	{
		global $conf;

		if (!$this->validate()) {
			return -1;
		}
		$this->entity = (int) $conf->entity;

		$sql = "INSERT INTO ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " (entity, fk_soc, withholding_enabled, taxpayer_type, default_tax_type, fk_default_rule, has_dispensation, dispensation_reason, dispensation_legal_reference, dispensation_valid_from, dispensation_valid_to, article_101b_small_taxpayer, article_53_civa_declaration, force_withholding, notes, active, datec, fk_user_creat)";
		$sql .= " VALUES (";
		$sql .= ((int) $this->entity).",";
		$sql .= " ".((int) $this->fk_soc).",";
		$sql .= " ".((int) $this->withholding_enabled).",";
		$sql .= " '".$this->db->escape($this->taxpayer_type)."',";
		$sql .= " ".$this->sqlNullableString($this->default_tax_type).",";
		$sql .= " ".($this->fk_default_rule ? (int) $this->fk_default_rule : 'null').",";
		$sql .= " ".((int) $this->has_dispensation).",";
		$sql .= " ".$this->sqlNullableString($this->dispensation_reason).",";
		$sql .= " ".$this->sqlNullableString($this->dispensation_legal_reference).",";
		$sql .= " ".$this->sqlNullableDate($this->dispensation_valid_from).",";
		$sql .= " ".$this->sqlNullableDate($this->dispensation_valid_to).",";
		$sql .= " ".((int) $this->article_101b_small_taxpayer).",";
		$sql .= " ".((int) $this->article_53_civa_declaration).",";
		$sql .= " ".((int) $this->force_withholding).",";
		$sql .= " ".$this->sqlNullableString($this->notes).",";
		$sql .= " ".((int) $this->active).",";
		$sql .= " '".$this->db->idate(dol_now())."',";
		$sql .= " ".((int) $user->id).")";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}
		$this->id = $this->db->last_insert_id(MAIN_DB_PREFIX.$this->table_element);
		$this->rowid = $this->id;
		return $this->id;
	}

	/**
	 * Update profile.
	 *
	 * @param User $user User
	 * @return int
	 */
	public function update(User $user)
	{
		global $conf;

		if (empty($this->id) || !$this->validate()) {
			return -1;
		}

		$sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET";
		$sql .= " withholding_enabled = ".((int) $this->withholding_enabled).",";
		$sql .= " taxpayer_type = '".$this->db->escape($this->taxpayer_type)."',";
		$sql .= " default_tax_type = ".$this->sqlNullableString($this->default_tax_type).",";
		$sql .= " fk_default_rule = ".($this->fk_default_rule ? (int) $this->fk_default_rule : 'null').",";
		$sql .= " has_dispensation = ".((int) $this->has_dispensation).",";
		$sql .= " dispensation_reason = ".$this->sqlNullableString($this->dispensation_reason).",";
		$sql .= " dispensation_legal_reference = ".$this->sqlNullableString($this->dispensation_legal_reference).",";
		$sql .= " dispensation_valid_from = ".$this->sqlNullableDate($this->dispensation_valid_from).",";
		$sql .= " dispensation_valid_to = ".$this->sqlNullableDate($this->dispensation_valid_to).",";
		$sql .= " article_101b_small_taxpayer = ".((int) $this->article_101b_small_taxpayer).",";
		$sql .= " article_53_civa_declaration = ".((int) $this->article_53_civa_declaration).",";
		$sql .= " force_withholding = ".((int) $this->force_withholding).",";
		$sql .= " notes = ".$this->sqlNullableString($this->notes).",";
		$sql .= " active = ".((int) $this->active).",";
		$sql .= " fk_user_modif = ".((int) $user->id);
		$sql .= " WHERE rowid = ".((int) $this->id)." AND entity = ".((int) $conf->entity);

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 * Create or update profile using fk_soc unique key.
	 *
	 * @param User $user User
	 * @return int
	 */
	public function createOrUpdate(User $user)
	{
		$existing = new KreaTaxSupplierProfile($this->db);
		$result = $existing->fetchBySoc((int) $this->fk_soc);
		if ($result < 0) {
			$this->errors = $existing->errors;
			return -1;
		}
		if ($result > 0) {
			$this->id = (int) $existing->id;
			$this->rowid = (int) $existing->rowid;
			$this->entity = (int) $existing->entity;
			return $this->update($user);
		}
		return $this->create($user);
	}

	/**
	 * Whether the configured dispensation is active today.
	 *
	 * @param int|null $now Timestamp
	 * @return bool
	 */
	public function isDispensationActive($now = null)
	{
		if (empty($this->has_dispensation)) {
			return false;
		}
		$now = $now === null ? dol_now() : $now;
		if ($this->dispensation_valid_from !== null && $this->dispensation_valid_from !== '') {
			$from = $this->db->jdate($this->dispensation_valid_from);
			if ($from && $from > $now) {
				return false;
			}
		}
		if ($this->dispensation_valid_to !== null && $this->dispensation_valid_to !== '') {
			$to = $this->db->jdate($this->dispensation_valid_to);
			if ($to && $to < $now) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Validate profile fields.
	 *
	 * @return bool
	 */
	public function validate()
	{
		$this->errors = array();
		$this->fk_soc = (int) $this->fk_soc;
		$this->withholding_enabled = !empty($this->withholding_enabled) ? 1 : 0;
		$this->taxpayer_type = strtoupper(trim((string) $this->taxpayer_type));
		$this->default_tax_type = $this->normalizeNullableCode($this->default_tax_type);
		$this->fk_default_rule = !empty($this->fk_default_rule) ? (int) $this->fk_default_rule : null;
		$this->has_dispensation = !empty($this->has_dispensation) ? 1 : 0;
		$this->article_101b_small_taxpayer = !empty($this->article_101b_small_taxpayer) ? 1 : 0;
		$this->article_53_civa_declaration = !empty($this->article_53_civa_declaration) ? 1 : 0;
		$this->force_withholding = !empty($this->force_withholding) ? 1 : 0;
		$this->active = ($this->active === null || $this->active === '') ? 1 : (!empty($this->active) ? 1 : 0);

		if ($this->fk_soc <= 0) {
			$this->errors[] = 'Supplier id is required';
		}
		if (!in_array($this->taxpayer_type, self::taxpayerTypes(), true)) {
			$this->errors[] = 'Invalid taxpayer type';
		}
		if ($this->default_tax_type !== null && !in_array($this->default_tax_type, array('IRS', 'IRC'), true)) {
			$this->errors[] = 'Invalid default tax type';
		}
		if (!$this->validateDate($this->dispensation_valid_from) || !$this->validateDate($this->dispensation_valid_to)) {
			$this->errors[] = 'Invalid dispensation validity date';
		}
		return empty($this->errors);
	}

	/**
	 * Valid taxpayer types.
	 *
	 * @return string[]
	 */
	public static function taxpayerTypes()
	{
		return array('IRS_INDIVIDUAL', 'IRC_COMPANY', 'NON_RESIDENT', 'OTHER');
	}

	private function selectSql()
	{
		return "SELECT rowid, entity, fk_soc, withholding_enabled, taxpayer_type, default_tax_type, fk_default_rule, has_dispensation, dispensation_reason, dispensation_legal_reference, dispensation_valid_from, dispensation_valid_to, article_101b_small_taxpayer, article_53_civa_declaration, force_withholding, notes, active, datec, fk_user_creat, fk_user_modif FROM ".MAIN_DB_PREFIX.$this->table_element;
	}

	private function fetchRecordWithSql($sql)
	{
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		if (!$obj) {
			return 0;
		}
		foreach ($obj as $key => $value) {
			$this->{$key} = $value;
		}
		$this->id = (int) $obj->rowid;
		$this->rowid = (int) $obj->rowid;
		return 1;
	}

	private function normalizeNullableCode($value)
	{
		$value = strtoupper(trim((string) $value));
		return $value === '' ? null : $value;
	}

	private function validateDate($value)
	{
		if ($value === null || $value === '') {
			return true;
		}
		return (bool) preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', (string) $value);
	}

	private function sqlNullableString($value)
	{
		if ($value === null || $value === '') {
			return 'null';
		}
		return "'".$this->db->escape($value)."'";
	}

	private function sqlNullableDate($value)
	{
		if ($value === null || $value === '') {
			return 'null';
		}
		return "'".$this->db->escape($value)."'";
	}
}
