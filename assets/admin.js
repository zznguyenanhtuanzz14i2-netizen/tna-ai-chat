/* Tuấn Nguyễn AI Chat – admin */
jQuery(function ($) {
	if ($.fn.wpColorPicker) $('.tnac-color').wpColorPicker();

	// Chọn ảnh đại diện.
	$(document).on('click', '.tnac-pick-image', function (e) {
		e.preventDefault();
		var target = $('#' + $(this).data('target'));
		var frame = wp.media({ title: 'Chọn ảnh đại diện', library: { type: 'image' }, multiple: false });
		frame.on('select', function () { target.val(frame.state().get('selection').first().toJSON().url); });
		frame.open();
	});

	// Chọn nhiều file để dạy AI.
	var files = {};
	function render() {
		var list = $('#tnac-file-list').empty();
		$.each(files, function (id, f) {
			list.append($('<li>').text(f.title + ' (' + (f.subtype || f.type) + ')').append(
				$('<a href="#" class="tnac-x">×</a>').on('click', function (ev) { ev.preventDefault(); delete files[id]; render(); })
			));
		});
		$('#tnac-files').val(Object.keys(files).join(','));
	}
	$('#tnac-pick-files').on('click', function (e) {
		e.preventDefault();
		var frame = wp.media({ title: 'Chọn ảnh / PDF để AI học', multiple: true, library: { type: ['image', 'application/pdf', 'text'] } });
		frame.on('select', function () {
			frame.state().get('selection').each(function (a) { var j = a.toJSON(); files[j.id] = j; });
			render();
		});
		frame.open();
	});

	// Báo đang xử lý khi học (có thể mất 30–90 giây / file).
	$('.tnac-teach form').on('submit', function () {
		$(this).find('.button-primary').prop('disabled', true).text('AI đang đọc… vui lòng đợi');
	});

	// Khách đang online hay đã rời web: hỏi lại mỗi 15 giây khi đang mở trang.
	var pres = $('.tnac-pres');
	if (pres.length && window.TNACA) setInterval(function () {
		if (document.hidden) return;
		$.post(ajaxurl, { action: 'tnac_presence', _ajax_nonce: TNACA.nonce, ids: pres.map(function () { return $(this).data('id'); }).get().join(',') }, function (r) {
			if (!r || !r.success) return;
			pres.each(function () {
				var p = r.data[$(this).data('id')];
				if (p) $(this).toggleClass('on', p.online).text(p.text);
			});
		});
	}, 15000);
});
