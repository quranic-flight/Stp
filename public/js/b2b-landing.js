/**
 * B2B Landing Page — form submission handler.
 */
(function () {
	'use strict';

	var form = document.getElementById( 'stp-b2b-landing-form' );
	var message = document.getElementById( 'stp-b2b-landing-message' );
	var submitBtn = document.getElementById( 'stp-b2b-landing-submit' );

	if ( ! form || ! message || ! submitBtn ) return;

	function showMessage( text, isError ) {
		message.textContent = text;
		message.className = 'stp-b2b-landing__form-message' + ( isError ? ' stp-b2b-landing__form-message--error' : '' );
		message.hidden = false;
	}

	function resetForm() {
		form.reset();
		message.hidden = true;
	}

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();

		var formData = new FormData( form );
		var payload = {
			center_name:    formData.get( 'center_name' ) || '',
			director_name:  formData.get( 'director_name' ) || '',
			city:           formData.get( 'city' ) || '',
			student_count:  parseInt( formData.get( 'student_count' ), 10 ) || 0,
			phone:          formData.get( 'phone' ) || '',
			website_url:    formData.get( 'website_url' ) || '',
		};

		submitBtn.disabled = true;
		submitBtn.textContent = 'در حال ارسال…';
		message.hidden = true;

		fetch( stpB2BLanding.apiUrl, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': stpB2BLanding.nonce,
				'Accept': 'application/json',
			},
			body: JSON.stringify( payload ),
		} )
			.then( function ( response ) {
				return response.json().catch( function () { return null; } ).then( function ( body ) {
					return { status: response.status, body: body };
				} );
			} )
			.then( function ( result ) {
				if ( result.status >= 200 && result.status < 300 && result.body && result.body.ok ) {
					showMessage( 'درخواست با موفقیت ثبت شد. به زودی با شما تماس خواهیم گرفت.', false );
					resetForm();
				} else {
					var errMsg = ( result.body && result.body.message ) || 'خطا در ارسال درخواست.';
					showMessage( errMsg, true );
				}
			} )
			.catch( function () {
				showMessage( 'ارتباط با سرور برقرار نشد. لطفاً دوباره امتحان کنید.', true );
			} )
			.finally( function () {
				submitBtn.disabled = false;
				submitBtn.textContent = 'ارسال درخواست';
			} );
	} );
})();
