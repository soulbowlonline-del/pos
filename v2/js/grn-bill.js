/*
 * "Read a vendor bill" on the GRN screen (purchaseBillDetail/index).
 *
 * Draws a button under Merge. A photo or PDF of the vendor's bill is sent to
 * /v2/ai/bill-grn - or, with "Parse image", the photos the receiving app
 * already sent for this GRN are named to /v2/ai/bill-grn-photos - which
 * reads it with Claude and answers with which bill
 * line belongs to which line of the grid (GrnBillFill.php). This script then
 * does what a storekeeper does with the paper bill: it types the received
 * qty, MRP, rate and discount % - in the GRN's units, pieces at a rate before
 * GST, which GrnBillFill works out when the bill counts cases or prints its
 * prices with the tax in - into the grid's own inputs and fires their change
 * events. Every amount, tax and total is worked out by the screen's
 * own gridcalculation(); nothing is calculated here and nothing is saved -
 * the storekeeper checks the grid and presses Update, as always.
 *
 * Everything is drawn from javascript on purpose: the page's own markup is
 * compared with Yii 1's by the page sweeps and must not change.
 */
(function ($) {
	'use strict';

	var cfg = window.DASPOS_GRN_BILL;
	if (!cfg || !$) {
		return;
	}
	var $merge = $('.content-header a.export-btn').first();
	if (!$merge.length) {
		return;
	}

	function esc(s) {
		return $('<div>').text(s === null || s === undefined ? '' : String(s)).html();
	}
	function money(v) {
		return v === null || v === undefined || v === '' || isNaN(v) ? '' : Number(v).toFixed(2);
	}
	function qty(v) {
		return v === null || v === undefined || v === '' || isNaN(v) ? '' : String(parseFloat(Number(v).toFixed(3)));
	}
	function num(s) {
		var n = parseFloat(s);
		return isNaN(n) ? 0 : n;
	}
	function positive(v) {
		return v !== null && v !== undefined && v > 0 ? v : null;
	}

	// ---------------------------------------------------------------- panel

	var $panel = $(
		'<div class="ai-grn-bill">'
		+ '<input type="file" class="ai-grn-file" accept="application/pdf,image/jpeg,image/png,image/webp,image/gif" style="display:none">'
		+ '<button type="button" class="btn btn-info ai-grn-read"><i class="fa fa-magic"></i> Read a vendor bill</button> '
		+ '<button type="button" class="btn btn-default ai-grn-again" style="display:none"></button> '
		+ '<span class="ai-thinking ai-grn-wait" style="display:none"><i class="fa fa-spinner fa-spin"></i> Reading the bill - this takes up to a minute.</span>'
		+ '<span class="ai-grn-hint"></span>'
		+ '</div>');
	var $result = $('<div class="ai-grn-result" style="display:none"></div>');
	$merge.after($panel);
	$('section.content').first().prepend($result);

	var $file = $panel.find('.ai-grn-file');
	var $read = $panel.find('.ai-grn-read');
	var $again = $panel.find('.ai-grn-again');
	var $wait = $panel.find('.ai-grn-wait');
	var $hint = $panel.find('.ai-grn-hint');

	if (cfg.reason) {
		$read.prop('disabled', true);
		$hint.text(cfg.reason);
	} else if (!cfg.poid) {
		$read.prop('disabled', true);
		$hint.text('Choose the vendor and the purchase bill number first.');
	} else {
		$hint.text('Upload the PDF or a photo of the bill: the grid below is filled from it. Nothing is saved until you press Update.');
	}
	if (cfg.last && cfg.poid) {
		$again.html('<i class="fa fa-repeat"></i> Fill again from ' + esc(cfg.last.file) + ' (read at ' + esc(cfg.last.time) + ', no new reading)').show();
	}

	// The photos the receiving app sent for this GRN (api item/grnImage): a
	// tick box each, all ticked, and "Parse image", which reads the ticked
	// ones together as one bill - no upload from this computer. A photo that
	// is not a page of the bill (the goods, a challan) is unticked first.
	var photos = cfg.photos || [];
	var $photos = $();
	var $parse = $();
	function ticked() {
		return $photos.find('input.ai-grn-photo-tick:checked').map(function () { return this.value; }).get();
	}
	function parseState() {
		var n = ticked().length;
		$parse.prop('disabled', !!cfg.reason || n === 0)
			.html('<i class="fa fa-magic"></i> Parse image' + (photos.length > 1 ? ' (' + n + ' of ' + photos.length + ')' : ''));
	}
	if (photos.length && cfg.poid) {
		// The app may send a PDF of the bill in place of photos.
		var word = $.grep(photos, function (p) { return p.pdf; }).length ? 'file' : 'photo';
		$photos = $('<div class="ai-grn-photos">'
			+ '<div class="ai-grn-photos-head"><b>' + photos.length + ' ' + word + (photos.length === 1 ? '' : 's') + ' kept with this GRN</b> '
			+ '<button type="button" class="btn btn-info ai-grn-parse"></button> '
			+ '<span class="ai-grn-hint">' + (photos.length === 1 ? 'The grid below is filled from the ' + word + '.'
				: 'The ticked ' + word + 's are read together as one bill. Untick any that is not a page of the bill.')
			+ ' Nothing is saved until you press Update.</span></div>'
			+ '<div class="ai-grn-thumbs">' + $.map(photos, function (p, i) {
				return '<label class="ai-grn-photo" title="' + esc(p.name) + '">'
					+ '<button type="button" class="ai-grn-photo-remove" data-id="' + p.id + '" title="Remove this ' + (p.pdf ? 'PDF' : 'photo') + ' from the GRN">&times;</button>'
					+ '<div><input type="checkbox" class="ai-grn-photo-tick" value="' + p.id + '" checked> ' + (i + 1) + '</div>'
					+ '<a href="' + esc(p.url) + '" target="_blank" rel="noopener" title="Open the ' + (p.pdf ? 'PDF' : 'photo') + '">'
					+ (p.pdf ? '<span class="ai-grn-pdf"><i class="fa fa-file-pdf-o"></i> PDF</span>' : '<img src="' + esc(p.url) + '" alt="Photo ' + (i + 1) + '" loading="lazy">') + '</a>'
					+ '<span>' + esc(p.time) + '</span></label>';
			}).join('') + '</div></div>');
		$panel.append($photos);
		$parse = $photos.find('.ai-grn-parse');
		parseState();
		$photos.on('change', 'input.ai-grn-photo-tick', function () {
			$(this).closest('.ai-grn-photo').toggleClass('ai-grn-photo-off', !this.checked);
			parseState();
		});
		// The X on a tile removes that file from the GRN for good - the one
		// uploaded by mistake - where unticking only leaves it out of this
		// reading. The server refuses once the GRN is approved.
		$photos.on('click', '.ai-grn-photo-remove', function (e) {
			e.preventDefault();
			var $button = $(this);
			var $tile = $button.closest('.ai-grn-photo');
			if (!window.confirm('Remove this file from the GRN? It cannot be brought back.')) {
				return;
			}
			$button.prop('disabled', true);
			$.ajax({url: cfg.photoDeleteUrl, type: 'POST', data: {id: $button.data('id')}, dataType: 'json'})
				.done(function (data) {
					if (!data || !data.ok) {
						$button.prop('disabled', false);
						window.alert(data && data.error ? data.error : 'The file could not be removed.');
						return;
					}
					photos = $.grep(photos, function (p) { return String(p.id) !== String($button.data('id')); });
					$tile.remove();
					if (!photos.length) {
						$photos.remove();
						return;
					}
					$photos.find('.ai-grn-photos-head b').text(photos.length + ' ' + word + (photos.length === 1 ? '' : 's') + ' from the app');
					parseState();
				})
				.fail(function () {
					$button.prop('disabled', false);
					window.alert('The file could not be removed. Reload the page and try again.');
				});
		});
		$parse.on('click', function () {
			var ids = ticked();
			if (!ids.length) {
				return;
			}
			if (cfg.maxPhotos && ids.length > cfg.maxPhotos) {
				window.alert('At most ' + cfg.maxPhotos + ' photos can be read as one bill. Untick the ones that are not pages of the bill.');
				return;
			}
			var body = {poid: cfg.poid, ids: ids};
			body[cfg.csrfParam] = cfg.csrfToken;
			busy(true);
			$result.hide();
			$.ajax({url: cfg.photosUrl, type: 'POST', data: body, dataType: 'json', timeout: 280000}).done(done).fail(failed);
		});
	}

	function busy(on) {
		$read.prop('disabled', on);
		$again.prop('disabled', on);
		if (on) {
			$parse.prop('disabled', true);
		} else {
			parseState();
		}
		$photos.find('input.ai-grn-photo-tick, .ai-grn-photo-remove').prop('disabled', on);
		$wait.toggle(on);
		if (on) {
			$hint.hide();
		}
	}
	function fail(message) {
		$result.html('<div class="ai-error">' + esc(message) + '</div>').show();
	}
	function done(data) {
		busy(false);
		if (!data || !data.ok) {
			fail(data && data.error ? data.error : 'The bill could not be read. Try again.');
			return;
		}
		var applied = apply(data);
		render(data, applied);
		lastFill = {plan: data, stats: applied};
		if (data.kept) {
			$hint.text(data.kept);
		}
		// After an item is created or linked in another tab, the same reading
		// can be matched again without reloading this page.
		$again.html('<i class="fa fa-repeat"></i> Fill again' + (data.file ? ' from ' + esc(data.file) : '') + ' (no new reading)').show();
	}
	function failed(xhr, status) {
		busy(false);
		fail(status === 'timeout' ? 'Reading took too long. Try again, or upload the bill one page at a time.'
			: (status === 'parsererror' ? 'The server did not answer as expected - you may have been signed out. Reload the page and try again.'
			: (xhr.status === 403 ? 'You are not allowed to read bills, or the page is stale - reload it and try again.'
			: (xhr.status === 413 ? 'The file is too large to upload.'
			: 'The bill could not be read (the server answered ' + xhr.status + '). Try again.'))));
	}

	$read.on('click', function () {
		$file.val('');
		$file.trigger('click');
	});
	$file.on('change', function () {
		if (!this.files || !this.files.length) {
			return;
		}
		var body = new FormData();
		body.append(cfg.csrfParam, cfg.csrfToken);
		body.append('poid', cfg.poid);
		body.append('bill', this.files[0]);
		busy(true);
		$result.hide();
		$.ajax({url: cfg.readUrl, type: 'POST', data: body, processData: false, contentType: false, dataType: 'json', timeout: 280000})
			.done(done).fail(failed);
	});
	$again.on('click', function () {
		busy(true);
		$.ajax({url: cfg.lastUrl, type: 'GET', dataType: 'json', cache: false, timeout: 60000}).done(done).fail(failed);
	});

	// ---------------------------------------------------- the vendor's names

	// What was filled on this page: the pairs Update makes the vendor's names.
	var lastFill = null;

	/*
	 * After "it is this line" the page reloads, so that the grid is as it was
	 * saved, and the same reading is filled in again with the name now known.
	 */
	var REFILL = 'daspos-grn-refill';
	try {
		if (window.sessionStorage.getItem(REFILL) === String(cfg.poid)) {
			window.sessionStorage.removeItem(REFILL);
			if (cfg.last && cfg.poid && !cfg.reason) {
				$again.trigger('click');
			}
		}
	} catch (e) { /* no session storage: the button is there to press */ }

	function billLine(plan, n) {
		var found = null;
		$.each([plan.fills, plan.missing, plan.unmatched], function (_, list) {
			$.each(list, function (_, l) {
				if (l.n === n) {
					found = l;
				}
			});
		});
		return found;
	}
	function saveName(n, detailId, alt) {
		var body = {poid: cfg.poid, n: n};
		if (alt === undefined) {
			body.detail_id = detailId;
		} else {
			body.alt = alt;
		}
		body[cfg.csrfParam] = cfg.csrfToken;
		return $.ajax({url: cfg.nameUrl, type: 'POST', data: body, dataType: 'json', timeout: 30000});
	}
	/** After a name is saved: the page as it was saved, and the same reading filled again. */
	function refill() {
		try {
			window.sessionStorage.setItem(REFILL, String(cfg.poid));
		} catch (e) { /* "Fill again" does the same by hand */ }
		window.location.reload();
	}

	// "This is the item": one of the vendor's items shown beside a bill line
	// that found nothing. It is not on this GRN, so the line then waits under
	// "On the bill, not on this GRN" for Add Item - and is known next time.
	$result.on('click', '.ai-grn-alt', function (e) {
		e.preventDefault();
		var $button = $(this);
		var plan = $result.data('plan');
		var l = plan && billLine(plan, $button.data('n'));
		var a = l && l.alternatives && l.alternatives[$button.data('k')];
		if (!a) {
			return;
		}
		if (!window.confirm('Save "' + l.description + '" as this vendor\'s name for\n' + a.title + (a.mrp > 0 ? ' · MRP ' + money(a.mrp) : '') + ' · ' + a.barcode
			+ '\nand fill the grid again?\n\nThis item is not on this GRN: the line will be listed for Add Item.\n'
			+ 'The page reloads: anything typed into the grid and not saved with Update is dropped.')) {
			return;
		}
		$button.prop('disabled', true);
		saveName(l.n, 0, $button.data('k')).done(function (data) {
			if (data && data.ok) {
				refill();
				return;
			}
			$button.prop('disabled', false);
			window.alert(data && data.error ? data.error : 'The name could not be saved.');
		}).fail(function () {
			$button.prop('disabled', false);
			window.alert('The name could not be saved. Reload the page and try again.');
		});
	});

	// "It is this line": the storekeeper says which GRN line a bill line is.
	$result.on('change', '.ai-grn-pick', function () {
		var $pick = $(this);
		var plan = $result.data('plan');
		var id = parseInt($pick.val(), 10);
		var l = plan && billLine(plan, $pick.data('n'));
		if (!id || !l) {
			return;
		}
		var item = $pick.find('option:selected').text().replace(/ — same MRP as the bill$/, '');
		if (!window.confirm('Save "' + l.description + '" as this vendor\'s name for\n' + item + '\nand fill the grid again?\n\n'
			+ 'The page reloads: anything typed into the grid and not saved with Update is dropped.')) {
			$pick.val('');
			return;
		}
		$pick.prop('disabled', true);
		saveName(l.n, id).done(function (data) {
			if (!data || !data.ok) {
				$pick.prop('disabled', false).val('');
				window.alert(data && data.error ? data.error : 'The name could not be saved.');
				return;
			}
			refill();
		}).fail(function () {
			$pick.prop('disabled', false).val('');
			window.alert('The name could not be saved. Reload the page and try again.');
		});
	});

	// A pair that rested on its place alone, confirmed: nothing to fill again.
	$result.on('click', '.ai-grn-confirm', function (e) {
		e.preventDefault();
		var $button = $(this).prop('disabled', true);
		saveName($button.data('n'), $button.data('id')).done(function (data) {
			if (data && data.ok) {
				$button.replaceWith('<span class="ai-flag ok">saved as this vendor\'s name</span>');
			} else {
				$button.prop('disabled', false);
				window.alert(data && data.error ? data.error : 'The name could not be saved.');
			}
		}).fail(function () {
			$button.prop('disabled', false);
			window.alert('The name could not be saved. Reload the page and try again.');
		});
	});

	/*
	 * Update (or Save) answered "Success" for a grid that was filled from a
	 * bill on this page: the bill lines and the GRN lines they filled are
	 * what the storekeeper checked and saved, so each bill name is remembered
	 * as this vendor's name for that item. Not the pairs that rest on their
	 * place alone, not lines saved with nothing received, and not the ones a
	 * barcode or a name already known settled. Sent as a beacon: the screen
	 * reloads as soon as it has said the data is saved.
	 */
	$(document).ajaxSuccess(function (event, xhr, settings) {
		if (!lastFill || !lastFill.plan.names_kept || !cfg.learnUrl || !settings
			|| String(settings.url).indexOf('purchaseBillDetail/ajaxupdate') === -1
			|| $.trim(String(xhr.responseText)).indexOf('Success') !== 0) {
			return;
		}
		var pairs = [];
		$.each(lastFill.plan.fills, function (_, f) {
			var how = String(f.how || '');
			if ($.inArray(f, lastFill.stats.absent) !== -1 || f.by_place || f.fill_qty === null
				|| how === 'barcode' || how.indexOf("this vendor's name") === 0
				|| num($('#approve_input_qty' + f.detail_id).val()) <= 0) {
				return;
			}
			var pair = {n: [f.n].concat(f.also || []), detail_id: f.detail_id};
			var times = f.qty > 0 && f.fill_qty > 0 ? f.fill_qty / f.qty : 0;
			if (pair.n.length === 1 && times >= 2 && Math.abs(times - Math.round(times)) < 1e-6) {
				pair.pack = Math.round(times);   // the bill counts boxes of this many
			}
			pairs.push(pair);
		});
		lastFill = null;
		if (!pairs.length) {
			return;
		}
		var body = new window.FormData();
		body.append(cfg.csrfParam, cfg.csrfToken);
		body.append('poid', cfg.poid);
		body.append('pairs', JSON.stringify(pairs));
		if (!window.navigator.sendBeacon || !window.navigator.sendBeacon(cfg.learnUrl, body)) {
			$.ajax({url: cfg.learnUrl, type: 'POST', data: body, processData: false, contentType: false, async: false});
		}
	});

	// ----------------------------------------------------------------- fill

	/**
	 * Puts v into the input unless it already holds that number. True when
	 * the input changed; the old value stays in its title.
	 */
	function put($el, v, decimals, cls, why) {
		if (v === null || v === undefined || !$el.length) {
			return false;
		}
		var now = $el.val();
		var next = Number(v).toFixed(decimals);
		if (now !== '' && !isNaN(parseFloat(now)) && parseFloat(now).toFixed(decimals) === next) {
			return false;
		}
		$el.val(next).addClass(cls || 'ai-filled').attr('title', (why || 'Filled from the bill') + '; it was ' + (now === '' ? 'empty' : now));
		return true;
	}

	/** Types the bill into the grid, as a storekeeper would, and lets the screen calculate. */
	function apply(plan) {
		var stats = {rows: 0, cells: 0, amountGaps: [], absent: [], notOnBill: 0, zeroed: 0};

		// gridcalculation() ends by asking the server to redraw the tax table,
		// once per change. Filling fifty lines would ask two hundred times,
		// with the answers arriving in any order; ask once, at the end.
		var taxTable = window.checkTaxTable;
		var lastId = null;
		if (typeof taxTable === 'function') {
			window.checkTaxTable = function () {};
		}
		try {
			$.each(plan.fills, function (_, f) {
				var id = f.detail_id;
				var $qty = $('#approve_input_qty' + id);
				if (!$qty.length) {
					stats.absent.push(f);
					return;
				}
				var touched = 0;
				// Each change event runs the screen's own handler: the MRP's
				// sets the sale rate, the price's rounds to paise, the
				// discount's works the discount amount out of the %, and every
				// one recalculates the line. The values are the bill's in the
				// GRN's units - pieces, and a piece's rate before GST - as
				// GrnBillFill worked them out (fill_*); a qty, MRP or rate of
				// zero is a value the bill did not print, not one to type in.
				if (put($qty, positive(f.fill_qty), 3)) {
					$qty.trigger('change');
					touched++;
				}
				if (put($('#mrp_input' + id), positive(f.fill_mrp), 2, 'ai-filled ai-filled-mrp')) {
					$('#mrp_input' + id).trigger('change');
					touched++;
				}
				if (put($('#price_input' + id), positive(f.fill_rate), 2)) {
					$('#price_input' + id).trigger('change');
					touched++;
				}
				if (put($('#discount_input' + id), f.fill_discount, 2)) {
					$('#discount_input' + id).trigger('change');
					touched++;
				}
				// A discount in rupees goes in Disc Amt. The screen keeps a
				// typed amount only while Disc % is exactly 0.00.
				if (f.fill_discount_amt !== null && f.fill_discount_amt !== undefined) {
					put($('#discount_input' + id), 0, 2);
					$('#discount_input' + id).val('0.00');
					if (put($('#discount_amt_input' + id), f.fill_discount_amt, 2)) {
						touched++;
					}
					$('#discount_amt_input' + id).trigger('change');
				}
				if (f.free_detail_id && put($('#approve_input_qty' + f.free_detail_id), positive(f.fill_free_qty), 3)) {
					$('#approve_input_qty' + f.free_detail_id).trigger('change');
					touched++;
				}
				if (touched) {
					stats.rows++;
					stats.cells += touched;
					lastId = id;
				}
			});

			// The GRN's lines that the bill does not have (owner, 30 Sep
			// 2026: "keep the items not in the bill on the top row and
			// highlight the same and make them 0qty"). Marked in red where
			// they stand - staff, 22 Dec 2026: the grid must keep the order
			// the items were received in, before and after Update - and
			// their App Qty set to 0 through its own change event - unless the lines read do not add up to the
			// bill's total, when a line of the bill may have been missed and
			// a received item would be zeroed for it.
			var $absent = $();
			$.each(plan.untouched, function (_, r) {
				var $qty = $('#approve_input_qty' + r.detail_id);
				if (!$qty.length) {
					return;
				}
				$absent = $absent.add($qty.closest('tr').addClass('ai-grn-absent').attr('title', 'Not on the bill'));
				stats.notOnBill++;
				if (plan.bill.reading_adds_up && put($qty, 0, 3, 'ai-filled', 'Not on the bill: set to 0')) {
					$qty.trigger('change');
					stats.cells++;
					stats.zeroed++;
					lastId = r.detail_id;
				}
			});
		} finally {
			if (typeof taxTable === 'function') {
				window.checkTaxTable = taxTable;
				if (lastId !== null) {
					taxTable($('#select_tax' + lastId).val(), lastId);
				}
			}
		}

		// Does each line now come to what the bill shows for it? Bills print
		// either the taxable value or the total with tax; either will do.
		$.each(plan.fills, function (_, f) {
			var id = f.detail_id;
			var $total = $('#total_amount_input' + id);
			if (f.amount === null || !$total.length) {
				return;
			}
			var taxable = num($('#approve_input_qty' + id).val()) * num($('#price_input' + id).val())
				- num($('#discount_amt_input' + id).val()) - num($('#discount_amt1_input' + id).val());
			var total = num($total.val());
			var slack = Math.max(1, 0.01 * Math.abs(f.amount));
			if (Math.abs(f.amount - taxable) > slack && Math.abs(f.amount - total) > slack) {
				$total.addClass('ai-mismatch').attr('title', 'The bill shows ' + money(f.amount) + ' for this line');
				stats.amountGaps.push({f: f, taxable: taxable, total: total});
			}
		});

		var b = plan.bill;
		if (b.bill_no && $('#PurchaseBillDetail_bill_no').val() !== b.bill_no) {
			var $no = $('#PurchaseBillDetail_bill_no');
			$no.attr('title', 'Filled from the bill; it was ' + ($no.val() === '' ? 'empty' : $no.val())).val(b.bill_no).addClass('ai-filled');
			stats.cells++;
		}
		if (b.bill_date && $('#PurchaseBillDetail_bill_date').val() !== b.bill_date) {
			var $date = $('#PurchaseBillDetail_bill_date');
			$date.attr('title', 'Filled from the bill; it was ' + $date.val()).val(b.bill_date).addClass('ai-filled');
			try { $date.datepicker('update', b.bill_date); } catch (e) { /* no datepicker on this input */ }
			stats.cells++;
		}
		if (stats.cells) {
			// What the screen sets when a cell is typed in: Add Item then asks for Update first.
			$('#grid_changed').val('1');
		}
		return stats;
	}

	// --------------------------------------------------------------- result

	function flags(list) {
		return $.map(list || [], function (f) {
			return '<span class="ai-flag ' + esc(f[0]) + '">' + esc(f[1]) + '</span>';
		}).join(' ');
	}
	/** As the bill prints it: a percentage, or rupees off the line. */
	function discount(l) {
		return l.discount > 0 ? qty(l.discount) + '%' : (l.discount_amount > 0 ? money(l.discount_amount) : '');
	}
	/** "It is this line": the GRN's lines to choose from, for a bill line paired wrongly or not at all. */
	function pick(plan, l, current) {
		if (!plan.names_kept || !plan.grid || !plan.grid.length) {
			return '';
		}
		/*
		 * Each line with the figures saved on the GRN, to compare with the
		 * bill line. The lines no bill line has filled come first - a line
		 * of the bill that found nothing is nearly always one of those - and
		 * among them the ones whose MRP is the bill's.
		 */
		var free = {};
		$.each(plan.untouched || [], function (_, u) {
			free[u.detail_id] = true;
		});
		function sameMrp(g) {
			return l.mrp > 0 && g.mrp > 0 && Math.abs(g.mrp - l.mrp) < 0.005;
		}
		function option(g) {
			return '<option value="' + g.detail_id + '">' + esc(g.item)
				+ (g.mrp > 0 ? ' · MRP ' + money(g.mrp) : '') + ' · received ' + qty(g.received) + (g.rate > 0 ? ' · rate ' + money(g.rate) : '')
				+ ' · ' + esc(g.barcode) + (sameMrp(g) ? ' — same MRP as the bill' : '') + '</option>';
		}
		function group(label, lines) {
			lines = $.grep(lines, sameMrp).concat($.grep(lines, sameMrp, true));
			return lines.length ? '<optgroup label="' + label + '">' + $.map(lines, option).join('') + '</optgroup>' : '';
		}
		var others = $.grep(plan.grid, function (g) {
			return g.detail_id !== current;
		});
		return '<select class="ai-grn-pick" data-n="' + l.n + '" title="Saved as this vendor\'s name for the item, for this bill and the next">'
			+ '<option value="">' + (current ? 'Not this item? Choose the line…' : 'It is this line of the GRN…') + '</option>'
			+ group('Not on the bill yet', $.grep(others, function (g) { return free[g.detail_id]; }))
			+ group('Already filled from another bill line', $.grep(others, function (g) { return !free[g.detail_id]; }))
			+ '</select>';
	}
	/** The item form's address with what the bill line says of the item, for the form to start from. */
	function newItemUrl(plan, l) {
		var from = $.extend({}, l.new_item || {});
		if (plan.vendor_id) {
			from.vendor_id = plan.vendor_id;
		}
		var query = $.param({bill: from});
		return cfg.itemCreateUrl + (query ? (cfg.itemCreateUrl.indexOf('?') === -1 ? '?' : '&') + query : '');
	}
	function billCells(l) {
		return '<td>' + l.n + (l.also && l.also.length ? ', ' + l.also.join(', ') : '') + '</td><td>' + esc(l.description) + '</td>'
			+ '<td class="ai-nowrap">' + qty(l.qty) + ' ' + esc(l.unit) + (l.free_qty ? ' + ' + qty(l.free_qty) + ' free' : '') + '</td>'
			+ '<td>' + money(positive(l.rate)) + '</td><td>' + money(positive(l.mrp)) + '</td><td>' + discount(l) + '</td><td>' + money(l.amount) + '</td>';
	}
	var billHead = '<th>#</th><th>On the bill</th><th>Qty</th><th>Rate</th><th>MRP</th><th>Disc</th><th>Amount</th>';

	function section(title, note, head, rows, open) {
		if (!rows.length) {
			return '';
		}
		return '<details class="ai-grn-section"' + (open ? ' open' : '') + '><summary>' + esc(title) + ' <span class="ai-count">' + rows.length + '</span></summary>'
			+ (note ? '<p class="ai-sub">' + note + '</p>' : '')
			+ '<div class="ai-scroll"><table class="table table-bordered table-condensed ai-table"><thead><tr>' + head + '</tr></thead><tbody>'
			+ rows.join('') + '</tbody></table></div></details>';
	}

	function render(plan, stats) {
		var b = plan.bill;
		var html = '<div class="box box-info ai-grn-box"><div class="box-body">';

		html += '<div class="ai-bill-head">'
			+ '<div><span>File</span>' + esc(plan.file) + '</div>'
			+ '<div><span>Vendor on bill</span>' + esc(b.vendor_name) + '</div>'
			+ '<div><span>Bill no. / date</span>' + esc(b.bill_no) + (b.bill_date || b.bill_date_printed ? ' / ' + esc(b.bill_date || b.bill_date_printed) : '') + '</div>'
			+ '<div><span>Bill total / GST</span>' + money(b.bill_total) + (b.tax_total !== null ? ' / ' + money(b.tax_total) : '') + '</div>'
			+ '</div>';

		// A grid line can hold two bill lines (one item under two of the vendor's names).
		var filled = 0;
		$.each(plan.fills, function (_, f) {
			filled += $.inArray(f, stats.absent) === -1 ? (f.covers || 1) : 0;
		});
		html += '<div class="ai-note"><i class="fa fa-magic"></i> <b>' + filled + ' of ' + plan.line_count + ' bill lines</b> are in the grid'
			+ (stats.cells ? ' - ' + stats.cells + ' value' + (stats.cells === 1 ? '' : 's') + ' changed, shown in blue (a changed MRP in yellow).'
				: ' - the grid already held the bill\'s values, nothing was changed.')
			+ (stats.notOnBill ? ' <b>' + stats.notOnBill + ' line' + (stats.notOnBill === 1 ? '' : 's') + ' of this GRN ' + (stats.notOnBill === 1 ? 'is' : 'are')
				+ ' not on the bill</b>: marked in red in the grid' + (stats.zeroed ? ', set to 0.' : '.') : '')
			+ ' <b>Nothing is saved yet.</b> Check the grid against the bill, then press Update.</div>';

		if (plan.retry) {
			html += '<div class="ai-note"><i class="fa fa-refresh"></i> ' + esc(plan.retry) + '</div>';
		}
		$.each(plan.flags, function (_, f) {
			html += '<div class="ai-warn">' + esc(f) + '</div>';
		});

		// The grid's own Bill Amount against the bill's total.
		var grid = num($('#bill_amount').val());
		if (b.bill_total !== null) {
			var gap = Math.abs(grid - b.bill_total);
			if (gap <= Math.max(1, 0.01 * b.bill_total)) {
				html += '<div class="ai-note ai-ok"><i class="fa fa-check"></i> The grid\'s Bill Amount, ' + money(grid) + ', agrees with the bill total, ' + money(b.bill_total) + '.</div>';
			} else {
				html += '<div class="ai-warn">The grid\'s Bill Amount is ' + money(grid) + ' and the bill total is ' + money(b.bill_total) + ' - ' + money(gap) + ' apart.'
					+ (plan.missing.length || plan.unmatched.length ? ' Some bill lines are not in the grid yet (below).' : '')
					+ (plan.untouched.length ? ' Some grid lines are not on the bill (below).' : '') + '</div>';
			}
		}
		if (stats.amountGaps.length) {
			html += '<div class="ai-warn">' + stats.amountGaps.length + ' line' + (stats.amountGaps.length === 1 ? ' does' : 's do')
				+ ' not come to the amount the bill shows (Amt cell in red): '
				+ $.map(stats.amountGaps, function (g) {
					return '<a href="#" class="ai-grn-goto" data-id="' + g.f.detail_id + '">' + esc(g.f.item) + '</a> - bill ' + money(g.f.amount)
						+ ', grid ' + money(g.taxable) + ' before tax, ' + money(g.total) + ' with tax';
				}).join('; ') + '. Check the qty, rate, discount or a rate printed with tax.</div>';
		}

		html += section('Filled into the grid', 'Click a line to go to it in the grid.',
			billHead + '<th>Typed into the grid</th><th>Line of this GRN</th><th>Checks</th>',
			$.map(plan.fills, function (f) {
				return '<tr class="ai-grn-goto" data-id="' + f.detail_id + '">' + billCells(f)
					+ '<td class="ai-nowrap">' + (f.fill_qty === null && f.fill_rate === null ? '<em>not filled in</em>' : qty(f.fill_qty) + ' at ' + money(f.fill_rate))
					+ (f.basis ? '<div class="ai-alt ai-grn-basis">' + esc(f.basis) + '</div>' : '') + '</td>'
					+ '<td>' + esc(f.item) + '<div class="ai-alt">' + esc(f.barcode) + ' &middot; by ' + esc(f.how) + '</div>'
					+ (f.by_place && plan.names_kept ? '<button type="button" class="btn btn-default btn-xs ai-grn-confirm" data-n="' + f.n + '" data-id="' + f.detail_id
						+ '" title="Paired by its place on the bill only. Confirm to save it as this vendor\'s name for the item">It is this item</button> ' : '')
					+ pick(plan, f, f.detail_id) + '</td>'
					+ '<td>' + ($.inArray(f, stats.absent) === -1 ? '' : '<span class="ai-flag danger">This line is not in the grid any more - reload the page and fill again</span> ')
					+ flags(f.flags) + '</td></tr>';
			}), stats.absent.length > 0);

		html += section('On the bill, not on this GRN',
			'These items are in the item master but this GRN has no line for them. Press Update first, so what was filled is kept; then use '
			+ '<b>Put in Add Item</b>, check the line and press Add Item.',
			billHead + '<th>Item in DASPOS</th><th>Checks</th><th></th><th>Or it is a line of this GRN</th>',
			$.map(plan.missing, function (l, i) {
				return '<tr>' + billCells(l)
					+ '<td>' + esc(l.item) + '<div class="ai-alt">' + esc(l.barcode) + ' &middot; by ' + esc(l.how) + '</div></td>'
					+ '<td>' + flags(l.flags) + '</td>'
					+ '<td><button type="button" class="btn btn-default btn-xs ai-grn-add" data-i="' + i + '">Put in Add Item</button></td>'
					+ '<td>' + pick(plan, l, 0) + '</td></tr>';
			}), true);

		html += section('On the bill, not found in the item master',
			'If the item is on this GRN under its DASPOS name, choose its line. If it is one of this vendor\'s items shown beside it, press This is the item. '
			+ 'Either is saved as this vendor\'s name for it and the grid is filled again. If DASPOS does not have the item, Create new item opens the item form in a new tab '
			+ 'with the bill\'s name, MRP, rate, HSN code and this vendor filled in: correct the name, complete the form and save it, then come back and press Fill again.',
			billHead + '<th>Closest of this vendor\'s items</th><th>It is a line of this GRN</th>',
			$.map(plan.unmatched, function (l) {
				return '<tr>' + billCells(l) + '<td>' + ($.map(l.alternatives, function (a, k) {
					return '<div class="ai-alt">' + esc(a.title) + (a.mrp > 0 ? ' · MRP ' + money(a.mrp) : '') + ' · ' + esc(a.barcode)
						+ (a.mrp > 0 && l.mrp > 0 && Math.abs(a.mrp - l.mrp) < 0.005 ? ' — same MRP' : '')
						+ (plan.names_kept ? ' <button type="button" class="btn btn-default btn-xs ai-grn-alt" data-n="' + l.n + '" data-k="' + k + '">This is the item</button>' : '')
						+ '</div>';
				}).join('') || '<span class="ai-alt">None of this vendor\'s items is close</span>')
					+ (cfg.itemCreateUrl ? '<div><a class="btn btn-default btn-xs ai-grn-new" href="' + esc(newItemUrl(plan, l)) + '" target="_blank" rel="noopener" '
						+ 'title="Opens the item form in a new tab with the name, MRP, purchase price, HSN code and vendor from this bill line filled in. Check them, save, then come back and press Fill again"><i class="fa fa-plus"></i> Create new item</a></div>' : '')
					+ '</td><td>' + pick(plan, l, 0) + '</td></tr>';
			}), true);

		html += section('On this GRN, not on the bill',
			plan.bill.reading_adds_up
				? 'Marked in red in the grid, where they stand, with their App Qty set to 0. Click a line here to go to it. If one of them did arrive, type its quantity back in.'
				: 'Marked in red in the grid, where they stand. Click a line here to go to it. <b>Their App Qty was not set to 0</b>, because the lines read from the bill do not add up to its total, so a line may have been missed. Set it yourself for those that did not arrive.',
			'<th>Item</th><th>Bar Code</th><th>Ordered</th><th>App Qty was</th>',
			$.map(plan.untouched, function (r) {
				return '<tr class="ai-grn-goto" data-id="' + r.detail_id + '"><td>' + esc(r.item) + '</td><td>' + esc(r.barcode) + '</td><td>'
					+ qty(r.req_qty) + '</td><td>' + qty(r.approved_qty) + '</td></tr>';
			}), true);

		html += '<p class="ai-grn-actions">'
			+ '<a class="btn btn-default btn-sm" href="' + esc(cfg.csvUrl) + '"><i class="fa fa-download"></i> The reading as CSV</a> '
			+ (stats.cells ? '<button type="button" class="btn btn-default btn-sm ai-grn-undo"><i class="fa fa-undo"></i> Undo the fill</button> ' : '')
			+ '<span class="ai-sub">The reading can be wrong where the print is unclear - the paper bill decides.'
			+ (plan.names_kept ? ' When you press Update, the names on this bill are saved as this vendor\'s names for the items they filled - '
				+ '<a href="' + esc(cfg.namesUrl) + '?vendor=' + plan.vendor_id + '" target="_blank">see this vendor\'s names</a>.' : '') + '</span></p>';
		html += '</div></div>';

		$result.html(html).show();
		$result.data('plan', plan);
	}

	// Go to a grid line and flash it.
	$result.on('click', '.ai-grn-goto', function (e) {
		if ($(e.target).closest('button, select, a').length && !$(e.target).closest('a.ai-grn-goto').length) {
			return;
		}
		e.preventDefault();
		var $cell = $('#approve_input_qty' + $(this).data('id'));
		if (!$cell.length) {
			return;
		}
		var $row = $cell.closest('tr');
		$('html, body').animate({scrollTop: Math.max(0, $row.offset().top - 140)}, 200);
		$row.addClass('ai-grn-flash');
		setTimeout(function () { $row.removeClass('ai-grn-flash'); }, 2500);
	});

	// Nothing was saved, so reloading is the undo - but it also drops anything typed by hand since the last Update.
	$result.on('click', '.ai-grn-undo', function () {
		if (window.confirm('Reload the page and drop everything not yet saved with Update?')) {
			window.location.reload();
		}
	});

	/*
	 * A bill line with no line on the GRN: put its barcode into the Add Item
	 * form. The screen then does what it does when a barcode is scanned -
	 * checks the item is active and the vendor's, and fills the tax, MRP and
	 * rate from the item master. When that has answered, the bill's qty, MRP,
	 * rate and discount are typed over it through the form's own handlers.
	 * The storekeeper presses Add Item.
	 */
	$result.on('click', '.ai-grn-add', function () {
		var plan = $result.data('plan');
		var l = plan && plan.missing[$(this).data('i')];
		if (!l) {
			return;
		}
		if ($('#grid_changed').val() !== '0') {
			window.alert('Press Update first, so the values filled into the grid are saved. Then use "Fill again" and add this line.');
			return;
		}
		// Only the answer to this barcode: a lookup that fails, or a line
		// asked for earlier, must not type into a later scan.
		$(document).off('.aiGrnAdd').on('ajaxComplete.aiGrnAdd', function (event, xhr, settings) {
			if (!settings || String(settings.url).indexOf('ajaxPBillTax') === -1) {
				return;
			}
			$(document).off('.aiGrnAdd');
			var data = xhr.responseJSON;
			if (!data || data.msg !== 'success') {
				return; // the screen has said why, and reloads
			}
			var fields = [['#PurchaseBillDetail_approved_qty', positive(l.fill_qty), 3], ['#PurchaseBillDetail_mrp', positive(l.fill_mrp), 2],
				['#PurchaseBillDetail_price', positive(l.fill_rate), 2], ['#PurchaseBillDetail_discount', l.fill_discount, 2],
				['#PurchaseBillDetail_discount_amt', positive(l.fill_discount_amt), 2]];
			$.each(fields, function (_, x) {
				if (x[1] !== null) {
					$(x[0]).val(Number(x[1]).toFixed(x[2])).addClass('ai-filled').trigger('change');
				}
			});
		});
		var $barcode = $('#PurchaseBillDetail_bar_code');
		$('html, body').animate({scrollTop: Math.max(0, $barcode.offset().top - 160)}, 200);
		$barcode.val(l.barcode).trigger('change');
	});
})(window.jQuery);
