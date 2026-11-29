(function () {
	'use strict';

	function formatNumber(value) {
		var number = Number(value);
		if (!Number.isFinite(number)) return '۰';
		try {
			return new Intl.NumberFormat('fa-IR').format(number);
		} catch (e) {
			return String(number);
		}
	}

	function setProgressBar(bar, value) {
		var bounded = Math.max(0, Math.min(100, value));
		bar.setAttribute('aria-valuenow', String(Math.round(bounded)));
		bar.firstElementChild.style.width = bounded + '%';
	}

	function showError(root, message) {
		root.querySelector('[data-metrics]').hidden = true;
		root.querySelector('[data-status]').textContent = message;
	}

	function init(root) {
		var status = root.querySelector('[data-status]');
		var metrics = root.querySelector('[data-metrics]');
		var url;

		try {
			url = new URL(root.dataset.api, window.location.href);
			url.searchParams.set('student_id', root.dataset.studentId);
		} catch (e) {
			showError(root, 'نشانی دریافت شاخص‌ها معتبر نیست.');
			return;
		}

		fetch(url.toString(), {
			method: 'GET',
			credentials: 'same-origin',
			headers: {
				'X-WP-Nonce': root.dataset.nonce,
				'Accept': 'application/json'
			}
		})
			.then(function (response) {
				return response.json().catch(function () { return null; }).then(function (body) {
					return { ok: response.ok, status: response.status, body: body };
				});
			})
			.then(function (result) {
				var body = result.body;
				if (!result.ok || !body || !body.ok || !body.data) {
					showError(root, body && body.message ? body.message : 'دریافت شاخص‌ها ناموفق بود.');
					return;
				}

				var data = body.data;
				var days = Math.max(0, Number(data.reflection_days) || 0);
				var streak = Math.max(0, Number(data.streak) || 0);
				var ratio = Math.max(0, Math.min(1, Number(data.pledge_kept_ratio) || 0));
				var daysBar = root.querySelector('[data-days-bar]');
				var ratioBar = root.querySelector('[data-ratio-bar]');
		var chartsWrap = root.querySelector('[data-charts]');
		var daysChartCanvas = root.querySelector('[data-days-chart]');
		var ratioChartCanvas = root.querySelector('[data-ratio-chart]');
		var daysChart = null;
		var ratioChart = null;

				root.querySelector('[data-days]').textContent = formatNumber(days);
				root.querySelector('[data-streak]').textContent = formatNumber(streak);
				root.querySelector('[data-ratio]').textContent = formatNumber(Math.round(ratio * 100)) + '٪';
				root.querySelector('[data-days-caption]').textContent = days > 100
					? 'بیش از ۱۰۰ روز مرور ثبت شده است.'
					: 'نمایش نوار تا ۱۰۰ روز.';
				setProgressBar(daysBar, days);
				setProgressBar(ratioBar, ratio * 100);
			if (chartsWrap) chartsWrap.hidden = false;
			if (window.Chart && daysChartCanvas && ratioChartCanvas) {
				if (daysChart) daysChart.destroy();
				daysChart = new Chart(daysChartCanvas, {
					type: 'bar',
					data: {
						labels: ['روزهای مرور', 'استریک'],
						datasets: [{
							data: [days, streak],
							backgroundColor: ['#2f7d4a', '#e86a4a'],
							borderRadius: 8
						}]
					},
					options: {
						responsive: true,
						plugins: { legend: { display: false } },
						scales: { y: { beginAtZero: true } }
					}
				});
				if (ratioChart) ratioChart.destroy();
				ratioChart = new Chart(ratioChartCanvas, {
					type: 'doughnut',
					data: {
						labels: ['پایبندی', 'باقی'],
						datasets: [{
							data: [Math.round(ratio * 100), Math.max(0, 100 - Math.round(ratio * 100))],
							backgroundColor: ['#e86a4a', '#e8efe9'],
							borderWidth: 0
						}]
					},
					options: {
						responsive: true,
						cutout: '65%',
						plugins: { legend: { position: 'bottom' } }
					}
				});
			}

				metrics.hidden = false;
				status.textContent = '';
			})
			.catch(function () {
				showError(root, 'ارتباط با سرور برقرار نشد.');
			});
	}

	function boot() {
		document.querySelectorAll('.stp-parent-panel[data-api]').forEach(function (root) {
			if (!root.__stpParentPanel) {
				root.__stpParentPanel = true;
				init(root);
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
