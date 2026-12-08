<?php
/**
 * Dashboard controller.
 *
 * Shows compliance score, quick stats, alerts, and recent activity.
 *
 * @package CoCookie
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CoCookie_Dashboard_Controller {

	/**
	 * Render the dashboard page.
	 */
	public static function render() {
		$stats = CoCookie_Consent::get_statistics();

		// Compliance score
		$scan_results   = CoCookie_REST_Scanner::get_scan_results();
		$registered     = CoCookie_Categories::get_cookies();
		$blocked        = get_option( 'cocookie_blocked_cookies', get_option( 'ccm_blocked_cookies', array() ) );
		$last_scan      = get_option( 'cocookie_last_scan', get_option( 'ccm_last_scan', '' ) );

		// Webbläsarlagring från äldre skanningar räknas inte, den registreras inte.
		$scan_results = array_filter( $scan_results, function ( $sr ) {
			return ! CoCookie_REST_Scanner::is_storage_type( $sr['storage_type'] ?? '' );
		} );

		$registered_names = wp_list_pluck( $registered, 'name' );
		$unknown_count    = 0;
		foreach ( $scan_results as $sr ) {
			if ( ! in_array( $sr['name'], $registered_names, true ) ) {
				$unknown_count++;
			}
		}

		$total_found = count( $scan_results );
		$compliance  = $total_found > 0
			? round( ( ( $total_found - $unknown_count ) / $total_found ) * 100 )
			: ( count( $registered ) > 0 ? 100 : 0 );

		// Compliance-kontrollerna drar ner poängen: 15 per fel, 5 per varning.
		// Sajtkontrollen körs i bakgrunden om den är gammal, så att sidan inte väntar.
		CoCookie_Compliance_Checks::maybe_schedule_site_check();
		$checks     = CoCookie_Compliance_Checks::get_checks();
		$compliance = CoCookie_Compliance_Checks::apply_penalties( $compliance, $checks );

		// Alerts
		$alerts = array();
		if ( $checks ) {
			$errors = count( array_filter( $checks, function ( $c ) {
				return 'error' === $c['level'];
			} ) );
			$alerts[] = array(
				'type'    => $errors ? 'error' : 'warning',
				'message' => sprintf(
					/* translators: %d: antal anmärkningar. */
					_n( 'Compliance-kontrollen hittade %d sak att åtgärda.', 'Compliance-kontrollen hittade %d saker att åtgärda.', count( $checks ), 'cocookie' ),
					count( $checks )
				),
				'action'  => admin_url( 'admin.php?page=cocookie-compliance&tab=checks' ),
				'label'   => __( 'Visa kontroller', 'cocookie' ),
			);
		}
		if ( empty( $last_scan ) ) {
			$alerts[] = array(
				'type'    => 'warning',
				'message' => __( 'Ingen cookie-skanning har körts ännu. Kör en skanning för att identifiera cookies.', 'cocookie' ),
				'action'  => admin_url( 'admin.php?page=cocookie-compliance&tab=scanner' ),
				'label'   => __( 'Skanna nu', 'cocookie' ),
			);
		}
		if ( $unknown_count > 0 ) {
			$alerts[] = array(
				'type'    => 'error',
				'message' => sprintf(
					/* translators: %d: number of unknown cookies */
					__( '%d okända cookies hittade som inte finns i ditt register.', 'cocookie' ),
					$unknown_count
				),
				'action'  => admin_url( 'admin.php?page=cocookie-compliance&tab=audit' ),
				'label'   => __( 'Granska', 'cocookie' ),
			);
		}

		// Uppdateringsmeddelande (sätts av handle_check_update)
		$update_message = get_transient( 'cocookie_update_message' );
		$update_type    = get_transient( 'cocookie_update_type' );
		if ( $update_message ) {
			delete_transient( 'cocookie_update_message' );
			delete_transient( 'cocookie_update_type' );
		}

		$data = array(
			'compliance'       => $compliance,
			'stats'            => $stats,
			'registered_count' => count( $registered ),
			'blocked_count'    => count( $blocked ),
			'unknown_count'    => $unknown_count,
			'last_scan'        => $last_scan,
			'alerts'           => $alerts,
			'update_message'   => $update_message ?: '',
			'update_type'      => $update_type ?: 'info',
		);

		include COCOOKIE_PLUGIN_DIR . 'admin/views/dashboard.php';
	}
}
