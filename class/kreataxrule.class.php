<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/class/kreataxrule.class.php
 * \ingroup kreatax
 * \brief   Withholding rule DAO.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';

/**
 * Withholding rule.
 */
class KreaTaxRule extends CommonObject
{
	public $element = 'kreatax_rule';
	public $table_element = 'kreatax_rule';
	public $picto = 'fa-percent';

	public $id;
	public $rowid;
	public $entity;
	public $code;
	public $label;
	public $tax_type;
	public $income_category;
	public $applies_to_taxpayer_type;
	public $applies_to_product_category;
	public $rate;
	public $base_percent;
	public $legal_reference;
	public $is_final_withholding;
	public $allow_below_threshold_dispense;
	public $active;
	public $auto_apply;
	public $priority;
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
	 * Fetch rule by id.
	 *
	 * @param int $id Rule id
	 * @return int
	 */
	public function fetch($id)
	{
		$sql = $this->selectSql();
		$sql .= " WHERE rowid = ".((int) $id)." AND entity IN (".getEntity('kreatax').")";
		return $this->fetchRecordWithSql($sql);
	}

	/**
	 * Fetch rule by code in current entity.
	 *
	 * @param string $code Rule code
	 * @return int
	 */
	public function fetchByCode($code)
	{
		global $conf;

		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND code = '".$this->db->escape($code)."'";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		return $obj ? $this->fetch((int) $obj->rowid) : 0;
	}

	/**
	 * Fetch first active automatic rule matching the supplied dimensions.
	 *
	 * @param string $taxType      IRS or IRC
	 * @param string $category     Product withholding category
	 * @param string $taxpayerType Supplier taxpayer type
	 * @return int
	 */
	public function fetchDefaultActive($taxType = '', $category = '', $taxpayerType = '')
	{
		global $conf;

		$taxType = strtoupper(trim($taxType));
		$category = strtoupper(trim($category));
		$taxpayerType = strtoupper(trim($taxpayerType));

		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND active = 1 AND auto_apply = 1";
		if ($taxType !== '') {
			$sql .= " AND tax_type = '".$this->db->escape($taxType)."'";
		}
		if ($category !== '' && $category !== 'NONE') {
			$sql .= " AND (applies_to_product_category IS NULL OR applies_to_product_category = '' OR applies_to_product_category = '".$this->db->escape($category)."')";
		}
		if ($taxpayerType !== '') {
			$sql .= " AND (applies_to_taxpayer_type IS NULL OR applies_to_taxpayer_type = '' OR applies_to_taxpayer_type = '".$this->db->escape($taxpayerType)."')";
		}
		$sql .= " ORDER BY priority ASC, rowid ASC";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		return $obj ? $this->fetch((int) $obj->rowid) : 0;
	}

	/**
	 * Return active rules.
	 *
	 * @return KreaTaxRule[]
	 */
	public function listActive()
	{
		global $conf;

		$out = array();
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND active = 1";
		$sql .= " ORDER BY tax_type ASC, priority ASC, code ASC";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return $out;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$rule = new KreaTaxRule($this->db);
			if ($rule->fetch((int) $obj->rowid) > 0) {
				$out[] = $rule;
			}
		}
		return $out;
	}

	/**
	 * Return display label for select lists.
	 *
	 * @param Translate $langs Language handler
	 * @return string
	 */
	public function displayLabel($langs)
	{
		$label = (string) $this->label;
		$key = 'KreaTaxRuleCode'.(string) $this->code;
		$translated = is_object($langs) ? $langs->transnoentitiesnoconv($key) : '';
		if ($translated !== '' && $translated !== $key) {
			$label = $translated;
		}
		return $label !== '' ? $label : (string) $this->code;
	}

	/**
	 * Return all rules in current entity.
	 *
	 * @return KreaTaxRule[]
	 */
	public function fetchAll()
	{
		global $conf;

		$out = array();
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " WHERE entity = ".((int) $conf->entity);
		$sql .= " ORDER BY active DESC, tax_type ASC, priority ASC, code ASC";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return $out;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$rule = new KreaTaxRule($this->db);
			if ($rule->fetch((int) $obj->rowid) > 0) {
				$out[] = $rule;
			}
		}
		return $out;
	}

	/**
	 * Create rule.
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
		$sql .= " (entity, code, label, tax_type, income_category, applies_to_taxpayer_type, applies_to_product_category, rate, base_percent, legal_reference, is_final_withholding, allow_below_threshold_dispense, active, auto_apply, priority, datec, fk_user_creat)";
		$sql .= " VALUES (";
		$sql .= ((int) $this->entity).",";
		$sql .= " '".$this->db->escape($this->code)."',";
		$sql .= " '".$this->db->escape($this->label)."',";
		$sql .= " '".$this->db->escape($this->tax_type)."',";
		$sql .= " ".$this->sqlNullableString($this->income_category).",";
		$sql .= " ".$this->sqlNullableString($this->applies_to_taxpayer_type).",";
		$sql .= " ".$this->sqlNullableString($this->applies_to_product_category).",";
		$sql .= " ".((float) $this->rate).",";
		$sql .= " ".((float) $this->base_percent).",";
		$sql .= " ".$this->sqlNullableString($this->legal_reference).",";
		$sql .= " ".((int) $this->is_final_withholding).",";
		$sql .= " ".((int) $this->allow_below_threshold_dispense).",";
		$sql .= " ".((int) $this->active).",";
		$sql .= " ".((int) $this->auto_apply).",";
		$sql .= " ".((int) $this->priority).",";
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
	 * Update rule.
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
		$sql .= " code = '".$this->db->escape($this->code)."',";
		$sql .= " label = '".$this->db->escape($this->label)."',";
		$sql .= " tax_type = '".$this->db->escape($this->tax_type)."',";
		$sql .= " income_category = ".$this->sqlNullableString($this->income_category).",";
		$sql .= " applies_to_taxpayer_type = ".$this->sqlNullableString($this->applies_to_taxpayer_type).",";
		$sql .= " applies_to_product_category = ".$this->sqlNullableString($this->applies_to_product_category).",";
		$sql .= " rate = ".((float) $this->rate).",";
		$sql .= " base_percent = ".((float) $this->base_percent).",";
		$sql .= " legal_reference = ".$this->sqlNullableString($this->legal_reference).",";
		$sql .= " is_final_withholding = ".((int) $this->is_final_withholding).",";
		$sql .= " allow_below_threshold_dispense = ".((int) $this->allow_below_threshold_dispense).",";
		$sql .= " active = ".((int) $this->active).",";
		$sql .= " auto_apply = ".((int) $this->auto_apply).",";
		$sql .= " priority = ".((int) $this->priority).",";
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
	 * Validate rule fields.
	 *
	 * @return bool
	 */
	public function validate()
	{
		$this->errors = array();
		$this->tax_type = strtoupper(trim((string) $this->tax_type));
		$this->income_category = $this->normalizeNullableCode($this->income_category);
		$this->applies_to_taxpayer_type = $this->normalizeNullableCode($this->applies_to_taxpayer_type);
		$this->applies_to_product_category = $this->normalizeNullableCode($this->applies_to_product_category);
		$this->is_final_withholding = !empty($this->is_final_withholding) ? 1 : 0;
		$this->allow_below_threshold_dispense = ($this->allow_below_threshold_dispense === null || $this->allow_below_threshold_dispense === '') ? 1 : (!empty($this->allow_below_threshold_dispense) ? 1 : 0);
		$this->active = ($this->active === null || $this->active === '') ? 1 : (!empty($this->active) ? 1 : 0);
		$this->auto_apply = !empty($this->auto_apply) ? 1 : 0;
		$this->priority = ($this->priority === null || $this->priority === '') ? 100 : (int) $this->priority;

		if (!in_array($this->tax_type, array('IRS', 'IRC'), true)) {
			$this->errors[] = 'Invalid withholding tax type';
		}
		if (trim((string) $this->code) === '') {
			$this->errors[] = 'Rule code is required';
		}
		if (trim((string) $this->label) === '') {
			$this->errors[] = 'Rule label is required';
		}
		if ((float) $this->rate < 0 || (float) $this->base_percent < 0 || (float) $this->base_percent > 100) {
			$this->errors[] = 'Invalid withholding rate or base percent';
		}
		return empty($this->errors);
	}

	private function selectSql()
	{
		return "SELECT rowid, entity, code, label, tax_type, income_category, applies_to_taxpayer_type, applies_to_product_category, rate, base_percent, legal_reference, is_final_withholding, allow_below_threshold_dispense, active, auto_apply, priority, datec, fk_user_creat, fk_user_modif FROM ".MAIN_DB_PREFIX.$this->table_element;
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
		$this->assignValuesFromRow($obj);
		return 1;
	}

	private function assignValuesFromRow($obj)
	{
		foreach ($obj as $key => $value) {
			$this->{$key} = $value;
		}
		$this->id = (int) $obj->rowid;
		$this->rowid = (int) $obj->rowid;
	}

	private function normalizeNullableCode($value)
	{
		$value = strtoupper(trim((string) $value));
		return $value === '' ? null : $value;
	}

	private function sqlNullableString($value)
	{
		if ($value === null || $value === '') {
			return 'null';
		}
		return "'".$this->db->escape($value)."'";
	}
}
