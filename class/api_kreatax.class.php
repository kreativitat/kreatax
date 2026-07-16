<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

use Luracast\Restler\RestException;

require_once DOL_DOCUMENT_ROOT.'/api/class/api.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/sociales/class/chargesociales.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/cunits.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxecofee.class.php';

/**
 * API class for KreaTax social charge operations.
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user}
 */
class KreataxApi extends DolibarrApi
{
	/**
	 * Database handler.
	 *
	 * @var DoliDB
	 */
	public $db;

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
	}

	/**
	 * Create a Dolibarr social/tax charge from a tax payment voucher.
	 *
	 * @param array $request_data Request payload
	 * @return array
	 *
	 * @url POST socialcharges
	 */
	public function createSocialCharge($request_data = null)
	{
		global $conf;

		$user = $this->getApiUser();
		if (empty($user)) {
			throw new RestException(403, 'Authenticated API user is required to create social charges');
		}
		if (!$this->canCreateSocialCharges($user)) {
			throw new RestException(403, 'Not enough rights to create social charges');
		}
		if (!is_array($request_data)) {
			throw new RestException(400, 'Invalid JSON payload');
		}

		$entity = !empty($request_data['entity']) ? (int) $request_data['entity'] : (int) $conf->entity;
		if ($entity !== (int) $conf->entity) {
			throw new RestException(400, 'Payload entity does not match DOLAPIENTITY');
		}

		$typeId = $this->resolveSocialChargeType($request_data);
		$label = trim((string) (!empty($request_data['label']) ? $request_data['label'] : 'Tax payment voucher'));
		$amount = price2num(!empty($request_data['amount']) ? $request_data['amount'] : 0, 'MT');
		$dueDate = $this->parseDateField(!empty($request_data['due_date']) ? $request_data['due_date'] : '');
		$period = $this->parseDateField(!empty($request_data['period']) ? $request_data['period'] : (!empty($request_data['due_date']) ? $request_data['due_date'] : ''));
		$importKey = trim((string) (!empty($request_data['import_key']) ? $request_data['import_key'] : ''));

		if ($typeId <= 0) {
			throw new RestException(400, 'Social charge type is required');
		}
		if ($label === '' || empty($dueDate) || empty($period) || $amount <= 0) {
			throw new RestException(400, 'Label, positive amount, due_date, and period are required');
		}

		if ($importKey !== '') {
			$existingId = $this->findExistingSocialChargeByImportKey($importKey, $entity);
			if ($existingId > 0) {
				return array(
					'id' => $existingId,
					'rowid' => $existingId,
					'duplicate' => true,
					'import_key' => $importKey,
				);
			}
		}

		$charge = new ChargeSociales($this->db);
		$charge->type = $typeId;
		$charge->label = $label;
		$charge->amount = $amount;
		$charge->date_ech = $dueDate;
		$charge->period = $period;
		$charge->fk_account = !empty($request_data['accountid']) ? (int) $request_data['accountid'] : null;
		$charge->mode_reglement_id = !empty($request_data['payment_mode_id']) ? (int) $request_data['payment_mode_id'] : null;
		$charge->fk_project = !empty($request_data['fk_project']) ? (int) $request_data['fk_project'] : null;
		$recordingUserId = !empty($request_data['fk_user']) ? (int) $request_data['fk_user'] : (int) $user->id;
		$charge->fk_user = $recordingUserId > 0 ? $recordingUserId : null;

		$result = $charge->create($user);
		if ($result <= 0) {
			throw new RestException(500, 'Failed to create social charge: '.$charge->error);
		}

		$this->storeVoucherMetadata($charge->id, $entity, $request_data, $importKey);

		dol_syslog('KreaTax API created social charge id='.(int) $charge->id.' entity='.$entity, LOG_INFO);

		return array(
			'id' => (int) $charge->id,
			'rowid' => (int) $charge->id,
			'duplicate' => false,
			'import_key' => $importKey,
		);
	}

	/**
	 * Return entity-scoped social charge form metadata used by the tax voucher pipeline.
	 *
	 * @param string $type_code       Requested tax voucher type code
	 * @param string $company_vat     Company VAT from the parsed voucher
	 * @param int    $accountid       Preferred bank account id
	 * @param int    $payment_mode_id Preferred payment mode id
	 * @return array
	 *
	 * @url GET socialcharges/defaults
	 */
	public function getSocialChargeDefaults($type_code = '', $company_vat = '', $accountid = 0, $payment_mode_id = 0)
	{
		global $conf;

		$user = $this->getApiUser();
		if (empty($user)) {
			throw new RestException(403, 'Authenticated API user is required to read social charge defaults');
		}
		if (!$this->canReadSocialCharges($user)) {
			throw new RestException(403, 'Not enough rights to read social charge defaults');
		}

		$typeCode = trim((string) $type_code);
		$type = $this->resolveSocialChargeTypeData($typeCode);
		$paymentModes = $this->fetchPaymentModes();
		$bankAccounts = $this->fetchBankAccounts();
		$defaultPaymentModeId = $this->resolveDefaultPaymentModeId((int) $payment_mode_id, $paymentModes);
		$defaultBankAccountId = $this->resolveDefaultBankAccountId((int) $accountid, $bankAccounts);

		return array(
			'entity' => (int) $conf->entity,
			'company_vat' => trim((string) $company_vat),
			'requested_type_code' => $typeCode,
			'resolved_type_id' => !empty($type['id']) ? (int) $type['id'] : 0,
			'resolved_type_code' => !empty($type['code']) ? $type['code'] : '',
			'resolved_type_label' => !empty($type['label']) ? $type['label'] : '',
			'default_payment_mode_id' => $defaultPaymentModeId,
			'default_bank_account_id' => $defaultBankAccountId,
			'types' => $this->fetchSocialChargeTypes(),
			'payment_modes' => $paymentModes,
			'bank_accounts' => $bankAccounts,
		);
	}

	/**
	 * Resolve social charge dictionary id from payload.
	 *
	 * @param array $payload Request payload
	 * @return int
	 */
	private function resolveSocialChargeType(array $payload)
	{
		if (!empty($payload['type_id'])) {
			return (int) $payload['type_id'];
		}

		$typeCode = trim((string) (!empty($payload['type_code']) ? $payload['type_code'] : ''));
		if ($typeCode === '') {
			return 0;
		}

		$type = $this->resolveSocialChargeTypeData($typeCode);
		return !empty($type['id']) ? (int) $type['id'] : 0;
	}

	/**
	 * Resolve social charge dictionary row from a requested voucher type code.
	 *
	 * @param string $typeCode Requested type code
	 * @return array{id:int,code:string,label:string}
	 */
	private function resolveSocialChargeTypeData($typeCode)
	{
		$typeCodes = $this->getSocialChargeTypeAliases($typeCode);
		if (empty($typeCodes)) {
			return array('id' => 0, 'code' => '', 'label' => '');
		}

		$escapedCodes = array();
		foreach ($typeCodes as $code) {
			$escapedCodes[] = "'".$this->db->escape($code)."'";
		}

		$sql = "SELECT id, code, libelle FROM ".MAIN_DB_PREFIX."c_chargesociales";
		$sql .= " WHERE active = 1";
		$sql .= " AND (code IN (".implode(',', $escapedCodes).") OR libelle IN (".implode(',', $escapedCodes)."))";
		$sql .= " ORDER BY id ASC";
		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(500, 'Failed to resolve social charge type: '.$this->db->lasterror());
		}

		$type = array('id' => 0, 'code' => '', 'label' => '');
		if ($obj = $this->db->fetch_object($resql)) {
			$type = array(
				'id' => (int) $obj->id,
				'code' => (string) $obj->code,
				'label' => (string) $obj->libelle,
			);
		}
		$this->db->free($resql);

		return $type;
	}

	/**
	 * Return candidate Dolibarr social-charge dictionary codes for a tax voucher template code.
	 *
	 * @param string $typeCode Requested type code
	 * @return array
	 */
	private function getSocialChargeTypeAliases($typeCode)
	{
		$typeCode = trim((string) $typeCode);
		if ($typeCode === '') {
			return array();
		}

		$aliases = array(
			'IRS_RET_SAL' => array('RF', 'IRS', 'IRS_RET_SAL'),
			'IRS_RET_OUTRAS' => array('RF', 'IRS', 'IRS_RET_OUTRAS'),
			'SEG_SOCIAL' => array('TSU', 'SEG_SOCIAL'),
			'TRIBUNAL_FINE' => array('TAXAS JURIDICOS', 'TAXAS_JURIDICOS', 'TRIBUNAL_FINE'),
			'COIMA' => array('TAXAS JURIDICOS', 'TAXAS_JURIDICOS', 'COIMA'),
			'AT_EXECUTION' => array('IVA', 'AT_EXECUTION'),
		);

		$upperCode = strtoupper($typeCode);
		$candidates = !empty($aliases[$upperCode]) ? $aliases[$upperCode] : array($typeCode);
		array_unshift($candidates, $typeCode);

		return array_values(array_unique(array_filter($candidates)));
	}

	/**
	 * Fetch active social charge types.
	 *
	 * @return array
	 */
	private function fetchSocialChargeTypes()
	{
		$sql = "SELECT id, code, libelle FROM ".MAIN_DB_PREFIX."c_chargesociales";
		$sql .= " WHERE active = 1";
		$sql .= " ORDER BY code ASC, libelle ASC";

		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(500, 'Failed to fetch social charge types: '.$this->db->lasterror());
		}

		$rows = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$rows[] = array(
				'id' => (int) $obj->id,
				'code' => (string) $obj->code,
				'label' => (string) $obj->libelle,
			);
		}
		$this->db->free($resql);

		return $rows;
	}

	/**
	 * Fetch active payment modes visible in current entity.
	 *
	 * @return array
	 */
	private function fetchPaymentModes()
	{
		$sql = "SELECT id, code, libelle FROM ".MAIN_DB_PREFIX."c_paiement";
		$sql .= " WHERE active = 1";
		$sql .= " AND entity IN (".getEntity('c_paiement').")";
		$sql .= " ORDER BY position ASC, code ASC";

		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(500, 'Failed to fetch payment modes: '.$this->db->lasterror());
		}

		$rows = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$rows[] = array(
				'id' => (int) $obj->id,
				'code' => (string) $obj->code,
				'label' => (string) $obj->libelle,
			);
		}
		$this->db->free($resql);

		return $rows;
	}

	/**
	 * Fetch open bank accounts visible in current entity.
	 *
	 * @return array
	 */
	private function fetchBankAccounts()
	{
		$sql = "SELECT rowid, ref, label, currency_code FROM ".MAIN_DB_PREFIX."bank_account";
		$sql .= " WHERE clos = 0";
		$sql .= " AND entity IN (".getEntity('bank_account').")";
		$sql .= " ORDER BY rowid ASC";

		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(500, 'Failed to fetch bank accounts: '.$this->db->lasterror());
		}

		$rows = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$rows[] = array(
				'id' => (int) $obj->rowid,
				'ref' => (string) $obj->ref,
				'label' => (string) $obj->label,
				'currency_code' => (string) $obj->currency_code,
			);
		}
		$this->db->free($resql);

		return $rows;
	}

	/**
	 * Resolve default payment mode id.
	 *
	 * @param int   $requestedId Requested payment mode id
	 * @param array $paymentModes Entity payment mode rows
	 * @return int
	 */
	private function resolveDefaultPaymentModeId($requestedId, array $paymentModes)
	{
		foreach ($paymentModes as $mode) {
			if ($requestedId > 0 && (int) $mode['id'] === $requestedId) {
				return $requestedId;
			}
		}
		foreach ($paymentModes as $mode) {
			if ((string) $mode['code'] === 'TRF') {
				return (int) $mode['id'];
			}
		}
		return !empty($paymentModes[0]['id']) ? (int) $paymentModes[0]['id'] : 0;
	}

	/**
	 * Resolve default bank account id.
	 *
	 * @param int   $requestedId Requested bank account id
	 * @param array $bankAccounts Entity bank account rows
	 * @return int
	 */
	private function resolveDefaultBankAccountId($requestedId, array $bankAccounts)
	{
		foreach ($bankAccounts as $account) {
			if ($requestedId > 0 && (int) $account['id'] === $requestedId) {
				return $requestedId;
			}
		}
		return !empty($bankAccounts[0]['id']) ? (int) $bankAccounts[0]['id'] : 0;
	}

	/**
	 * Return whether current API user can read social charges.
	 *
	 * @param User $user API user
	 * @return bool
	 */
	private function canReadSocialCharges($user)
	{
		if ($this->isAdminApiRole()) {
			return true;
		}
		if (empty($user)) {
			return false;
		}
		if (!empty($user->admin)) {
			return true;
		}
		if (method_exists($user, 'hasRight') && $user->hasRight('tax', 'charges', 'lire')) {
			return true;
		}
		if (!empty($user->rights->tax->charges->lire)) {
			return true;
		}
		return $this->canCreateSocialCharges($user);
	}

	/**
	 * Return whether current API user can create social charges.
	 *
	 * @param User $user API user
	 * @return bool
	 */
	private function canCreateSocialCharges($user)
	{
		if ($this->isAdminApiRole()) {
			return true;
		}
		if (empty($user)) {
			return false;
		}
		if (!empty($user->admin)) {
			return true;
		}
		if (method_exists($user, 'hasRight') && $user->hasRight('tax', 'charges', 'creer')) {
			return true;
		}
		return !empty($user->rights->tax->charges->creer);
	}

	/**
	 * Return whether the current request is authenticated as a Dolibarr API admin.
	 *
	 * @return bool
	 */
	private function isAdminApiRole()
	{
		return class_exists('DolibarrApiAccess') && DolibarrApiAccess::$role === 'admin';
	}

	/**
	 * Return whether Dolibarr REST authentication resolved a user for this request.
	 *
	 * @return bool
	 */
	private function isAuthenticatedApiUser()
	{
		return class_exists('DolibarrApiAccess') && !empty(DolibarrApiAccess::$user);
	}

	/**
	 * Return the authenticated Dolibarr REST user.
	 *
	 * @return User|null
	 */
	private function getApiUser()
	{
		if ($this->isAuthenticatedApiUser()) {
			return DolibarrApiAccess::$user;
		}

		global $user;
		if (!empty($user)) {
			return $user;
		}

		return $this->fetchUserFromApiKey();
	}

	/**
	 * Resolve the request user from DOLAPIKEY when Restler globals are unavailable.
	 *
	 * @return User|null
	 */
	private function fetchUserFromApiKey()
	{
		$apiKey = $this->getRequestApiKey();
		if ($apiKey === '' || preg_match('/^dolcrypt:/i', $apiKey)) {
			return null;
		}

		$sql = "SELECT u.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."user as u";
		$sql .= " WHERE u.api_key = '".$this->db->escape($apiKey)."'";
		$sql .= " OR u.api_key = '".$this->db->escape(dolEncrypt($apiKey, '', '', 'dolibarr'))."'";
		$sql .= " LIMIT 2";

		$result = $this->db->query($sql);
		if (!$result || $this->db->num_rows($result) !== 1) {
			return null;
		}

		$obj = $this->db->fetch_object($result);
		$apiUser = new User($this->db);
		if ($apiUser->fetch((int) $obj->rowid) <= 0 || $apiUser->status != User::STATUS_ENABLED) {
			return null;
		}

		$apiUser->loadRights();
		return $apiUser;
	}

	/**
	 * Return API key from current REST request.
	 *
	 * @return string
	 */
	private function getRequestApiKey()
	{
		$apiKey = '';
		if (isset($_GET['api_key'])) {
			$apiKey = $_GET['api_key'];
		}
		if (isset($_GET['DOLAPIKEY'])) {
			$apiKey = $_GET['DOLAPIKEY'];
		}
		if (isset($_SERVER['HTTP_DOLAPIKEY'])) {
			$apiKey = $_SERVER['HTTP_DOLAPIKEY'];
		} elseif ($apiKey === '' && function_exists('getallheaders')) {
			$headers = getallheaders();
			$apiKey = preg_replace('/^Bearer\s+/i', '', empty($headers['Authorization']) ? '' : $headers['Authorization']);
		}

		return dol_string_nounprintableascii((string) $apiKey, 1);
	}

	/**
	 * Parse an API date value into Dolibarr timestamp.
	 *
	 * @param string $value Date value
	 * @return int
	 */
	private function parseDateField($value)
	{
		$value = trim((string) $value);
		if ($value === '') {
			return 0;
		}

		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches)) {
			return dol_mktime(0, 0, 0, (int) $matches[2], (int) $matches[3], (int) $matches[1]);
		}
		if (preg_match('/^(\d{4})\/(\d{2})\/(\d{2})$/', $value, $matches)) {
			return dol_mktime(0, 0, 0, (int) $matches[2], (int) $matches[3], (int) $matches[1]);
		}
		if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $value, $matches)) {
			return dol_mktime(0, 0, 0, (int) $matches[2], (int) $matches[1], (int) $matches[3]);
		}

		throw new RestException(400, 'Invalid date format: '.$value);
	}

	/**
	 * Find existing social charge by import key in entity.
	 *
	 * @param string $importKey Import key
	 * @param int    $entity    Entity id
	 * @return int
	 */
	private function findExistingSocialChargeByImportKey($importKey, $entity)
	{
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."chargesociales";
		$sql .= " WHERE entity = ".((int) $entity);
		$sql .= " AND import_key = '".$this->db->escape($importKey)."'";
		$sql .= " ORDER BY rowid ASC";
		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(500, 'Failed to check duplicate social charge: '.$this->db->lasterror());
		}

		$id = 0;
		if ($obj = $this->db->fetch_object($resql)) {
			$id = (int) $obj->rowid;
		}
		$this->db->free($resql);

		return $id;
	}

	/**
	 * Store idempotency key and voucher notes after core object creation.
	 *
	 * @param int    $chargeId  Social charge id
	 * @param int    $entity    Entity id
	 * @param array  $payload   Request payload
	 * @param string $importKey Import key
	 * @return void
	 */
	private function storeVoucherMetadata($chargeId, $entity, array $payload, $importKey)
	{
		$notePrivate = trim((string) (!empty($payload['note_private']) ? $payload['note_private'] : ''));
		$paymentReference = trim((string) (!empty($payload['payment_reference']) ? $payload['payment_reference'] : ''));
		if ($paymentReference !== '' && strpos($notePrivate, $paymentReference) === false) {
			$notePrivate .= ($notePrivate !== '' ? "\n" : '').'Payment reference: '.$paymentReference;
		}

		$sql = "UPDATE ".MAIN_DB_PREFIX."chargesociales SET";
		$updates = array();
		if ($importKey !== '') {
			$updates[] = " import_key = '".$this->db->escape($importKey)."'";
		}
		if ($notePrivate !== '') {
			$updates[] = " note_private = '".$this->db->escape($notePrivate)."'";
		}
		if (empty($updates)) {
			return;
		}

		$sql .= implode(',', $updates);
		$sql .= " WHERE rowid = ".((int) $chargeId)." AND entity = ".((int) $entity);

		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(500, 'Failed to store tax voucher metadata: '.$this->db->lasterror());
		}
	}

	/**
	 * Update EcoValor extrafields on a product.
	 *
	 * @param int   $id           Product id
	 * @param array $request_data Request payload
	 * @return array
	 *
	 * @url PUT ecovalor/{id}
	 */
	public function putEcoValor($id, $request_data = null)
	{
		$this->assertEcoFeeEnabled();
		if (!DolibarrApiAccess::$user->hasRight('produit', 'creer')) {
			throw new RestException(403, 'Not enough rights to update products');
		}
		if (!is_array($request_data)) {
			throw new RestException(400, 'Invalid request body');
		}

		$product = new Product($this->db);
		if ($product->fetch((int) $id) <= 0) {
			throw new RestException(404, 'Product not found');
		}
		if (!DolibarrApi::_checkAccessToResource('product', $product->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$product->fetch_optionals();
		$options = array();
		$selectFields = array(
			'scheme' => array('SPV', 'NOVO_VERDE', 'ELECTRAO', 'ERP_PORTUGAL', 'VALORPNEU', 'VALORCAR', 'SOGILUB', 'OTHER'),
			'stream' => array('PACKAGING', 'WEEE', 'BATTERIES', 'TYRES', 'OILS', 'VEHICLES', 'OTHER'),
			'material' => array('GLASS', 'PAPER_CARD', 'PLASTIC', 'STEEL', 'ALUMINIUM', 'WOOD', 'ECAL', 'MIXED', 'WEEE', 'BATTERY', 'TYRE', 'OIL', 'CUSTOM'),
			'packaging_type' => array('PRIMARY', 'SERVICE', 'SECONDARY', 'TERTIARY', 'INDUSTRIAL', 'REUSABLE', 'OTHER'),
			'ecomodulation' => array('STANDARD', 'BONUS', 'PENALTY', 'EXEMPT', 'CUSTOM'),
		);
		foreach ($selectFields as $field => $allowedValues) {
			if (array_key_exists($field, $request_data)) {
				$options['options_kreaecofee_'.$field] = $this->normalizeEcoValorSelectCode($request_data[$field], $allowedValues, $field);
			}
		}
		if (array_key_exists('rate_source', $request_data)) {
			$options['options_kreaecofee_rate_source'] = $this->sanitizeEcoValorText($request_data['rate_source'], 255);
		}
		if (array_key_exists('rate', $request_data)) {
			$options['options_kreaecofee_rate'] = price2num($request_data['rate'], 'MU');
		}
		if (array_key_exists('basis', $request_data)) {
			$basisId = $this->resolveEcoFeeUnitId($request_data['basis']);
			if ($basisId <= 0) {
				throw new RestException(400, 'Invalid basis unit');
			}
			$options['options_kreaecofee_basis'] = $basisId;
		}
		if (array_key_exists('kg_per_unit', $request_data)) {
			$options['options_kreaecofee_kg_per_unit'] = price2num($request_data['kg_per_unit'], 'MU');
		}
		if (array_key_exists('calc', $request_data)) {
			$options['options_kreaecofee_calc'] = ((int) $request_data['calc'] ? 1 : 0);
		}
		if (array_key_exists('line_label', $request_data)) {
			$options['options_kreaecofee_line_label'] = trim((string) $request_data['line_label']);
		}
		if (array_key_exists('line_product_id', $request_data)) {
			$options['options_kreaecofee_line_product'] = (int) $request_data['line_product_id'];
		}
		if (empty($options)) {
			throw new RestException(400, 'No EcoValor fields provided');
		}

		$product->array_options = array_merge($product->array_options, $options);
		$result = $product->insertExtraFields();
		if ($result < 0) {
			throw new RestException(500, 'Failed to update extrafields: '.$product->error);
		}

		$manager = new KreaEcoFeeEcoLineManager($this->db);
		$syncResult = $manager->syncProductCostPriceForProduct($product);
		if ($syncResult < 0) {
			throw new RestException(500, 'Failed to update cost price: '.$manager->error);
		}

		$product->fetch_optionals();
		return $this->_cleanObjectDatas($product);
	}

	private function normalizeEcoValorSelectCode($value, $allowedValues, $field)
	{
		$code = strtoupper(trim((string) $value));
		if ($code === '') {
			return '';
		}
		if (!in_array($code, $allowedValues, true)) {
			throw new RestException(400, 'Invalid EcoValor '.$field);
		}
		return $code;
	}

	private function sanitizeEcoValorText($value, $limit)
	{
		$value = trim((string) $value);
		if ($value === '') {
			return '';
		}
		if (function_exists('dol_string_nohtmltag')) {
			$value = dol_string_nohtmltag($value, 1);
		} else {
			$value = strip_tags($value);
		}
		$value = trim(preg_replace('/\s+/', ' ', $value));
		return function_exists('dol_trunc') ? dol_trunc($value, $limit) : substr($value, 0, $limit);
	}

	/**
	 * Add or update an EcoValor line for a document line.
	 *
	 * @param array $request_data Request payload
	 * @return array
	 *
	 * @url POST ecovalor/line
	 */
	public function postEcoValorLine($request_data = null)
	{
		global $conf, $langs;

		$this->assertEcoFeeEnabled();
		if (!is_array($request_data)) {
			throw new RestException(400, 'Invalid request body');
		}

		$docType = $this->normalizeEcoFeeDocType(!empty($request_data['type']) ? $request_data['type'] : (!empty($request_data['doc_type']) ? $request_data['doc_type'] : ''));
		if ($docType === '') {
			throw new RestException(400, 'Invalid or missing type');
		}
		$lineId = !empty($request_data['line_id']) ? (int) $request_data['line_id'] : (!empty($request_data['id']) ? (int) $request_data['id'] : 0);
		if ($lineId <= 0) {
			throw new RestException(400, 'Missing line_id');
		}

		$line = $this->fetchEcoFeeLineForDocType($docType, $lineId);
		$documentId = $this->getEcoFeeDocumentIdForLine($docType, $line);
		if ($documentId <= 0) {
			throw new RestException(400, 'Unable to determine document id from line');
		}

		$this->assertEcoFeeDocumentRights($docType, $documentId);
		$manager = new KreaEcoFeeEcoLineManager($this->db);
		$result = $manager->syncEcoLineForDocType($docType, $line, DolibarrApiAccess::$user, $langs, $conf);
		if ($result < 0) {
			throw new RestException(500, 'EcoValor sync failed: '.$manager->error);
		}

		return array('type' => $docType, 'line_id' => $lineId, 'document_id' => $documentId, 'result' => $result);
	}

	private function assertEcoFeeEnabled()
	{
		if (!isModEnabled('kreatax') || (!getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0) && !getDolGlobalInt('KREATAX_VOLTA_ENABLED', 0) && !getDolGlobalInt('KREATAX_IEC_ENABLED', 0))) {
			throw new RestException(403, 'KreaTax visible-fee automation is disabled');
		}
	}

	private function normalizeEcoFeeDocType($value)
	{
		$value = strtolower(trim((string) $value));
		$map = array(
			'invoice' => 'invoice',
			'customer_invoice' => 'invoice',
			'facture' => 'invoice',
			'supplier_invoice' => 'supplier_invoice',
			'invoice_supplier' => 'supplier_invoice',
			'facture_fourn' => 'supplier_invoice',
			'proposal' => 'proposal',
			'propal' => 'proposal',
			'order' => 'order',
			'commande' => 'order',
			'customer_order' => 'order',
		);

		return !empty($map[$value]) ? $map[$value] : '';
	}

	private function fetchEcoFeeLineForDocType($docType, $lineId)
	{
		switch ($docType) {
			case 'invoice':
				require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/factureligne.class.php';
				$line = new FactureLigne($this->db);
				break;
			case 'supplier_invoice':
				require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.ligne.class.php';
				$line = new SupplierInvoiceLine($this->db);
				break;
			case 'proposal':
				require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propaleligne.class.php';
				$line = new PropaleLigne($this->db);
				break;
			case 'order':
				require_once DOL_DOCUMENT_ROOT.'/commande/class/orderline.class.php';
				$line = new OrderLine($this->db);
				break;
			default:
				throw new RestException(400, 'Unsupported document type');
		}

		if ($line->fetch((int) $lineId) <= 0) {
			throw new RestException(404, 'Line not found');
		}

		return $line;
	}

	private function getEcoFeeDocumentIdForLine($docType, $line)
	{
		if ($docType === 'invoice') {
			return !empty($line->fk_facture) ? (int) $line->fk_facture : 0;
		}
		if ($docType === 'supplier_invoice') {
			return !empty($line->fk_facture_fourn) ? (int) $line->fk_facture_fourn : 0;
		}
		if ($docType === 'proposal') {
			return !empty($line->fk_propal) ? (int) $line->fk_propal : 0;
		}
		if ($docType === 'order') {
			return !empty($line->fk_commande) ? (int) $line->fk_commande : 0;
		}
		return 0;
	}

	private function assertEcoFeeDocumentRights($docType, $documentId)
	{
		if ($docType === 'invoice') {
			if (!DolibarrApiAccess::$user->hasRight('facture', 'creer') || !DolibarrApi::_checkAccessToResource('facture', (int) $documentId)) {
				throw new RestException(403, 'Not enough rights to update invoices');
			}
			return;
		}
		if ($docType === 'supplier_invoice') {
			if (!DolibarrApiAccess::$user->hasRight('fournisseur', 'facture', 'creer') || !DolibarrApi::_checkAccessToResource('fournisseur', (int) $documentId, 'facture_fourn', 'facture')) {
				throw new RestException(403, 'Not enough rights to update supplier invoices');
			}
			return;
		}
		if ($docType === 'proposal') {
			if (!DolibarrApiAccess::$user->hasRight('propal', 'creer') || !DolibarrApi::_checkAccessToResource('propal', (int) $documentId)) {
				throw new RestException(403, 'Not enough rights to update proposals');
			}
			return;
		}
		if ($docType === 'order') {
			if (!DolibarrApiAccess::$user->hasRight('commande', 'creer') || !DolibarrApi::_checkAccessToResource('commande', (int) $documentId)) {
				throw new RestException(403, 'Not enough rights to update orders');
			}
			return;
		}

		throw new RestException(400, 'Unsupported document type');
	}

	private function resolveEcoFeeUnitId($value)
	{
		if (is_numeric($value)) {
			return (int) $value;
		}
		$code = strtoupper(trim((string) $value));
		if ($code === '') {
			return 0;
		}

		$unit = new CUnits($this->db);
		$unitId = (int) $unit->getUnitFromCode($code, 'code', 'qty');
		if ($unitId <= 0) {
			$unitId = (int) $unit->getUnitFromCode($code, 'code', 'weight');
		}
		if ($unitId <= 0) {
			$unitId = (int) $unit->getUnitFromCode($code, 'short_label', 'qty');
		}
		if ($unitId <= 0) {
			$unitId = (int) $unit->getUnitFromCode($code, 'short_label', 'weight');
		}

		return $unitId;
	}
}

/**
 * Direct endpoint class name expected by Dolibarr API loader for /kreatax.
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user}
 */
class Kreatax extends KreataxApi
{
}
