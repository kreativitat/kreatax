<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/class/kreataxproductprofile.class.php
 * \ingroup kreatax
 * \brief   Product/service withholding profile DAO.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';

/**
 * Product/service withholding profile.
 */
class KreaTaxProductProfile extends CommonObject
{
	public $element = 'kreatax_product_profile';
	public $table_element = 'kreatax_product_profile';
	public $picto = 'fa-percent';

	public $id;
	public $rowid;
	public $entity;
	public $fk_product;
	public $withholding_applicable;
	public $withholding_category;
	public $fk_default_rule;
	public $taxable_base_percent;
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
	 * Fetch product/service profile by product id.
	 *
	 * @param int $fkProduct Product id
	 * @return int
	 */
	public function fetchByProduct($fkProduct)
	{
		global $conf;

		$sql = $this->selectSql();
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_product = ".((int) $fkProduct);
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
		$sql .= " (entity, fk_product, withholding_applicable, withholding_category, fk_default_rule, taxable_base_percent, datec, fk_user_creat)";
		$sql .= " VALUES (";
		$sql .= ((int) $this->entity).",";
		$sql .= " ".((int) $this->fk_product).",";
		$sql .= " ".((int) $this->withholding_applicable).",";
		$sql .= " '".$this->db->escape($this->withholding_category)."',";
		$sql .= " ".($this->fk_default_rule ? (int) $this->fk_default_rule : 'null').",";
		$sql .= " ".((float) $this->taxable_base_percent).",";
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
		$sql .= " withholding_applicable = ".((int) $this->withholding_applicable).",";
		$sql .= " withholding_category = '".$this->db->escape($this->withholding_category)."',";
		$sql .= " fk_default_rule = ".($this->fk_default_rule ? (int) $this->fk_default_rule : 'null').",";
		$sql .= " taxable_base_percent = ".((float) $this->taxable_base_percent).",";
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
	 * Create or update profile using fk_product unique key.
	 *
	 * @param User $user User
	 * @return int
	 */
	public function createOrUpdate(User $user)
	{
		$existing = new KreaTaxProductProfile($this->db);
		$result = $existing->fetchByProduct((int) $this->fk_product);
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
	 * Validate profile fields.
	 *
	 * @return bool
	 */
	public function validate()
	{
		$this->errors = array();
		$this->fk_product = (int) $this->fk_product;
		$this->withholding_applicable = !empty($this->withholding_applicable) ? 1 : 0;
		$this->withholding_category = strtoupper(trim((string) $this->withholding_category));
		$this->fk_default_rule = !empty($this->fk_default_rule) ? (int) $this->fk_default_rule : null;
		$this->taxable_base_percent = ($this->taxable_base_percent === null || $this->taxable_base_percent === '') ? 100 : (float) $this->taxable_base_percent;

		if ($this->fk_product <= 0) {
			$this->errors[] = 'Product/service id is required';
		}
		if (!in_array($this->withholding_category, self::withholdingCategories(), true)) {
			$this->errors[] = 'Invalid withholding category';
		}
		if ((float) $this->taxable_base_percent < 0 || (float) $this->taxable_base_percent > 100) {
			$this->errors[] = 'Invalid taxable base percent';
		}
		return empty($this->errors);
	}

	/**
	 * Valid product/service categories.
	 *
	 * @return string[]
	 */
	public static function withholdingCategories()
	{
		return array(
			'NONE',
			'IRS_CAT_B_ART151_PROFESSIONAL',
			'IRS_CAT_B_OTHER',
			'IRS_CAT_B_EBF58A_HIGH_VALUE',
			'IRS_CAT_B_IP_OR_ARTISTIC',
			'IRS_CAT_F_RENT',
			'IRS_CAT_F_EBF45C_RENT',
			'IRC_ART94_SERVICE',
			'IRC_ART94_INTERMEDIATION',
			'IRC_ART94_RENT',
			'IRC_ART94_IP_ROYALTY',
			'IRC_ART94_NON_RESIDENT_SERVICE',
			'IRC_ART94_STATUTORY_BODY',
			'CUSTOM',
		);
	}

	/**
	 * Return translated options for product/service withholding categories.
	 *
	 * @param Translate $langs Language handler
	 * @return array<string,string>
	 */
	public static function withholdingCategoryOptions($langs)
	{
		$options = array();
		foreach (self::withholdingCategories() as $category) {
			$options[$category] = self::withholdingCategoryLabel($category, $langs);
		}
		return $options;
	}

	/**
	 * Return translated label for a product/service withholding category code.
	 *
	 * @param string    $category Category code
	 * @param Translate $langs    Language handler
	 * @return string
	 */
	public static function withholdingCategoryLabel($category, $langs)
	{
		$category = strtoupper(trim((string) $category));
		$key = 'KreaTaxWithholdingCategory'.$category;
		$label = is_object($langs) ? $langs->transnoentitiesnoconv($key) : '';
		return ($label === '' || $label === $key) ? $category : $label;
	}

	private function selectSql()
	{
		return "SELECT rowid, entity, fk_product, withholding_applicable, withholding_category, fk_default_rule, taxable_base_percent, datec, fk_user_creat, fk_user_modif FROM ".MAIN_DB_PREFIX.$this->table_element;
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
}
