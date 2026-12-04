<?php
/**
 * "Two-factor sign-in" block on profile.php and user-edit.php, with its own AJAX endpoint.
 *
 * The block shows email code setup. Add-ons add their own cards through the qbls_profile_cards_top and
 * qbls_profile_cards actions and their own AJAX steps through the qbls_profile_ajax filter.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_Profile {

	public static function init() {
		add_action( 'show_user_profile', array( __CLASS__, 'block' ), 10 );
		add_action( 'edit_user_profile', array( __CLASS__, 'block' ), 10 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_qbls_profile', array( __CLASS__, 'ajax' ) );
	}

	private static function enabled() {
		return (bool) QBLS_Settings::get( 'twofa_enabled' );
	}

	public static function assets( $hook ) {
		if ( ! in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) || ! self::enabled() ) {
			return;
		}
		wp_enqueue_style( 'qbls-profile', QBLS_URL . 'assets/profile.css', array(), QBLS::asset_ver( 'profile.css' ) );
		wp_enqueue_script( 'qbls-profile', QBLS_URL . 'assets/profile.js', array(), QBLS::asset_ver( 'profile.js' ), true );
		wp_localize_script(
			'qbls-profile',
			'QBLS_PROFILE',
			array(
				'ajax' => admin_url( 'admin-ajax.php' ),
				'i18n' => array(
					'error'  => __( 'Something went wrong. Reload the page and try again.', 'knockgate' ),
					'cancel' => __( 'Cancel', 'knockgate' ),
				),
			)
		);
		/** Add-ons enqueue their own profile scripts here (after qbls-profile). */
		do_action( 'qbls_profile_assets' );
	}

	/** True when the acting user may manage this profile's two-factor settings. */
	private static function can_manage( $user_id ) {
		return get_current_user_id() === (int) $user_id || current_user_can( 'edit_user', $user_id );
	}

	public static function block( $user ) {
		if ( ! self::enabled() || ! $user instanceof WP_User || ! self::can_manage( $user->ID ) ) {
			return;
		}
		$own = get_current_user_id() === (int) $user->ID;
		printf(
			'<div class="qbls-profile" id="qbls-profile" data-user="%1$d" data-nonce="%2$s" data-own="%3$d">',
			(int) $user->ID,
			esc_attr( wp_create_nonce( 'qbls_profile_' . $user->ID ) ),
			$own ? 1 : 0
		);
		echo '<h2>' . esc_html__( 'Two-factor sign-in', 'knockgate' ) . '</h2>';
		echo '<p class="qbls-pmuted qbls-pintro">' . esc_html(
			$own
				? __( 'Add a second step after your password, so a stolen password alone cannot open your account.', 'knockgate' )
				: __( 'Two-factor methods this user has turned on. Only they can set up a new method.', 'knockgate' )
		) . '</p>';
		echo '<div class="qbls-pstatus" role="status" aria-live="polite"></div>';
		echo '<div class="qbls-pbody">';
		echo wp_kses( self::render( $user, $own ), self::allowed_html() );
		echo '</div></div>';
	}

	/** Allowed markup for the block (also used for AJAX refreshes). */
	private static function allowed_html() {
		$common = array(
			'class'  => true,
			'id'     => true,
			'hidden' => true,
		);
		$html   = array(
			'div'    => $common + array(
				'role'      => true,
				'aria-live' => true,
			),
			'h3'     => $common,
			'p'      => $common,
			'span'   => $common + array( 'aria-hidden' => true ),
			'strong' => array(),
			'br'     => array(),
			'code'   => $common,
			'ul'     => $common,
			'li'     => $common,
			'a'      => array(
				'href'   => true,
				'class'  => true,
				'target' => true,
				'rel'    => true,
			),
			'label'  => $common + array( 'for' => true ),
			'input'  => $common + array(
				'type'         => true,
				'inputmode'    => true,
				'autocomplete' => true,
				'maxlength'    => true,
				'spellcheck'   => true,
				'placeholder'  => true,
			),
			'button' => $common + array(
				'type'         => true,
				'data-qbls'    => true,
				'data-confirm' => true,
				'data-yes'     => true,
				'disabled'     => true,
			),
		);
		return (array) apply_filters( 'qbls_profile_allowed_html', $html );
	}

	/** Inner HTML of the block. */
	public static function render( $user, $own ) {
		$uid      = (int) $user->ID;
		$allowed  = QBLS_Two_Factor::allowed_methods();
		$methods  = QBLS_Two_Factor::user_methods( $uid );
		$primary  = QBLS_Two_Factor::primary_methods( $uid );
		$has_mail = in_array( 'email', $methods, true );
		$required = QBLS_Two_Factor::role_required( $user );
		$standin  = ! $primary && QBLS_Two_Factor::unavailable_methods( $uid ) && is_email( $user->user_email );

		ob_start();

		if ( $standin ) {
			echo '<div class="qbls-pnote is-warn"><p>' . esc_html(
				$own
					? __( 'A sign-in method you set up is not available on this site right now, so a code is sent to your email at every sign-in instead.', 'knockgate' )
					: __( 'A sign-in method this user set up is not available on this site right now, so a code is sent to their email at every sign-in instead.', 'knockgate' )
			) . '</p></div>';
		} elseif ( $required && ! $primary ) {
			$note = 'email' === QBLS_Two_Factor::fallback()
				? __( 'Two-factor sign-in is required for this role. Until a method is set up, a code is emailed at every sign-in.', 'knockgate' )
				: __( 'Two-factor sign-in is required for this role. Set up a method below.', 'knockgate' );
			/**
			 * Note shown to a user whose role requires two-factor and who has no method yet.
			 *
			 * @param string  $note Text.
			 * @param WP_User $user User.
			 */
			$note = (string) apply_filters( 'qbls_profile_required_note', $note, $user );
			echo '<div class="qbls-pnote is-warn"><p>' . esc_html( $note ) . '</p></div>';
		}

		/**
		 * Cards printed above the email code card.
		 *
		 * @param WP_User $user User.
		 * @param bool    $own  True on the user's own profile.
		 */
		do_action( 'qbls_profile_cards_top', $user, $own );

		if ( in_array( 'email', $allowed, true ) || $has_mail ) {
			self::card_start( __( 'Email codes', 'knockgate' ), $has_mail, 'email' );
			/* translators: %s: email address */
			echo '<p>' . esc_html( sprintf( __( 'A one-time code is sent to %s at every sign-in.', 'knockgate' ), $user->user_email ) ) . '</p>';
			echo '<div class="qbls-pactions">';
			if ( $has_mail ) {
				self::button( 'email_off', __( 'Turn off', 'knockgate' ), 'danger', __( 'Stop sending sign-in codes by email?', 'knockgate' ) );
			} elseif ( $own && is_email( $user->user_email ) ) {
				self::button( 'email_on', __( 'Turn on', 'knockgate' ), 'primary' );
			}
			echo '</div>';
			self::card_end();
		}

		/**
		 * Cards printed below the email code card.
		 *
		 * @param WP_User $user User.
		 * @param bool    $own  True on the user's own profile.
		 */
		do_action( 'qbls_profile_cards', $user, $own );

		if ( ! $own && ( QBLS_Two_Factor::saved_methods( $uid ) || QBLS_Two_Factor::devices( $uid ) ) ) {
			self::card_start( __( 'Administrator actions', 'knockgate' ), null, 'admin' );
			echo '<p>' . esc_html__( 'Turn off every method for this user, for example after a lost phone. They can set up again after signing in.', 'knockgate' ) . '</p>';
			echo '<div class="qbls-pactions">';
			self::button( 'disable_all', __( 'Turn off two-factor for this user', 'knockgate' ), 'danger', __( 'Turn off two-factor sign-in for this user and forget their devices?', 'knockgate' ) );
			echo '</div>';
			self::card_end();
		}

		if ( $own && ! QBLS::pro_installed() && current_user_can( QBLS_Admin::cap() ) ) {
			printf(
				'<p class="qbls-pmuted qbls-pteaser">%1$s <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a></p>',
				esc_html__( 'Authenticator apps, backup codes and trusted devices come with Knockgate Pro.', 'knockgate' ),
				esc_url( QBLS::plans_url() ),
				esc_html__( 'See plans', 'knockgate' )
			);
		}

		return (string) ob_get_clean();
	}

	/** Open a card: title, on/off badge (null for none) and a key for its class. */
	public static function card_start( $title, $on, $key ) {
		echo '<div class="qbls-pcard qbls-pcard-' . esc_attr( $key ) . '"><div class="qbls-pcard-head"><h3>' . esc_html( $title ) . '</h3>';
		if ( null !== $on ) {
			echo '<span class="qbls-pbadge ' . ( $on ? 'is-on' : 'is-off' ) . '">' . esc_html( $on ? __( 'On', 'knockgate' ) : __( 'Off', 'knockgate' ) ) . '</span>';
		}
		echo '</div><div class="qbls-pcard-body">';
	}

	public static function card_end() {
		echo '</div></div>';
	}

	/** A button that runs an AJAX step (data-qbls), optionally after an inline confirmation. */
	public static function button( $action, $label, $tone, $confirm = '' ) {
		$class = 'button qbls-pbtn' . ( $tone ? ' qbls-pbtn-' . $tone : '' );
		printf(
			'<button type="button" class="%1$s" data-qbls="%2$s"%3$s>%4$s</button>',
			esc_attr( $class ),
			esc_attr( $action ),
			$confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '',
			esc_html( $label )
		);
	}

	/* ------------------------------------------------------------------ *
	 * AJAX
	 * ------------------------------------------------------------------ */

	public static function ajax() {
		$user_id = isset( $_POST['user'] ) ? absint( $_POST['user'] ) : 0;
		$nonce   = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( ! $user_id || ! wp_verify_nonce( $nonce, 'qbls_profile_' . $user_id ) || ! self::can_manage( $user_id ) || ! self::enabled() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'knockgate' ) ), 403 );
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			wp_send_json_error( array( 'message' => __( 'User not found.', 'knockgate' ) ), 404 );
		}
		$own     = get_current_user_id() === $user_id;
		$allowed = QBLS_Two_Factor::allowed_methods();
		$out     = array();

		/** Steps only the account owner may take. */
		$own_only = (array) apply_filters( 'qbls_profile_own_only', array( 'email_on' ) );
		if ( in_array( $do, $own_only, true ) && ! $own ) {
			wp_send_json_error( array( 'message' => __( 'Only the account owner can do this.', 'knockgate' ) ), 403 );
		}

		switch ( $do ) {
			case 'email_on':
				if ( ! in_array( 'email', $allowed, true ) || ! is_email( $user->user_email ) ) {
					self::fail( __( 'Email codes are not available for this account.', 'knockgate' ) );
				}
				QBLS_Two_Factor::set_method( $user_id, 'email', true );
				self::log( 'twofa_enabled', $user, 'email' );
				$out['message'] = __( 'Email codes are on.', 'knockgate' );
				break;

			case 'email_off':
				QBLS_Two_Factor::set_method( $user_id, 'email', false );
				self::log( 'twofa_disabled', $user, 'email' );
				$out['message'] = __( 'Email codes are off.', 'knockgate' );
				break;

			case 'disable_all':
				QBLS_Two_Factor::reset_user( $user_id );
				self::log( 'twofa_disabled', $user, 'all' );
				$out['message'] = $own ? __( 'Two-factor sign-in is off.', 'knockgate' ) : __( 'Two-factor sign-in is off for this user.', 'knockgate' );
				break;

			default:
				/**
				 * Run a profile step an add-on provides.
				 *
				 * @param array|WP_Error|null $result Null when no add-on handles the step; an array with
				 *                                    'message' (and more data for its script) when done.
				 * @param string              $do     Step name.
				 * @param WP_User             $user   User whose profile it is.
				 * @param bool                $own    True on the user's own profile.
				 */
				$result = apply_filters( 'qbls_profile_ajax', null, $do, $user, $own );
				if ( null === $result ) {
					self::fail( __( 'Unknown action.', 'knockgate' ) );
				}
				if ( is_wp_error( $result ) ) {
					self::fail( $result->get_error_message() );
				}
				$out = (array) $result;
		}

		$out['html'] = wp_kses( self::render( get_userdata( $user_id ), $own ), self::allowed_html() );
		wp_send_json_success( $out );
	}

	private static function fail( $message ) {
		wp_send_json_error( array( 'message' => $message ) );
	}

	/** Log a two-factor change of a user, noting who made it when it was not the user. */
	public static function log( $event, $user, $method ) {
		if ( ! class_exists( 'QBLS_Log' ) ) {
			return;
		}
		$by = get_current_user_id() === (int) $user->ID ? '' : 'by ' . wp_get_current_user()->user_login;
		QBLS_Log::add(
			$event,
			array(
				'user_id'  => (int) $user->ID,
				'username' => $user->user_login,
				'method'   => $method,
				'detail'   => $by,
			)
		);
	}
}
