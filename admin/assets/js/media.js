(function ($) {
	'use strict';

	if (typeof PixCompressMedia === 'undefined' || !$) {
		return;
	}

	function post(action, data) {
		data = data || {};
		data.action = action;
		data.nonce = PixCompressMedia.nonce;
		return $.post(PixCompressMedia.ajax, data);
	}

	function setBusy($cell, busy) {
		$cell.find('button').prop('disabled', !!busy);
		if (busy) {
			$cell.find('.pixcompress-media-actions').append(
				'<span class="pixcompress-media-wait"> ' + PixCompressMedia.i18n.working + '</span>'
			);
		} else {
			$cell.find('.pixcompress-media-wait').remove();
		}
	}

	function paint($cell, html) {
		var $wrap = $('<div/>').html(html).find('.pixcompress-media-cell').first();
		if ($wrap.length) {
			$cell.replaceWith($wrap);
			bindDiff($wrap.find('.pixcompress-diff'));
			mountPreview();
		}
	}

	function setDiff($diff, pct) {
		pct = Math.max(0, Math.min(100, pct));
		$diff.find('.pixcompress-diff-before-clip').css('width', pct + '%');
		$diff.find('.pixcompress-diff-bar, .pixcompress-diff-knob').css('left', pct + '%');
		$diff.find('.pixcompress-diff-range').val(pct);
	}

	function syncDiffSize($diff) {
		var $after = $diff.find('.pixcompress-diff-after');
		var $before = $diff.find('.pixcompress-diff-before');
		if (!$after.length || !$before.length) {
			return;
		}
		var w = $after[0].clientWidth || $after.width();
		var h = $after[0].clientHeight || $after.height();
		if (!w || !h) {
			return;
		}
		$before.css({
			width: w + 'px',
			height: h + 'px'
		});
	}

	function bindDiff($diff) {
		if (!$diff.length || $diff.data('pixcompressBound')) {
			return;
		}
		$diff.data('pixcompressBound', true);

		var $range = $diff.find('.pixcompress-diff-range');
		$range.on('input change', function () {
			setDiff($diff, parseFloat(this.value));
		});

		$diff.find('.pixcompress-diff-after, .pixcompress-diff-before').on('load', function () {
			syncDiffSize($diff);
		});
		syncDiffSize($diff);
		setDiff($diff, 50);
	}

	function mountPreview() {
		var $modal = $('.media-modal:visible, .media-modal').last();
		var $cell = $modal.find('.pixcompress-media-cell .pixcompress-diff').last();
		if (!$cell.length) {
			$cell = $('.media-frame:visible .pixcompress-media-cell .pixcompress-diff').last();
		}
		if (!$cell.length) {
			return;
		}

		var $host = $modal.find('.thumbnail, .details-image, .attachment-media-view .thumbnail').first();
		if (!$host.length) {
			$host = $('.wp_attachment_image, #attachment-media-view').first();
		}
		if (!$host.length) {
			bindDiff($cell);
			return;
		}

		$host.addClass('has-pixcompress-diff');
		if (!$host.find('.pixcompress-diff').length) {
			$host.find('.pixcompress-diff-clone').remove();
			var $clone = $cell.clone(true, true).addClass('pixcompress-diff-clone');
			$host.prepend($clone);
			bindDiff($clone);
		} else {
			bindDiff($host.find('.pixcompress-diff').first());
		}
		bindDiff($cell);
	}

	$(document).on('click', '.pixcompress-media-optimize', function (event) {
		event.preventDefault();
		var $btn = $(this);
		var $cell = $btn.closest('.pixcompress-media-cell');
		var id = $cell.data('id');
		if (!id) {
			return;
		}
		setBusy($cell, true);
		post('pixcompress_optimize_one', {
			id: id,
			force: $btn.data('force') ? 1 : 0
		}).done(function (json) {
			if (json && json.success && json.data && json.data.html) {
				$('.has-pixcompress-diff').removeClass('has-pixcompress-diff').find('.pixcompress-diff-clone').remove();
				paint($cell, json.data.html);
				return;
			}
			if (json && json.success) {
				window.location.reload();
				return;
			}
			if (json && json.data && json.data.upgrade) {
				window.alert(json.data.message || PixCompressMedia.i18n.limitReached || PixCompressMedia.i18n.error);
				if (json.data.buy_url || PixCompressMedia.buyUrl) {
					window.open(json.data.buy_url || PixCompressMedia.buyUrl, '_blank', 'noopener');
				}
				setBusy($cell, false);
				return;
			}
			window.alert((json && json.data && json.data.message) || PixCompressMedia.i18n.error);
			setBusy($cell, false);
		}).fail(function () {
			window.alert(PixCompressMedia.i18n.error);
			setBusy($cell, false);
		});
	});

	$(document).on('click', '.pixcompress-media-restore', function (event) {
		event.preventDefault();
		if (!window.confirm(PixCompressMedia.i18n.restore)) {
			return;
		}
		var $cell = $(this).closest('.pixcompress-media-cell');
		var id = $cell.data('id');
		if (!id) {
			return;
		}
		setBusy($cell, true);
		post('pixcompress_restore_one', { id: id }).done(function (json) {
			if (json && json.success && json.data && json.data.html) {
				$('.has-pixcompress-diff').removeClass('has-pixcompress-diff').find('.pixcompress-diff-clone').remove();
				paint($cell, json.data.html);
				return;
			}
			if (json && json.success) {
				window.location.reload();
				return;
			}
			window.alert((json && json.data && json.data.message) || PixCompressMedia.i18n.error);
			setBusy($cell, false);
		}).fail(function () {
			window.alert(PixCompressMedia.i18n.error);
			setBusy($cell, false);
		});
	});

	$(window).on('resize', function () {
		$('.pixcompress-diff').each(function () {
			syncDiffSize($(this));
		});
	});

	$(document).on('click', '.attachment, .media-modal .left, .media-modal .right, .attachments-browser .attachment', function () {
		window.setTimeout(mountPreview, 280);
	});

	if (window.wp && wp.media && wp.media.view && wp.media.view.Modal) {
		var originalOpen = wp.media.view.Modal.prototype.open;
		wp.media.view.Modal.prototype.open = function () {
			var result = originalOpen.apply(this, arguments);
			window.setTimeout(mountPreview, 400);
			return result;
		};
	}

	$(function () {
		$('.pixcompress-diff').each(function () {
			bindDiff($(this));
		});
		window.setTimeout(mountPreview, 500);
	});
})(window.jQuery);
