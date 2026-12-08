<?php
/**
 * Compliance-kontroller.
 *
 * Granskar bannern, registret, policyerna och Google-taggarna på sajten och
 * returnerar en lista med fel och varningar. Listan visas på Compliance-sidans
 * flik "Kontroller" och drar ner poängen på dashboarden.
 *
 * Kontrollerna av Google-taggar och skriptkategorier bygger på en hämtning av
 * startsidan från servern. Hämtningen sker utan inloggning, alltså som en
 * vanlig besökare, och resultatet sparas i tolv timmar.
 *
 * @package CoCookie
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CoCookie_Compliance_Checks {

	/**
	 * Option med resultatet av den senaste sajtkontrollen.
	 */
	const SITE_CHECK_OPTION = 'cocookie_site_check';

	/**
	 * Option med kategorier som skript och iframes på sajten är märkta med.
	 * Läses på varje sidvisning, så den är autoloadad och liten.
	 */
	const SCRIPT_CATEGORIES_OPTION = 'cocookie_script_categories';

	/**
	 * Hur länge en sajtkontroll räknas som aktuell.
	 */
	const SITE_CHECK_TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * Cron-händelse för en sajtkontroll i bakgrunden.
	 */
	const CRON_HOOK = 'cocookie_site_check';

	/**
	 * Poängavdrag per fel och varning på dashboarden.
	 */
	const PENALTY_ERROR   = 15;
	const PENALTY_WARNING = 5;

	/**
	 * Registrera hooks.
	 */
	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_site_check' ) );
		add_action( 'cocookie_scan_complete', array( __CLASS__, 'run_site_check' ) );
		add_action( 'admin_post_cocookie_run_site_check', array( __CLASS__, 'handle_run_site_check' ) );
		add_action( 'admin_post_cocookie_remove_admin_cookies', array( __CLASS__, 'handle_remove_admin_cookies' ) );
	}

	/* ================================================================
	 * Skriptkategorier
	 * ================================================================ */

	/**
	 * Kategorier som skript eller iframes på sajten är märkta med
	 * (data-cc-category). En sådan kategori visas i bannern även om den
	 * saknar registrerade cookies, annars kan skriptet aldrig godkännas.
	 *
	 * @return string[]
	 */
	public static function get_script_categories() {
		$categories = get_option( self::SCRIPT_CATEGORIES_OPTION, array() );
		return is_array( $categories ) ? $categories : array();
	}

	/**
	 * Hittar kategorierna i en sidas HTML.
	 *
	 * @param string $html Sidans HTML efter CoCookies blockering.
	 * @return string[]
	 */
	public static function find_script_categories( $html ) {
		if ( ! preg_match_all( '/\bdata-cc-category\s*=\s*["\']([a-z0-9_-]+)["\']/i', (string) $html, $matches ) ) {
			return array();
		}
		return array_values( array_unique( array_map( 'strtolower', $matches[1] ) ) );
	}

	/**
	 * Lägger till kategorier som hittats på en sida. Anropas från
	 * utskriftsbufferten på varje okachad sidvisning, så att märkta skript på
	 * undersidor också räknas. Optionen skrivs bara när en ny kategori dyker
	 * upp, vilket är sällan.
	 *
	 * @param string[] $found Kategorier från find_script_categories().
	 */
	public static function note_script_categories( $found ) {
		if ( empty( $found ) ) {
			return;
		}
		$known = self::get_script_categories();
		$new   = array_diff( $found, $known );
		if ( $new ) {
			update_option( self::SCRIPT_CATEGORIES_OPTION, array_values( array_merge( $known, $new ) ), true );
		}
	}

	/* ================================================================
	 * Sajtkontroll (startsidan hämtad som utloggad besökare)
	 * ================================================================ */

	/**
	 * Senaste sajtkontrollen.
	 *
	 * @return array checked_at, error, ua_ids, google_tags, script_categories.
	 */
	public static function get_site_check() {
		$check = get_option( self::SITE_CHECK_OPTION, array() );
		return is_array( $check ) ? $check : array();
	}

	/**
	 * Är sajtkontrollen äldre än tolv timmar (eller saknas den)?
	 *
	 * @return bool
	 */
	public static function site_check_is_stale() {
		$check = self::get_site_check();
		return empty( $check['checked_at'] ) || ( time() - (int) $check['checked_at'] ) > self::SITE_CHECK_TTL;
	}

	/**
	 * Lägger en sajtkontroll i kö i bakgrunden om den behövs. Används på
	 * dashboarden, som inte ska vänta på en hämtning.
	 */
	public static function maybe_schedule_site_check() {
		if ( self::site_check_is_stale() && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time(), self::CRON_HOOK );
		}
	}

	/**
	 * Hämtar startsidan utan inloggning och sparar vad som hittades.
	 *
	 * Ett enda anrop. Inga cookies skickas med, så sidan ser ut som för en
	 * vanlig besökare (även en cachad sida, vilket är det besökare får).
	 *
	 * @return array Den sparade kontrollen.
	 */
	public static function run_site_check() {
		$check = array(
			'checked_at'        => time(),
			'error'             => '',
			'ua_ids'            => array(),
			'google_tags'       => array(),
			'script_categories' => array(),
		);

		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'    => 20,
				'user-agent' => 'CoCookie Site Check/' . COCOOKIE_VERSION,
			)
		);

		if ( is_wp_error( $response ) ) {
			$check['error'] = $response->get_error_message();
		} elseif ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			/* translators: %d: HTTP-statuskod. */
			$check['error'] = sprintf( __( 'Startsidan svarade med HTTP-status %d.', 'cocookie' ), (int) wp_remote_retrieve_response_code( $response ) );
		} else {
			$html                       = (string) wp_remote_retrieve_body( $response );
			$check['ua_ids']            = self::find_ua_ids( $html );
			$check['google_tags']       = self::find_google_tags( $html );
			$check['script_categories'] = self::find_script_categories( $html );
			self::note_script_categories( $check['script_categories'] );
		}

		update_option( self::SITE_CHECK_OPTION, $check, false );

		return $check;
	}

	/**
	 * Universal Analytics-ID:n (UA-XXXX-Y) i sidans HTML.
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	public static function find_ua_ids( $html ) {
		if ( ! preg_match_all( '/\bUA-\d{4,10}-\d{1,4}\b/', $html, $matches ) ) {
			return array();
		}
		return array_values( array_unique( $matches[0] ) );
	}

	/**
	 * Google-taggar som laddas på sidan: gtag.js, gtm.js och GTM:s inline-snutt.
	 *
	 * @param string $html HTML.
	 * @return array Lista med array( id, type, source ).
	 */
	public static function find_google_tags( $html ) {
		$tags = array();

		// <script src=".../gtag/js?id=G-XXX"> och <script src=".../gtm.js?id=GTM-XXX">.
		// CoCookie blockerar skripten med type="text/plain" men src finns kvar.
		if ( preg_match_all( '/<script\b[^>]*>/i', $html, $scripts ) ) {
			foreach ( $scripts[0] as $tag ) {
				if ( ! preg_match( '/\bsrc\s*=\s*["\']([^"\']*googletagmanager\.com\/(gtag\/js|gtm\.js)\?[^"\']*)["\']/i', $tag, $src ) ) {
					continue;
				}
				$url = html_entity_decode( $src[1] );
				if ( ! preg_match( '/[?&]id=([A-Z]{1,3}-[A-Z0-9-]+)/i', $url, $id ) ) {
					continue;
				}
				$tags[] = array(
					'id'     => strtoupper( $id[1] ),
					'type'   => 'gtag/js' === strtolower( $src[2] ) ? 'gtag.js' : 'gtm.js',
					'source' => self::guess_tag_source( $tag ),
				);
			}
		}

		// GTM:s standardsnutt laddar gtm.js med ett ID som skickas som argument.
		if ( preg_match_all( '/\(\s*window\s*,\s*document\s*,\s*["\']script["\']\s*,\s*["\'][^"\']+["\']\s*,\s*["\'](GTM-[A-Z0-9]+)["\']\s*\)/i', $html, $inline ) ) {
			foreach ( $inline[1] as $id ) {
				$tags[] = array(
					'id'     => strtoupper( $id ),
					'type'   => 'gtm.js',
					'source' => 'manual',
				);
			}
		}

		return $tags;
	}

	/**
	 * Gissar vilket plugin som lagt in en skripttagg.
	 *
	 * @param string $tag Skripttaggen.
	 * @return string sitekit, monsterinsights, gtm4wp eller manual.
	 */
	private static function guess_tag_source( $tag ) {
		if ( false !== stripos( $tag, 'google_gtagjs' ) ) {
			return 'sitekit';
		}
		if ( false !== stripos( $tag, 'monsterinsights' ) ) {
			return 'monsterinsights';
		}
		if ( false !== stripos( $tag, 'gtm4wp' ) ) {
			return 'gtm4wp';
		}
		return 'manual';
	}

	/**
	 * Läsbar beskrivning av en källa.
	 *
	 * @param string $source Nyckel från guess_tag_source().
	 * @return string
	 */
	private static function source_label( $source ) {
		$labels = array(
			'sitekit'         => __( 'Site Kit', 'cocookie' ),
			'monsterinsights' => __( 'MonsterInsights', 'cocookie' ),
			'gtm4wp'          => __( 'GTM4WP', 'cocookie' ),
			'manual'          => __( 'manuellt inlagd', 'cocookie' ),
		);
		return $labels[ $source ] ?? $labels['manual'];
	}

	/**
	 * Letar efter manuellt inlagda Google-taggar i Astra Custom Layouts och i
	 * det aktiva temats PHP-filer, så att varningen kan peka ut var de sitter.
	 *
	 * @return string[] Läsbara platser.
	 */
	private static function find_manual_tag_locations() {
		global $wpdb;
		$locations = array();

		// Astra Pro: Custom Layouts (post_type astra-advanced-hook). Koden kan
		// ligga i innehållet eller i postmeta beroende på layouttyp.
		if ( post_type_exists( 'astra-advanced-hook' ) ) {
			$like  = '%' . $wpdb->esc_like( 'googletagmanager.com' ) . '%';
			$like2 = '%' . $wpdb->esc_like( "gtag('config'" ) . '%';
			$rows  = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT DISTINCT p.ID, p.post_title FROM {$wpdb->posts} p
					 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
					 WHERE p.post_type = 'astra-advanced-hook' AND p.post_status = 'publish'
					 AND ( p.post_content LIKE %s OR p.post_content LIKE %s OR m.meta_value LIKE %s OR m.meta_value LIKE %s )",
					$like,
					$like2,
					$like,
					$like2
				),
				ARRAY_A
			);
			foreach ( (array) $rows as $row ) {
				/* translators: %s: namnet på en Custom Layout i Astra. */
				$locations[] = sprintf( __( 'Astra Custom Layout "%s"', 'cocookie' ), $row['post_title'] );
			}
		}

		// Temafiler på översta nivån i barntema och huvudtema.
		$dirs = array_unique( array( get_stylesheet_directory(), get_template_directory() ) );
		foreach ( $dirs as $dir ) {
			foreach ( (array) glob( trailingslashit( $dir ) . '*.php' ) as $file ) {
				if ( ! is_readable( $file ) || filesize( $file ) > 512000 ) {
					continue;
				}
				$code = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( false !== $code && ( false !== stripos( $code, 'googletagmanager.com' ) || false !== stripos( $code, "gtag('config'" ) ) ) {
					/* translators: %s: filnamn i temat, t.ex. astra-child/header.php. */
					$locations[] = sprintf( __( 'temafilen %s', 'cocookie' ), basename( $dir ) . '/' . basename( $file ) );
				}
			}
		}

		return $locations;
	}

	/* ================================================================
	 * Kontrollerna
	 * ================================================================ */

	/**
	 * Kör alla kontroller.
	 *
	 * @return array Lista med array( id, level, message, details, action, label ).
	 *               level är "error" eller "warning".
	 */
	public static function get_checks() {
		$checks = array();

		$settings = get_option( 'cocookie_settings', get_option( 'ccm_settings', array() ) );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$cookies    = CoCookie_Categories::get_cookies();
		$all_cats   = CoCookie_Categories::get_all();
		$public     = CoCookie_Categories::get_public_cookies_grouped();
		$active     = CoCookie_Categories::get_active( $public );
		$banner_url = admin_url( 'admin.php?page=cocookie-banner' );
		$cookie_url = admin_url( 'admin.php?page=cocookie-cookies' );

		// 1. Bannerns första lager.
		$custom_text = CoCookie_REST_Config::normalize_banner_text( $settings['banner_text'] ?? '' );
		if ( '' !== $custom_text ) {
			$plain = wp_strip_all_tags( $custom_text );

			$optional = array_filter( $active, function ( $cat ) {
				return ! $cat['is_required'];
			} );
			if ( $optional && ! self::text_mentions_categories( $plain, $optional ) ) {
				$checks[] = array(
					'id'      => 'banner_categories',
					'level'   => 'warning',
					'message' => __( 'Bannerns brödtext nämner inte vilka kategorier av cookies som används.', 'cocookie' ),
					'details' => __( 'PTS kräver att första lagret i bannern berättar vad cookies används till. Nämn kategorierna (t.ex. analys och marknadsföring) eller töm fältet för att använda standardtexten.', 'cocookie' ),
					'action'  => $banner_url,
					'label'   => __( 'Ändra bannertext', 'cocookie' ),
				);
			}

			if ( ! preg_match( '/återkall|dra tillbaka|ändra (ditt|dina|sitt)|withdraw|change your|trække|trekke/iu', $plain ) ) {
				$checks[] = array(
					'id'      => 'banner_withdraw',
					'level'   => 'warning',
					'message' => __( 'Bannerns brödtext nämner inte att samtycket kan återkallas.', 'cocookie' ),
					'details' => __( 'Besökaren ska få veta att samtycket när som helst kan ändras eller återkallas. Lägg till en mening om det eller töm fältet för att använda standardtexten.', 'cocookie' ),
					'action'  => $banner_url,
					'label'   => __( 'Ändra bannertext', 'cocookie' ),
				);
			}
		}

		if ( '' === CoCookie_REST_Config::get_cookie_policy_url( $settings ) ) {
			$checks[] = array(
				'id'      => 'policy_link',
				'level'   => 'error',
				'message' => __( 'Bannern länkar inte till någon cookiepolicy.', 'cocookie' ),
				'details' => __( 'Publicera cookiepolicyn under Policyer, eller välj en sida eller adress under Banner → Länk till cookiepolicy.', 'cocookie' ),
				'action'  => admin_url( 'admin.php?page=cocookie-policies' ),
				'label'   => __( 'Gå till Policyer', 'cocookie' ),
			);
		}

		// 2. Kategorier som visas i bannern utan att ha några cookies.
		foreach ( $active as $cat ) {
			if ( $cat['is_required'] || ! empty( $public[ $cat['id'] ] ) ) {
				continue;
			}
			$checks[] = array(
				'id'      => 'empty_category_' . $cat['slug'],
				'level'   => 'warning',
				/* translators: %s: kategorins namn. */
				'message' => sprintf( __( 'Kategorin %s saknar cookies – besökare tillfrågas om samtycke till något som inte används.', 'cocookie' ), $cat['title'] ),
				'details' => __( 'Kategorin visas ändå eftersom skript eller inbäddningar på sajten är märkta med den. Skanna sajten och registrera deras cookies, eller ta bort märkningen om skriptet inte behövs.', 'cocookie' ),
				'action'  => $cookie_url,
				'label'   => __( 'Gå till Cookies', 'cocookie' ),
			);
		}

		// 3. Registerposter som inte är besökarcookies.
		$admin_only = array();
		foreach ( $cookies as $cookie ) {
			if ( CoCookie_REST_Scanner::is_admin_only_cookie( $cookie['name'] ) ) {
				$admin_only[] = $cookie['name'];
			}
		}
		if ( $admin_only ) {
			$checks[] = array(
				'id'      => 'admin_cookies',
				'level'   => 'error',
				/* translators: %d: antal poster. */
				'message' => sprintf( _n( '%d post i registret är en inloggnings- eller admincookie eller webbläsarlagring.', '%d poster i registret är inloggnings- eller admincookies eller webbläsarlagring.', count( $admin_only ), 'cocookie' ), count( $admin_only ) ),
				'details' => __( 'Vanliga besökare får inte dessa, och namn som wp-settings-4 innehåller en användares ID. De visas inte längre publikt, men bör tas bort ur registret.', 'cocookie' ),
				'names'   => $admin_only,
				'remove'  => true,
			);
		}

		// 4. Okänt syfte.
		$unknown = array();
		foreach ( $cookies as $cookie ) {
			if ( ! CoCookie_REST_Scanner::is_admin_only_cookie( $cookie['name'] ) && CoCookie_Cookie_Patterns::is_unknown_purpose( $cookie['purpose'] ) ) {
				$unknown[] = $cookie['name'];
			}
		}
		if ( $unknown ) {
			$checks[] = array(
				'id'      => 'unknown_purpose',
				'level'   => 'warning',
				/* translators: %d: antal cookies. */
				'message' => sprintf( _n( '%d cookie saknar beskrivet syfte.', '%d cookies saknar beskrivet syfte.', count( $unknown ), 'cocookie' ), count( $unknown ) ),
				'details' => __( 'Syftet visas som ett streck för besökare tills du har skrivit in det. Ta reda på vad cookien gör och fyll i leverantör och syfte.', 'cocookie' ),
				'names'   => $unknown,
				'action'  => $cookie_url,
				'label'   => __( 'Gå till Cookies', 'cocookie' ),
			);
		}

		// 5. Google Analytics.
		$checks = array_merge( $checks, self::get_google_checks( $cookies ) );

		// 6. Policygeneratorn.
		if ( class_exists( 'CCM_Policy_Generator' ) && ! CCM_Policy_Generator::has_contact_email() ) {
			$checks[] = array(
				'id'      => 'policy_email',
				'level'   => 'warning',
				'message' => __( 'E-postadress saknas i företagsinformationen.', 'cocookie' ),
				'details' => __( 'Policyerna kan inte skapas eller uppdateras utan en kontaktadress.', 'cocookie' ),
				'action'  => admin_url( 'admin.php?page=cocookie-policies' ),
				'label'   => __( 'Gå till Policyer', 'cocookie' ),
			);
		}

		/**
		 * Filter: lägg till eller ta bort compliance-kontroller.
		 *
		 * @param array $checks Lista med kontroller.
		 */
		return apply_filters( 'cocookie_compliance_checks', $checks );
	}

	/**
	 * Kontrollerna av Google-taggar. Bygger på den senaste sajtkontrollen.
	 *
	 * @param array $cookies Registrets cookies.
	 * @return array
	 */
	private static function get_google_checks( $cookies ) {
		$checks    = array();
		$site      = self::get_site_check();
		$check_url = admin_url( 'admin.php?page=cocookie-compliance&tab=checks' );

		if ( empty( $site['checked_at'] ) ) {
			return $checks;
		}

		if ( ! empty( $site['error'] ) ) {
			$checks[] = array(
				'id'      => 'site_check_error',
				'level'   => 'warning',
				'message' => __( 'Sajtkontrollen kunde inte hämta startsidan, så Google-taggarna har inte kontrollerats.', 'cocookie' ),
				'details' => $site['error'],
			);
			return $checks;
		}

		$ua_ids = (array) ( $site['ua_ids'] ?? array() );
		if ( $ua_ids ) {
			$checks[] = array(
				'id'      => 'ua_tag',
				'level'   => 'error',
				/* translators: %s: ett eller flera UA-ID:n. */
				'message' => sprintf( __( 'Sajten laddar en Universal Analytics-tagg (%s).', 'cocookie' ), implode( ', ', $ua_ids ) ),
				'details' => __( 'Universal Analytics är nedlagt sedan juli 2024 och samlar inte längre in data. Ta bort taggen och använd Google Analytics 4 i stället.', 'cocookie' ),
			);
		}

		// UA-cookies i registret utan någon UA-tagg på sajten.
		$ua_cookies = array();
		foreach ( $cookies as $cookie ) {
			if ( preg_match( '/^(_gid|_gat_gtag_UA_.*)$/', $cookie['name'] ) ) {
				$ua_cookies[] = $cookie['name'];
			}
		}
		if ( $ua_cookies && ! $ua_ids ) {
			$checks[] = array(
				'id'      => 'ua_cookies',
				'level'   => 'warning',
				/* translators: %s: cookienamn. */
				'message' => sprintf( __( 'Registret innehåller Universal Analytics-cookies (%s), men ingen UA-tagg laddas.', 'cocookie' ), implode( ', ', $ua_cookies ) ),
				'details' => __( 'Google Analytics 4 sätter bara _ga och _ga_<ID>. Ta bort de gamla cookierna ur registret så att cookiepolicyn stämmer.', 'cocookie' ),
				'names'   => $ua_cookies,
				'action'  => admin_url( 'admin.php?page=cocookie-cookies' ),
				'label'   => __( 'Gå till Cookies', 'cocookie' ),
			);
		}

		// Parallella Google-taggar.
		$tags = (array) ( $site['google_tags'] ?? array() );
		$ids  = array_count_values( wp_list_pluck( $tags, 'id' ) );
		$dups = array_keys( array_filter( $ids, function ( $n ) {
			return $n > 1;
		} ) );

		if ( $dups || count( $tags ) > 1 ) {
			$descriptions = array();
			foreach ( $tags as $tag ) {
				$descriptions[] = sprintf( '%1$s (%2$s, %3$s)', $tag['id'], $tag['type'], self::source_label( $tag['source'] ) );
			}

			$details = $dups
				/* translators: %s: Google-ID:n. */
				? sprintf( __( 'Samma tagg laddas mer än en gång (%s), så varje sidvisning kan räknas dubbelt.', 'cocookie' ), implode( ', ', $dups ) )
				: __( 'Flera Google-taggar laddas parallellt. Kontrollera att alla behövs; oftast ska en tagg räcka.', 'cocookie' );

			if ( in_array( 'manual', wp_list_pluck( $tags, 'source' ), true ) ) {
				$locations = self::find_manual_tag_locations();
				if ( $locations ) {
					/* translators: %s: platser där taggen hittades. */
					$details .= ' ' . sprintf( __( 'Manuell tagg hittad i: %s.', 'cocookie' ), implode( ', ', $locations ) );
				} else {
					$details .= ' ' . __( 'Den manuella taggen kan ligga i en Astra Custom Layout, i en temafil (t.ex. header.php) eller i ett plugin för kodsnuttar.', 'cocookie' );
				}
			}

			$checks[] = array(
				'id'      => 'duplicate_google_tags',
				'level'   => 'warning',
				/* translators: %s: lista med taggar. */
				'message' => sprintf( __( 'Flera Google-taggar laddas: %s.', 'cocookie' ), implode( '; ', $descriptions ) ),
				'details' => $details,
				'action'  => $check_url,
				'label'   => __( 'Kör kontrollen igen', 'cocookie' ),
			);
		}

		return $checks;
	}

	/**
	 * Nämner texten någon av kategorierna? Jämför med kategoriernas namn och
	 * med vanliga ord för de inbyggda kategorierna.
	 *
	 * @param string $text       Brödtext utan HTML.
	 * @param array  $categories Valfria kategorier.
	 * @return bool
	 */
	private static function text_mentions_categories( $text, $categories ) {
		$words = array(
			'analytics'   => array( 'analys', 'statistik', 'analytics', 'mät' ),
			'marketing'   => array( 'marknadsför', 'annons', 'marketing', 'reklam', 'markedsfør' ),
			'preferences' => array( 'inställning', 'preferens', 'preference' ),
			'functional'  => array( 'funktion', 'functional' ),
		);

		foreach ( $categories as $cat ) {
			$needles   = $words[ $cat['slug'] ] ?? array();
			$needles[] = $cat['title'];
			foreach ( $needles as $needle ) {
				if ( '' !== $needle && preg_match( '/' . preg_quote( $needle, '/' ) . '/iu', $text ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Poäng för dashboarden: avdrag per fel och varning, aldrig under 0.
	 *
	 * @param int   $score  Poäng innan avdrag.
	 * @param array $checks Resultat från get_checks().
	 * @return int
	 */
	public static function apply_penalties( $score, $checks ) {
		foreach ( $checks as $check ) {
			$score -= 'error' === $check['level'] ? self::PENALTY_ERROR : self::PENALTY_WARNING;
		}
		return max( 0, (int) $score );
	}

	/* ================================================================
	 * Admin-åtgärder
	 * ================================================================ */

	/**
	 * Kör sajtkontrollen på begäran från fliken Kontroller.
	 */
	public static function handle_run_site_check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Du har inte behörighet att göra detta.', 'cocookie' ) );
		}
		check_admin_referer( 'cocookie_run_site_check' );

		self::run_site_check();

		wp_safe_redirect( admin_url( 'admin.php?page=cocookie-compliance&tab=checks&msg=checked' ) );
		exit;
	}

	/**
	 * Tar bort inloggnings- och admincookies ur registret.
	 */
	public static function handle_remove_admin_cookies() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Du har inte behörighet att göra detta.', 'cocookie' ) );
		}
		check_admin_referer( 'cocookie_remove_admin_cookies' );

		$removed = 0;
		foreach ( CoCookie_Categories::get_cookies() as $cookie ) {
			if ( CoCookie_REST_Scanner::is_admin_only_cookie( $cookie['name'] ) && CoCookie_Categories::delete_cookie( (int) $cookie['id'] ) ) {
				$removed++;
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=cocookie-compliance&tab=checks&msg=removed&n=' . $removed ) );
		exit;
	}
}
