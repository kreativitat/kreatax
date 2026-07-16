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

/**
 * \file    htdocs/custom/kreatax/js/kreatax_payment.js.php
 * \ingroup kreatax
 * \brief   Supplier payment adjustment and social charge audit display.
 */

if (!defined('NOREQUIREUSER')) {
	define('NOREQUIREUSER', '1');
}
if (!defined('NOREQUIREDB')) {
	define('NOREQUIREDB', '1');
}
if (!defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}
if (!defined('NOREQUIRETRAN')) {
	define('NOREQUIRETRAN', '1');
}
if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', 1);
}
if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1);
}
if (!defined('NOLOGIN')) {
	define('NOLOGIN', 1);
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', 1);
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', 1);
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', 1);
}
if (!defined('NOBROWSERNOTIF')) {
	define('NOBROWSERNOTIF', 1);
}

require '../../../main.inc.php';

header('Content-Type: application/javascript');
if (empty($dolibarr_nocache)) {
	header('Cache-Control: max-age=3600, public, must-revalidate');
} else {
	header('Cache-Control: no-cache');
}
?>
(function (window, document, $) {
	'use strict';

	if (!$) {
		return;
	}

	var endpointUrl = <?php echo json_encode(DOL_URL_ROOT.'/custom/kreatax/ajax/payment_adjustment.php'); ?>;
	var socialChargeCreatorsEndpointUrl = <?php echo json_encode(DOL_URL_ROOT.'/custom/kreatax/ajax/socialcharge_creators.php'); ?>;

	function parseAmount(value) {
		value = String(value || '0').replace(/\u00a0/g, '').replace(/\s/g, '');
		var comma = value.lastIndexOf(',');
		var dot = value.lastIndexOf('.');
		if (comma >= 0 && dot >= 0) {
			if (comma > dot) {
				value = value.replace(/\./g, '').replace(',', '.');
			} else {
				value = value.replace(/,/g, '');
			}
		} else if (comma >= 0) {
			value = value.replace(',', '.');
		}
		var parsed = parseFloat(value);
		return isNaN(parsed) ? 0 : parsed;
	}

	function formatInputAmount(value) {
		return (Math.round((value + Number.EPSILON) * 100) / 100).toFixed(2);
	}

	function formatDisplayAmount(value) {
		if (typeof window.pricejs === 'function') {
			return window.pricejs(value, 'MT');
		}
		return formatInputAmount(value);
	}

	function currentSupplierInvoiceId() {
		var params = new URLSearchParams(window.location.search || '');
		return parseInt(params.get('facid') || params.get('id') || '0', 10) || 0;
	}

	function collectInvoiceIds() {
		var invoiceIds = [];
		var seen = {};
		$('input[name^="amount_"]').each(function () {
			var match = String(this.name || '').match(/^amount_(\d+)$/);
			if (!match) {
				return;
			}
			var invoiceId = parseInt(match[1], 10);
			if (invoiceId > 0 && !seen[invoiceId]) {
				seen[invoiceId] = true;
				invoiceIds.push(invoiceId);
			}
		});
		return invoiceIds;
	}

	function ensureNotice(helpText, amountInput) {
		if (!helpText || $('#kreatax_supplier_payment_notice').length) {
			return;
		}
		var table = amountInput.closest('table');
		if (table.length) {
			table.before('<div id="kreatax_supplier_payment_notice" class="info">' + $('<div>').text(helpText).html() + '</div>');
		}
	}

	function applyRow(invoiceId, row, labels, currentInvoiceId, amountPrefix, remainPrefix, withheldValue, hintSuffix) {
		var amountInput = $('input[name="' + amountPrefix + invoiceId + '"]');
		var remainInput = $('input[name="' + remainPrefix + invoiceId + '"]');
		if (!amountInput.length) {
			return false;
		}

		var legalRemain = remainInput.length ? parseAmount(remainInput.val()) : parseAmount(row.legal_remain || row.multicurrency_legal_remain);
		var withheld = parseAmount(withheldValue);
		if (legalRemain <= 0 || withheld <= 0) {
			return false;
		}

		var bankPayment = Math.max(0, legalRemain - withheld);
		var bankPaymentFormatted = formatInputAmount(bankPayment);
		var currentValue = $.trim(amountInput.val());
		if ((currentValue === '' && parseInt(invoiceId, 10) === currentInvoiceId) || (currentValue !== '' && Math.abs(parseAmount(currentValue) - legalRemain) < 0.005)) {
			amountInput.val(bankPaymentFormatted).trigger('change');
		}

		$('.AutoFillAmount[data-rowname="' + amountPrefix + invoiceId + '"]').attr('data-value', bankPaymentFormatted).data('value', bankPaymentFormatted);

		var amountCell = amountInput.closest('td');
		var hintId = 'kreatax_payment_hint_' + hintSuffix + '_' + invoiceId;
		if (amountCell.length && !$('#' + hintId).length) {
			amountCell.append(
				'<div id="' + hintId + '" class="opacitymedium small">' +
				$('<div>').text(labels.formula + ': ' + labels.legal + ' ' + formatDisplayAmount(legalRemain) + ' - ' + labels.withheld + ' ' + formatDisplayAmount(withheld) + ' = ' + labels.bank + ' ' + formatDisplayAmount(bankPayment)).html() +
				'<br>' +
				$('<div>').text(labels.settlement + ': ' + formatDisplayAmount(withheld)).html() +
				'</div>'
			);
		}

		var remainCell = amountCell.prev('td');
		if (remainCell.length && !remainCell.find('.kreatax-payment-net-remain-' + hintSuffix).length) {
			remainCell.append('<br><span class="opacitymedium small kreatax-payment-net-remain-' + hintSuffix + '">' + $('<div>').text(labels.bank + ': ' + formatDisplayAmount(bankPayment)).html() + '</span>');
		}

		return true;
	}

	function applyAdjustments(response) {
		var rows = response && response.rows ? response.rows : {};
		var labels = $.extend({
			formula: 'KreaTax net payment',
			legal: 'Legal remainder',
			withheld: 'Withheld amount',
			net: 'Net payable',
			bank: 'Bank payment amount',
			settlement: 'Retention settlement to create'
		}, response && response.labels ? response.labels : {});
		var currentInvoiceId = currentSupplierInvoiceId();

		$.each(rows, function (invoiceId, row) {
			var mainApplied = applyRow(invoiceId, row, labels, currentInvoiceId, 'amount_', 'remain_', row.withheld, 'main');
			if (mainApplied) {
				ensureNotice(response.help, $('input[name="amount_' + invoiceId + '"]'));
			}
			if (row.withheld_multicurrency !== null && row.withheld_multicurrency !== undefined) {
				applyRow(invoiceId, row, labels, currentInvoiceId, 'multicurrency_amount_', 'multicurrency_remain_', row.withheld_multicurrency, 'multicurrency');
			}
		});
	}

	function socialChargeListRows() {
		var rows = {};
		$('table.tagtable.liste tr.oddeven').each(function () {
			var row = $(this);
			var cardLink = row.find('a[href*="/compta/sociales/card.php?id="]').first();
			if (!cardLink.length) {
				return;
			}

			var match = String(cardLink.attr('href') || '').match(/[?&]id=(\d+)/);
			var chargeId = match ? parseInt(match[1], 10) : 0;
			if (!chargeId || rows[chargeId]) {
				return;
			}

			var targetCell = cardLink.closest('td');
			if (!targetCell.length || targetCell.find('.kreatax-socialcharge-creator').length) {
				return;
			}

			var creator = $('<div>', {
				'class': 'opacitymedium small kreatax-socialcharge-creator',
				'data-charge-id': chargeId
			});
			creator.append($('<span>', {'class': 'kreatax-socialcharge-creator-label'}));
			creator.append(document.createTextNode(' '));
			creator.append($('<span>', {
				'class': 'kreatax-socialcharge-creator-value',
				text: '\u2026'
			}));
			targetCell.append(creator);
			rows[chargeId] = creator;
		});
		return rows;
	}

	function applySocialChargeCreators(response, listRows) {
		var rows = response && response.rows ? response.rows : {};
		var label = response && response.label ? response.label : 'Created by';

		$.each(listRows, function (chargeId, creator) {
			var row = rows[chargeId] || null;
			creator.find('.kreatax-socialcharge-creator-label').text(label + ':');
			var value = creator.find('.kreatax-socialcharge-creator-value').empty();
			if (row && row.user_id > 0 && row.name) {
				$('<a>', {
					href: row.url,
					text: row.name
				}).appendTo(value);
			} else {
				value.text('\u2014');
			}
		});
	}

	$(function () {
		if (!/\/fourn\/facture\/paiement\.php$/.test(window.location.pathname || '')) {
			return;
		}

		var invoiceIds = collectInvoiceIds();
		if (!invoiceIds.length) {
			return;
		}

		$.ajax({
			url: endpointUrl,
			method: 'GET',
			dataType: 'json',
			data: {
				invoice_ids: invoiceIds
			}
		}).done(function (response) {
			applyAdjustments(response);
		});
	});

	$(function () {
		if (!/\/compta\/sociales\/list\.php$/.test(window.location.pathname || '')) {
			return;
		}

		var listRows = socialChargeListRows();
		var chargeIds = Object.keys(listRows);
		if (!chargeIds.length) {
			return;
		}

		$.ajax({
			url: socialChargeCreatorsEndpointUrl,
			method: 'GET',
			dataType: 'json',
			data: {
				charge_ids: chargeIds
			}
		}).done(function (response) {
			applySocialChargeCreators(response, listRows);
		}).fail(function () {
			$.each(listRows, function (chargeId, creator) {
				creator.remove();
			});
		});
	});
})(window, document, window.jQuery);
