<?php
/**
 * Setup Wizard.
 *
 * 4-step first-run wizard: Scan -> Review -> Configure -> Done.
 *
 * @package CoCookie
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CoCookie_Setup_Wizard {

	/**
	 * Initialize wizard hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Enqueue wizard assets on the wizard page only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( ! isset( $_GET['page'] ) || 'cocookie-wizard' !== $_GET['page'] ) {
			return;
		}

		// Dölj alla admin notices i wizarden
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );

		wp_enqueue_media();
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'cocookie-admin', COCOOKIE_PLUGIN_URL . 'admin/css/cocookie-admin.css', array(), COCOOKIE_VERSION );
		wp_enqueue_script( 'cocookie-wizard', COCOOKIE_PLUGIN_URL . 'admin/js/cocookie-wizard.js', array( 'jquery' ), COCOOKIE_VERSION, true );
		wp_localize_script( 'cocookie-wizard', 'cocookieWizard', array(
			'restUrl'        => esc_url_raw( rest_url() ),
			'nonce'          => wp_create_nonce( 'wp_rest' ),
			'siteUrl'        => esc_url( home_url( '/' ) ),
			'cleanScanNonce' => wp_create_nonce( 'ccm_clean_scan' ),
			'step2Url'       => admin_url( 'admin.php?page=cocookie-wizard&step=2' ),
			'step3Url'       => admin_url( 'admin.php?page=cocookie-wizard&step=3' ),
			'step4Url'       => admin_url( 'admin.php?page=cocookie-wizard&step=4' ),
		) );
	}

	/**
	 * Add hidden wizard page (not in menu).
	 */
	public static function add_page() {
		add_submenu_page(
			null, // Hidden
			__( 'CoCookie Setup', 'cocookie' ),
			'',
			'manage_options',
			'cocookie-wizard',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Render the wizard.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$step = isset( $_GET['step'] ) ? intval( $_GET['step'] ) : 1;
		$step = max( 1, min( 4, $step ) );

		// Dölj kvarvarande notices med CSS (backup om remove_all_actions inte räckte)
		echo '<style>.notice, .updated, .update-nag, .error, #wpbody-content > .wrap > .notice, .wp-header-end + .notice { display: none !important; }</style>';

		echo '<div class="wrap cocookie-admin-wrap">';
		// Stegets nummer som klass: granskningssteget har en bred tabell och
		// behöver mer plats än de övriga.
		echo '<div class="cocookie-wizard cocookie-wizard--step-' . esc_attr( $step ) . '">';

		// Progress-indikator med spårningslinje
		$labels = array(
			1 => __( 'Skanna', 'cocookie' ),
			2 => __( 'Granska', 'cocookie' ),
			3 => __( 'Konfigurera', 'cocookie' ),
			4 => __( 'Klar', 'cocookie' ),
		);

		// Fyllnadsprocent: 0% vid steg 1, 33% vid 2, 66% vid 3, 100% vid 4
		$fill_percent = round( ( $step - 1 ) / 3 * 100 );

		echo '<div class="cocookie-wizard__progress">';
		echo '<div class="cocookie-wizard__progress-track">';
		echo '<div class="cocookie-wizard__progress-fill" style="width:' . esc_attr( $fill_percent ) . '%"></div>';
		echo '</div>';

		for ( $i = 1; $i <= 4; $i++ ) {
			$class = 'cocookie-wizard__step-indicator';
			if ( $i < $step ) {
				$class .= ' cocookie-wizard__step-indicator--done';
			} elseif ( $i === $step ) {
				$class .= ' cocookie-wizard__step-indicator--active';
			}
			echo '<div class="' . esc_attr( $class ) . '">';
			if ( $i < $step ) {
				// Avklarade steg visar bock-ikon
				echo '<span class="cocookie-wizard__step-number"><span class="dashicons dashicons-yes" style="font-size:16px;width:16px;height:16px;"></span></span>';
			} else {
				echo '<span class="cocookie-wizard__step-number">' . esc_html( $i ) . '</span>';
			}
			echo '<span class="cocookie-wizard__step-label">' . esc_html( $labels[ $i ] ) . '</span>';
			echo '</div>';
		}
		echo '</div>';

		// Step content
		switch ( $step ) {
			case 1:
				include COCOOKIE_PLUGIN_DIR . 'admin/views/wizard/step-scan.php';
				break;
			case 2:
				include COCOOKIE_PLUGIN_DIR . 'admin/views/wizard/step-review.php';
				break;
			case 3:
				require_once COCOOKIE_PLUGIN_DIR . 'admin/controllers/class-cocookie-banner-controller.php';
				include COCOOKIE_PLUGIN_DIR . 'admin/views/wizard/step-configure.php';
				break;
			case 4:
				include COCOOKIE_PLUGIN_DIR . 'admin/views/wizard/step-done.php';
				break;
		}

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Handle wizard form submissions.
	 */
	public static function handle_actions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Step 3: Save banner settings
		if ( isset( $_POST['cocookie_wizard_save_banner'] ) && check_admin_referer( 'cocookie_wizard_banner' ) ) {
			// wp_unslash: annars sparas citattecken med snedstreck framför.
			$post     = wp_unslash( $_POST );
			$existing = get_option( 'cocookie_settings', get_option( 'ccm_settings', array() ) );
			if ( ! is_array( $existing ) ) {
				$existing = array();
			}

			// Guiden ändrar bara de fält den visar. Allt annat behålls som det är
			// sparat, så att en omkörning av guiden inte nollställer färger, form,
			// knappstil och övriga val som gjorts under Banner.
			require_once COCOOKIE_PLUGIN_DIR . 'admin/controllers/class-cocookie-banner-controller.php';
			$settings = wp_parse_args( $existing, CoCookie_Banner_Controller::get_defaults() );

			$settings['banner_title']    = sanitize_text_field( $post['banner_title'] ?? $settings['banner_title'] );
			$settings['banner_text']     = CoCookie_REST_Config::normalize_banner_text( $post['banner_text'] ?? $settings['banner_text'] );
			$settings['accept_all_text'] = sanitize_text_field( $post['accept_all_text'] ?? $settings['accept_all_text'] );
			$settings['reject_all_text'] = sanitize_text_field( $post['reject_all_text'] ?? $settings['reject_all_text'] );
			$settings['save_text']       = sanitize_text_field( $post['save_text'] ?? $settings['save_text'] );
			$settings['settings_text']   = sanitize_text_field( $post['settings_text'] ?? $settings['settings_text'] );
			$settings['logo_url']        = esc_url_raw( $post['logo_url'] ?? '' );

			// Guiden erbjuder bara tre av layouterna. Väljs ingen av dem behålls
			// den sparade layouten, till exempel ett flytande kort.
			if ( isset( $post['position'] ) ) {
				$settings['position'] = CoCookie_REST_Config::sanitize_design_settings( $post )['position'];
			}

			// Guidens färgval är mörka färger avsedda för vit text. Byts färgen
			// här sätts därför vit knapptext, annars behålls den sparade.
			$primary_color = sanitize_hex_color( $post['primary_color'] ?? '' );
			if ( $primary_color && strtolower( $primary_color ) !== strtolower( (string) $settings['primary_color'] ) ) {
				$settings['primary_color']      = $primary_color;
				$settings['primary_text_color'] = '#ffffff';
			}

			update_option( 'cocookie_settings', $settings );
			update_option( 'ccm_settings', $settings );

			// Markera wizarden som klar redan här så länkarna på steg 4 fungerar
			update_option( 'cocookie_needs_wizard', false );

			wp_redirect( admin_url( 'admin.php?page=cocookie-wizard&step=4' ) );
			exit;
		}

		// Step 4: Complete wizard
		if ( isset( $_POST['cocookie_wizard_complete'] ) && check_admin_referer( 'cocookie_wizard_complete' ) ) {
			update_option( 'cocookie_needs_wizard', false );
			wp_redirect( admin_url( 'admin.php?page=cocookie' ) );
			exit;
		}
	}
}
