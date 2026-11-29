(function () {
	'use strict';

	function boot() {
		document.querySelectorAll('.stp-coach-panel[data-students-api]').forEach(function (root) {
			if (root.__stpCoachPanel) return;
			root.__stpCoachPanel = true;
			init(root);
		});
	}

	function init(root) {
		var studentsApi = root.getAttribute('data-students-api');
		var habitsApi = root.getAttribute('data-habits-api');
		var nonce = root.getAttribute('data-nonce');
		var status = root.querySelector('[data-status]');
		var list = root.querySelector('[data-student-list]');
		var detail = root.querySelector('[data-detail]');
		var detailStatus = root.querySelector('[data-detail-status]');
		var nameEl = root.querySelector('[data-student-name]');
		var metrics = root.querySelector('[data-metrics]');
		var daysEl = root.querySelector('[data-days]');
		var streakEl = root.querySelector('[data-streak]');
		var ratioEl = root.querySelector('[data-ratio]');
		var daysBar = root.querySelector('[data-days-bar]');
		var ratioBar = root.querySelector('[data-ratio-bar]');
		var daysCaption = root.querySelector('[data-days-caption]');
		var chartsWrap = root.querySelector('[data-charts]');
		var daysChartCanvas = root.querySelector('[data-days-chart]');
		var ratioChartCanvas = root.querySelector('[data-ratio-chart]');
		var daysChart = null;
		var ratioChart = null;

		var activeBtn = null;

		function setStatus(msg) {
			if (status) status.textContent = msg;
		}

		function setDetailStatus(msg) {
			if (detailStatus) detailStatus.textContent = msg;
		}

		function fetchJson(url) {
			return fetch(url, {
				method: 'GET',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': nonce, 'Accept': 'application/json' }
			}).then(function (res) {
				return res.json().catch(function () { return null; }).then(function (body) {
					return { http_status: res.status, body: body };
				});
			});
		}

		function renderMetrics(data) {
			var days = Number(data.reflection_days || 0);
			var streak = Number(data.streak || 0);
			var ratio = Number(data.pledge_kept_ratio || 0);
			if (daysEl) daysEl.textContent = days.toLocaleString('fa-IR');
			if (streakEl) streakEl.textContent = streak.toLocaleString('fa-IR');
			if (ratioEl) ratioEl.textContent = Math.round(ratio * 100).toLocaleString('fa-IR') + '٪';
			if (daysBar) {
				var pct = Math.min(100, days);
				daysBar.setAttribute('aria-valuenow', String(pct));
				var span = daysBar.querySelector('span');
				if (span) span.style.width = pct + '%';
			}
			if (ratioBar) {
				var rpct = Math.round(ratio * 100);
				ratioBar.setAttribute('aria-valuenow', String(rpct));
				var rspan = ratioBar.querySelector('span');
				if (rspan) rspan.style.width = rpct + '%';
			}
			if (daysCaption) daysCaption.textContent = 'نوار تا ۱۰۰ روز نمایش داده می‌شود.';
		}

		function loadHabits(studentId, studentName) {
			if (nameEl) nameEl.textContent = studentName || ('دانش‌آموز #' + studentId);
			if (detail) detail.hidden = false;
			if (metrics) metrics.hidden = true;
			setDetailStatus('در حال دریافت…');
			var url = new URL(habitsApi, window.location.href);
			url.searchParams.set('student_id', String(studentId));
			fetchJson(url.toString()).then(function (result) {
				var body = result.body;
				if (result.http_status < 200 || result.http_status >= 300 || !body || body.ok !== true) {
					setDetailStatus('خطا در دریافت شاخص‌ها.');
					return;
				}
				var data = (body.data && body.data) || {};
				renderMetrics(data);
			if (chartsWrap) chartsWrap.hidden = false;
			if (window.Chart && daysChartCanvas && ratioChartCanvas) {
				var dDays = Number(data.reflection_days || 0);
				var dStreak = Number(data.streak || 0);
				var dRatio = Number(data.pledge_kept_ratio || 0);
				if (daysChart) daysChart.destroy();
				daysChart = new Chart(daysChartCanvas, {
					type: 'bar',
					data: {
						labels: ['روزهای مرور', 'استریک'],
						datasets: [{
							data: [dDays, dStreak],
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
							data: [Math.round(dRatio * 100), Math.max(0, 100 - Math.round(dRatio * 100))],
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

				if (metrics) metrics.hidden = false;
				setDetailStatus('');
			}).catch(function () {
				setDetailStatus('درخواست ناموفق بود.');
			});
		}

		setStatus('در حال دریافت فهرست…');
		fetchJson(studentsApi).then(function (result) {
			var body = result.body;
			if (result.http_status < 200 || result.http_status >= 300 || !body || body.ok !== true) {
				setStatus('خطا در دریافت فهرست دانش‌آموزان.');
				return;
			}
			var students = (body.data && body.data.students) ? body.data.students : [];
			if (!students.length) {
				setStatus('هنوز دانش‌آموزی به شما متصل نیست.');
				return;
			}
			setStatus('');
			students.forEach(function (s) {
				var li = document.createElement('li');
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'stp-coach-panel__student-btn';
				btn.textContent = s.name || ('دانش‌آموز #' + s.id);
				btn.addEventListener('click', function () {
					if (activeBtn) activeBtn.classList.remove('is-active');
					btn.classList.add('is-active');
					activeBtn = btn;
					loadHabits(s.id, s.name);
				});
				li.appendChild(btn);
				if (list) list.appendChild(li);
			});
		}).catch(function () {
			setStatus('درخواست ناموفق بود.');
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
