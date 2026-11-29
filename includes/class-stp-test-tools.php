<?php
/**
 * Temporary administrator-only tools for testing STP APIs.
 */
defined( 'ABSPATH' ) || exit;

class STP_Test_Tools {
	public static function init(): void {
		add_shortcode( 'stp_habits_test', [ __CLASS__, 'render_habits_test' ] );
		add_shortcode( 'stp_coach_students_test', [ __CLASS__, 'render_coach_students_test' ] );
	}

	public static function render_habits_test(): string {
		$user = wp_get_current_user();
		if ( ! is_user_logged_in() || ! in_array( 'administrator', (array) $user->roles, true ) ) {
			return '';
		}

		$endpoint = rest_url( 'stp/v2/garden/habits' );
		$nonce    = wp_create_nonce( 'wp_rest' );
		$instance = wp_unique_id( 'stp-habits-test-' );

		ob_start();
		?>
		<div id="<?php echo esc_attr( $instance ); ?>" class="stp-habits-test" data-endpoint="<?php echo esc_url( $endpoint ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>">
			<form class="stp-habits-test__form">
				<label for="<?php echo esc_attr( $instance ); ?>-student-id">شناسه دانش‌آموز</label>
				<input id="<?php echo esc_attr( $instance ); ?>-student-id" name="student_id" type="number" min="1" step="1" required>
				<button type="submit">دریافت شاخص‌ها</button>
			</form>
			<pre class="stp-habits-test__output" aria-live="polite"></pre>
		</div>
		<script>
		(function () {
			var root = document.getElementById(<?php echo wp_json_encode( $instance ); ?>);
			if (!root) return;
			var form = root.querySelector('form');
			var input = form.elements.student_id;
			var button = form.querySelector('button');
			var output = root.querySelector('pre');

			form.addEventListener('submit', function (event) {
				event.preventDefault();
				var studentId = Number(input.value);
				if (!Number.isInteger(studentId) || studentId < 1) {
					output.textContent = 'شناسه دانش‌آموز معتبر نیست.';
					return;
				}

				var url = new URL(root.dataset.endpoint, window.location.href);
				url.searchParams.set('student_id', String(studentId));
				button.disabled = true;
				output.textContent = 'در حال دریافت…';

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
						return { http_status: response.status, body: body };
					});
				})
				.then(function (result) {
					output.textContent = JSON.stringify(result, null, 2);
				})
				.catch(function () {
					output.textContent = 'درخواست ناموفق بود؛ اتصال یا پاسخ سرور را بررسی کنید.';
				})
				.finally(function () {
					button.disabled = false;
				});
			});
		})();
		</script>
		<?php
		return (string) ob_get_clean();
	}
	public static function render_coach_students_test(): string {
		$user = wp_get_current_user();
		if ( ! is_user_logged_in() || ! in_array( 'administrator', (array) $user->roles, true ) ) {
			return '';
		}

		$endpoint = rest_url( 'stp/v2/garden/coach-students' );
		$nonce    = wp_create_nonce( 'wp_rest' );
		$instance = wp_unique_id( 'stp-coach-students-test-' );

		ob_start();
		?>
		<div id="<?php echo esc_attr( $instance ); ?>" class="stp-coach-students-test" data-endpoint="<?php echo esc_url( $endpoint ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>">
			<form class="stp-coach-students-test__form">
				<label for="<?php echo esc_attr( $instance ); ?>-coach-id">شناسه مربی (اختیاری، ۰ = همه)</label>
				<input id="<?php echo esc_attr( $instance ); ?>-coach-id" name="coach_id" type="number" min="0" step="1" value="0">
				<button type="submit">دریافت فهرست</button>
			</form>
			<pre class="stp-coach-students-test__output" aria-live="polite"></pre>
		</div>
		<script>
		(function () {
			var root = document.getElementById(<?php echo wp_json_encode( $instance ); ?>);
			if (!root) return;
			var form = root.querySelector('form');
			var input = form.elements.coach_id;
			var button = form.querySelector('button');
			var output = root.querySelector('pre');

			form.addEventListener('submit', function (event) {
				event.preventDefault();
				var coachId = Number(input.value);
				if (!Number.isInteger(coachId) || coachId < 0) {
					output.textContent = 'شناسه مربی معتبر نیست.';
					return;
				}
				var url = new URL(root.dataset.endpoint, window.location.href);
				if (coachId > 0) url.searchParams.set('coach_id', String(coachId));
				button.disabled = true;
				output.textContent = 'در حال دریافت…';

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
						return { http_status: response.status, body: body };
					});
				})
				.then(function (result) {
					output.textContent = JSON.stringify(result, null, 2);
				})
				.catch(function () {
					output.textContent = 'درخواست ناموفق بود؛ اتصال یا پاسخ سرور را بررسی کنید.';
				})
				.finally(function () {
					button.disabled = false;
				});
			});
		})();
		</script>
		<?php
		return (string) ob_get_clean();
	}

}
