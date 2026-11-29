<?php
/**
 * class-stp-play-shortcode.php — شورت‌کد نمایش درسنامه‌ی تعاملی
 *
 * استفاده:
 *   [stp_play_lesson skill_id="1" src="https://example.com/lessons/skill_01.html"]
 *
 * درسنامه را در یک iframe بارگذاری و پس از load، آدرس REST + nonce + نام کاربر را
 * با postMessage به آن تزریق می‌کند تا «ارسال پروفایل» مستقیماً در پلاگین ذخیره شود.
 *
 * @package ShajarehTayyebah
 * @since   2.1.3
 */

defined( 'ABSPATH' ) || exit;

class STP_Play_Shortcode {

	public static function init(): void {
		add_shortcode( 'stp_play_lesson', [ __CLASS__, 'render' ] );
	}

	public static function render( $atts ): string {
		$a = shortcode_atts( [
			'skill_id'  => '0',
			'src'       => '',
			'lesson_id' => '0',
			'height'    => '780',
		], $atts );

		if ( ! is_user_logged_in() ) {
			return '<p style="text-align:center;padding:24px;background:#f1f8e9;border-radius:8px">برای شروع این درس، لطفاً ابتدا وارد شوید.</p>';
		}

			// 3.24: gate دسترسی — محتوا فقط برای دانش‌آموزِ دارای enrollment فعال و درسِ باز نمایش داده می‌شود؛
			// کارکنان مجاز فقط «پیش‌نمایش» می‌بینند و نتیجه‌ای از آن‌ها ثبت نمی‌شود.
			$preview = false;
			$state_notice = '';
			$consent_notice = '';
			$may_record = false;
			if ( intval($a['lesson_id']) > 0 ) {
				$uid    = get_current_user_id();
				$may_record = STP_Student_Profile::may_record( $uid );
				$access = STP_Authorization::student_lesson_access( $uid, intval($a['lesson_id']) );
				if ( ! $access['ok'] ) {
					if ( STP_Authorization::can_preview_content( $uid ) ) {
						$preview = true;
					} else {
						$msgs = STP_Play_Session::reason_messages();
						return '<p style="text-align:center;padding:24px;background:#fff3e0;border-radius:8px">'
							. esc_html( $msgs[ $access['reason'] ] ?? 'دسترسی به این درس ممکن نیست.' ) . '</p>';
					}
				} elseif ( $access['ui_state'] === 'approved' ) {
					$state_notice = 'این درس قبلاً تأیید شده است؛ اجرای دوباره نتیجهٔ جدیدی ثبت نمی‌کند.';
				}
				if ( ! $preview && ! $may_record ) {
					$consent_notice = 'بازی اجرا می‌شود، اما تا ثبت رضایت والد نتیجه‌ای ذخیره یا در کارنامه نمایش داده نمی‌شود.';
				}
			}

			// محتوای ذخیره‌شده‌ی درس (ادیتورِ فرانت) — اولویت با lesson_id
			$srcdoc = '';
			if ( intval($a['lesson_id']) > 0 ) {
				if ( class_exists( 'STP_Content_Revisions' ) ) {
					// Public Reader فقط آخرین revision approved را نمایش می‌دهد.
					$srcdoc = STP_Content_Revisions::get_reader_content( intval($a['lesson_id']) );
				} else {
					global $wpdb;
					$srcdoc = (string) $wpdb->get_var( $wpdb->prepare(
						"SELECT content_html FROM {$wpdb->prefix}stp_lessons WHERE id=%d", intval($a['lesson_id']) ) );
				}
			}
			if ( $srcdoc === '' && empty( $a['src'] ) ) {
				return '<p style="color:#b71c1c">⚠️ محتوای این درس هنوز ثبت نشده است.</p>';
			}
			/* محتوای قدیمیِ ذخیره‌شده ممکن است در srcdoc به‌صورت `&#39;` باقی مانده
			 * باشد؛ esc_attr آن را دوباره decode می‌کند و JavaScript را می‌شکند.
			 * این ترمیمِ سازگار، فقط entityِ مشکل‌ساز را به متن امن تبدیل می‌کند تا
			 * درس‌های قبلی بدون بازسازی دستی هم اجرا شوند. */
				if ( $srcdoc !== '' ) {
					$srcdoc = str_replace( '&#39;', '#39;', $srcdoc );
					$srcdoc = str_replace( '&#039;', '#39;', $srcdoc );
					/* برخی lesson packageهای قدیمی، بک‌اسلشِ regex شمارش کلمات را
					 * هنگام ذخیره/escape از دست داده‌اند و split(/s+/) ساخته‌اند؛
					 * بدون این ترمیم، تأمل پایانی هیچ‌گاه به حداقل کلمه نمی‌رسد. */
					$srcdoc = str_replace( 'split(/s+/)', 'split(/\\s+/)', $srcdoc );
				}

			wp_enqueue_style('stp-base');
		$bridge_js = (string) @file_get_contents( STP_PATH . 'public/js/stp-session-bridge.js' );
		if ( $srcdoc !== '' && $bridge_js !== '' && ! $preview ) {
			$shim = '<script>' . $bridge_js . '</script>';
			if ( preg_match( '/<head[^>]*>/i', $srcdoc, $hm, PREG_OFFSET_CAPTURE ) ) {
				$pos = $hm[0][1] + strlen( $hm[0][0] );
				$srcdoc = substr( $srcdoc, 0, $pos ) . $shim . substr( $srcdoc, $pos );
			} else {
				$srcdoc = $shim . $srcdoc;
			}
		}
		$report_url = esc_url_raw( add_query_arg( [ 'stp_view' => 'report_card', 'lesson' => intval($a['lesson_id']) ], remove_query_arg( [ 'stp_view', 'lesson', 'student' ] ) ) );
			$frame_id = 'stp-play-' . wp_rand( 1000, 9999 );
		$rest_url = esc_url_raw( rest_url( 'stp/v2/play-session' ) );
		if ( intval($a['lesson_id']) > 0 ) {
			$rest_url = add_query_arg( 'ctx_lesson', intval($a['lesson_id']), $rest_url );
		}
		$nonce    = wp_create_nonce( 'wp_rest' );
		$src      = $srcdoc === '' ? esc_url( $a['src'] ) : '';
		$height   = intval( $a['height'] );

		ob_start();
		?>
			<div class="stp-play-wrap" style="max-width:430px;margin:0 auto">
				<?php if ( $preview ) : ?><div style="background:#e3f2fd;color:#0d47a1;padding:8px 12px;border-radius:8px;margin-bottom:8px;font-size:13px">پیش‌نمایش محتوای تأییدشده — نتیجه‌ای از این اجرا ثبت نمی‌شود.</div><?php endif; ?>
				<?php if ( $state_notice ) : ?><div style="background:#f1f8e9;color:#33691e;padding:8px 12px;border-radius:8px;margin-bottom:8px;font-size:13px"><?php echo esc_html( $state_notice ); ?></div><?php endif; ?>
				<?php if ( $consent_notice ) : ?><div style="background:#fff8e1;color:#6d4c00;padding:8px 12px;border-radius:8px;margin-bottom:8px;font-size:13px"><?php echo esc_html( $consent_notice ); ?></div><?php endif; ?>
			<div id="<?php echo esc_attr( $frame_id ); ?>-status" role="status" aria-live="polite" style="display:none;padding:10px 12px;border-radius:8px;margin-bottom:8px;font-size:13px;line-height:1.8"></div>
				<iframe id="<?php echo esc_attr( $frame_id ); ?>"
					<?php if ( $srcdoc !== '' ): ?>sandbox="allow-scripts" srcdoc="<?php echo esc_attr( $srcdoc ); ?>"<?php else: ?>src="<?php echo $src; ?>"<?php endif; ?>
				style="width:100%;height:<?php echo $height; ?>px;border:0;border-radius:16px;box-shadow:0 6px 30px rgba(0,0,0,.18)"
				allow="autoplay; fullscreen"
				loading="lazy"></iframe>
		</div>
		<script>
		(function(){
			var f = document.getElementById('<?php echo esc_js( $frame_id ); ?>');
			if (!f) return;
					var cfg = {
							type:     'STP_CONFIG',
							url:      <?php echo wp_json_encode( ( $preview || ! $may_record ) ? '' : $rest_url ); ?>,
							nonce:    <?php echo wp_json_encode( $nonce ); ?>,
							lessonId: <?php echo intval( $a['lesson_id'] ); ?>,
							mayRecord: <?php echo $may_record ? 'true' : 'false'; ?>
						};
				function targetOrigin(){
					/* srcdocِ sandbox شده originِ opaque دارد؛ wildcard فقط برای همین
					 * حالت استفاده می‌شود و خود iframe، parentOrigin را اعتبارسنجی می‌کند. */
					if ( f.hasAttribute('srcdoc') ) return String.fromCharCode(42);
					try {
							var raw = f.getAttribute('src');
							if (raw) {
								var parsed = new URL(raw, window.location.href);
								if (parsed.protocol === 'http:' || parsed.protocol === 'https:') return parsed.origin;
							}
						} catch(e){}
						return window.location.origin;
					}
					var frameOrigin = targetOrigin();
					cfg.parentOrigin = window.location.origin;
					function sendCfg(){ try { f.contentWindow.postMessage(cfg, frameOrigin); } catch(e){} }
				f.addEventListener('load', function(){
					sendCfg();
				});
				/* نتیجهٔ واقعی ثبت سمت سرور (ثبت شد / تکراری / خطا) به دانش‌آموز نمایش داده می‌شود */
					var box = document.getElementById('<?php echo esc_js( $frame_id ); ?>-status');
					var reportUrl = <?php echo wp_json_encode( $report_url ); ?>;
					function frameMessageAllowed(e){
						if (!e || e.source !== f.contentWindow) return false;
						return f.hasAttribute('srcdoc') ? e.origin === 'null' : (frameOrigin !== '*' && e.origin === frameOrigin);
					}
					function replyToFrame(requestId, status, data){
						try { f.contentWindow.postMessage({ type:'STP_SESSION_SAVE_RESULT', request_id:requestId, status:status, ok:status >= 200 && status < 300 && !!(data && data.ok), data:data || {} }, frameOrigin); } catch(e){}
					}
					window.addEventListener('message', function(e){
						if (!e.data || !frameMessageAllowed(e)) return;
						if (e.data.type === 'STP_SESSION_SAVE_REQUEST') {
							var requestId = String(e.data.request_id || '');
						var body = e.data.body;
						if (!/^stp-relay-[a-zA-Z0-9-]{8,100}$/.test(requestId) || typeof body !== 'string' || body.length > 1048576) return;
						var parsedBody;
						try { parsedBody = JSON.parse(body); } catch(err) { replyToFrame(requestId, 400, { ok:false, code:'invalid_payload', message:'دادهٔ نتیجه معتبر نیست.' }); return; }
						if (!parsedBody || typeof parsedBody !== 'object' || Array.isArray(parsedBody)) { replyToFrame(requestId, 400, { ok:false, code:'invalid_payload', message:'دادهٔ نتیجه معتبر نیست.' }); return; }
						var apiOrigin; try { apiOrigin = new URL(cfg.url, window.location.href).origin; } catch(err) { apiOrigin = ''; }
						if (!cfg.url || apiOrigin !== window.location.origin) { replyToFrame(requestId, 0, { ok:false, code:'network_error', message:'نشانی ثبت نتیجه باید از همین سایت باشد.' }); return; }
						fetch(cfg.url, { method:'POST', headers:{ 'Content-Type':'application/json', 'X-WP-Nonce':cfg.nonce || '' }, body:body, credentials:'same-origin', redirect:'error' })
							.then(async function(r){ var data = await r.json().catch(function(){ return { ok:false, code:'invalid_response', message:'پاسخ سرور خوانده نشد.' }; }); replyToFrame(requestId, r.status, data); })
							.catch(function(){ replyToFrame(requestId, 0, { ok:false, code:'network_error', message:'ارتباط با سرور برقرار نشد؛ نتیجه ثبت نشد.' }); });
							return;
						}
						if (e.data.type === 'STP_GAME_EXIT_REQUEST' && box) {
							f.style.display = 'none'; f.setAttribute('aria-hidden', 'true');
							box.style.display = 'block'; box.style.background = '#eef6ed'; box.style.color = '#29493e';
							box.textContent = 'از بازی خارج شدی؛ نتیجهٔ این اجرای ناتمام ذخیره نشد. می‌توانی به درس‌ها برگردی یا بازی را دوباره آغاز کنی.';
							return;
						}
						if (e.data.type !== 'STP_SESSION_RESULT' || !box) return;
					var d = e.data, ok = !!d.ok;
					box.style.display = 'block';
					box.style.background = ok ? '#e8f5e9' : '#ffebee';
					box.style.color = ok ? '#1b5e20' : '#b71c1c';
					box.textContent = '';
					var t = document.createElement('span');
					t.textContent = (ok ? '✅ ' : '⚠️ ') + (d.message || (ok ? 'نتیجه ثبت شد.' : 'نتیجه ثبت نشد.'));
					box.appendChild(t);
					if (ok) {
						var a = document.createElement('a'); a.href = reportUrl; a.textContent = ' مشاهدهٔ کارنامه'; a.style.marginRight = '8px'; box.appendChild(a);
						} else if (d.code === 'network_error' || (d.status >= 500)) {
							var b = document.createElement('button'); b.type = 'button'; b.textContent = 'تلاش دوباره'; b.style.marginRight = '8px';
							b.onclick = function(){ f.contentWindow.postMessage({type:'STP_RETRY'}, frameOrigin); };
						box.appendChild(b);
					}
				});
				/* srcdoc may finish before the load listener is attached. */
				setTimeout(sendCfg, 0);
				setTimeout(sendCfg, 250);
			})();
		</script>
		<?php
		return ob_get_clean();
	}
}
