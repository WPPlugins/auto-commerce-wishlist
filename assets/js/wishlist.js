(function ($) {
	'use strict';
	var config = AutoCommerceWishlist, strings = config.strings, ids = [], nonce = '', busy = false, ready = false;
	var pendingRefresh = null;
	var button = '.auto-commerce-wishlist-btn', view = '.auto-commerce-wishlist-view';
	var controls = button + ', .auto-commerce-wishlist-remove, .auto-commerce-wishlist-move-one, .auto-commerce-wishlist-move-all';

	function announce(message, error) {
		var $status = $('.auto-commerce-wishlist-status');
		if (!$status.length) {
			$status = $('<div class="auto-commerce-wishlist-status" role="status" aria-live="polite"></div>').appendTo('body');
		}
		$status.toggleClass('acw-error', !!error).text(message).addClass('acw-visible');
		clearTimeout(announce.timer);
		announce.timer = setTimeout(function () { $status.removeClass('acw-visible'); }, 4500);
	}

	function sync() {
		$(button).each(function () {
			var $btn = $(this), saved = ids.indexOf(Number($btn.attr('data-product-id'))) !== -1;
			$btn.toggleClass('auto-commerce-wishlist-active', saved)
				.attr('aria-pressed', String(saved)).attr('aria-label', saved ? strings.remove : strings.add);
			$btn.find('.auto-commerce-wishlist-label').text(saved ? strings.saved : strings.add);
		});
		$('.auto-commerce-wishlist-menu-badge').text(ids.length);
	}

	function request(action, data) {
		return $.ajax({
			url: config.ajaxUrl, method: 'POST', dataType: 'json', cache: false,
			data: $.extend({ action: 'auto_commerce_wishlist_' + action, nonce: nonce, view: $(view).length ? 1 : 0 }, data)
		});
	}

	function apply(data) {
		ids = data.ids || [];
		nonce = data.nonce || nonce;
		ready = true;
		if (typeof data.html === 'string') {
			$(view).html(data.html).attr('aria-busy', 'false');
		}
		sync();
	}

	function refresh() {
		if (pendingRefresh) { return pendingRefresh; }
		pendingRefresh = request('state').done(function (res) {
			if (res.success) { apply(res.data); } else { announce(strings.error, true); }
		}).fail(function () {
			$(view).attr('aria-busy', 'false').text(strings.error);
			announce(strings.error, true);
		}).always(function () { pendingRefresh = null; });
		return pendingRefresh;
	}

	function mutate(action, data, $btn) {
		if (busy) { return; }
		busy = true;
		$(controls).prop('disabled', true);
		var run = function () {
			if (!ready) { busy = false; $(controls).prop('disabled', false); return; }
			request(action, data).done(function (res) {
				if (!res.success) {
					announce((res.data && res.data.message) || strings.error, true);
					return;
				}
				apply(res.data);
				if (action === 'toggle') {
					announce(res.data.action === 'added' ? strings.added : strings.removed);
				} else {
					announce(res.data.message, !res.data.added);
					if (res.data.added) {
						$(document.body).trigger('wc_fragment_refresh');
						window.location.href = res.data.cart_url;
					}
				}
			}).fail(function () {
				announce(strings.error, true);
				refresh();
			}).always(function () {
				busy = false;
				$(controls).prop('disabled', false);
			});
		};
		if (!ready) { refresh().always(run); } else { run(); }
	}

	$(document).on('click', button + ', .auto-commerce-wishlist-remove', function (e) {
		e.preventDefault();
		if (busy) { return; }
		var $btn = $(this), id = Number($btn.attr('data-product-id'));
		if (!ready && !$btn.hasClass('auto-commerce-wishlist-remove')) {
			// Wait for the fresh account state before choosing an operation.
			busy = true;
			$(controls).prop('disabled', true);
			refresh().always(function () { busy = false; $(controls).prop('disabled', false); if (ready) { $btn.trigger('click'); } });
			return;
		}
		mutate('toggle', { product_id: id, operation: $btn.hasClass('auto-commerce-wishlist-remove') || ids.indexOf(id) !== -1 ? 'remove' : 'add' }, $btn);
	});
	$(document).on('click', '.auto-commerce-wishlist-move-all, .auto-commerce-wishlist-move-one', function (e) {
		e.preventDefault();
		var $btn = $(this);
		mutate($btn.hasClass('auto-commerce-wishlist-move-one') ? 'move_one' : 'move_all', { product_id: Number($btn.attr('data-product-id')) || 0 }, $btn);
	});

	$(document).on('found_variation reset_data hide_variation', 'form.variations_form', function (event, variation) {
		var $form = $(this), id = Number($form.data('product_id'));
		var $buttons = $form.closest('.product').find(button + '[data-variation-aware="1"]').filter(function () {
			return Number($(this).attr('data-parent-id')) === id;
		});
		$buttons.attr('data-product-id', event.type === 'found_variation' && variation && variation.variation_id ? variation.variation_id : id);
		sync();
	});

	$(document).on('input', '.auto-commerce-wishlist-search', function () {
		var term = $(this).val().toLowerCase();
		$(this).closest(view).find('.auto-commerce-wishlist-item').each(function () {
			$(this).toggle($(this).text().toLowerCase().indexOf(term) !== -1);
		});
	});

	$(document).on('click', '.auto-commerce-wishlist-share-copy', function (e) {
		e.preventDefault();
		var url = $(this).attr('data-url');
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(url).then(function () { announce(strings.copied); }, function () { window.prompt(strings.copy, url); });
		} else { window.prompt(strings.copy, url); }
	});

	$(function () {
		if ($(button + ', ' + view + ', .auto-commerce-wishlist-menu-badge').length) { refresh(); }
		$('form.variations_form').each(function () {
			var $form = $(this), id = Number($form.find('input.variation_id').val());
			if (id) { $form.find(button + '[data-variation-aware="1"]').attr('data-product-id', id); }
		});
		// Product grids inserted by AJAX or blocks receive the current saved state.
		if (window.MutationObserver) {
			var observer = new MutationObserver(function (records) {
				var found = records.some(function (record) {
					return Array.prototype.some.call(record.addedNodes, function (node) {
						return node.nodeType === 1 && ($(node).is(button) || $(node).find(button).length);
					});
				});
				if (found) { if (ready) { sync(); } else if (!busy) { refresh(); } }
			});
			observer.observe(document.body, { childList: true, subtree: true });
		}
	});
})(jQuery);
