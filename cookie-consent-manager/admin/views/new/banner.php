<?php
/**
 * Banner-inställningar.
 *
 * @package CoCookie
 * @var array $data Controller data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$s      = $data['s'];
$msg    = isset( $_GET['msg'] ) ? sanitize_text_field( $_GET['msg'] ) : '';
$design = CoCookie_REST_Config::get_banner_design( $s );

// Värden som förhandsvisningens JS behöver för att räkna ut klasser och mått.
$layout_options = CoCookie_REST_Config::get_layout_options();
$radius_options = CoCookie_REST_Config::get_radius_options();
$shape_options  = CoCookie_REST_Config::get_button_shape_options();
$preview_data   = array(
	'floating' => wp_list_pluck( $layout_options, 'floating' ),
	'radius'   => wp_list_pluck( $radius_options, 'value' ),
	'shape'    => wp_list_pluck( $shape_options, 'value' ),
	'themes'   => wp_list_pluck( $data['themes'], 'values' ),
);

// Den flytande knappens delar: ikonernas SVG-kod, vilka stilar som visar
// text och texterna själva.
$float_icon_options = CoCookie_REST_Config::get_float_icon_options();
$preview_data['icons'] = array();
foreach ( array_keys( $float_icon_options ) as $icon_key ) {
	$preview_data['icons'][ $icon_key ] = CoCookie_REST_Config::get_float_icon_svg( $icon_key );
}
$preview_data['floatText'] = CoCookie_REST_Config::get_float_text_styles();
// Standardtexten och cookiepolicy-länken i förhandsvisningen.
$company_info          = CCM_Policy_Generator::get_company_info();
$policy_page_id        = absint( $company_info['cookie_page_id'] );
$policy_page_published = $policy_page_id && 'publish' === get_post_status( $policy_page_id );
$default_text          = CoCookie_REST_Config::get_admin_default_banner_text();
$preview_data['defaultText']     = $default_text;
$preview_data['cookieLinkText']  = __( 'Läs vår cookiepolicy', 'cocookie' );
$preview_data['hasCookiePolicy'] = '' !== CoCookie_REST_Config::get_cookie_policy_url( array_merge( $s, array( 'cookie_policy_link' => true ) ) );

$preview_data['labels']    = array(
	'short' => __( 'Cookies', 'cocookie' ),
	'long'  => __( 'Cookie-inställningar', 'cocookie' ),
);
?>

<!-- Sidhuvud -->
<div class="cocookie-page-header">
	<div class="cocookie-page-header__title">
		<div class="cocookie-page-header__icon">
			<span class="dashicons dashicons-admin-appearance"></span>
		</div>
		<div class="cocookie-page-header__text">
			<h1><?php esc_html_e( 'Banner-inställningar', 'cocookie' ); ?></h1>
			<p><?php esc_html_e( 'Anpassa utseende och texter för din cookie-consent-banner.', 'cocookie' ); ?></p>
		</div>
	</div>
</div>

<?php if ( 'saved' === $msg ) : ?>
	<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Inställningar sparade.', 'cocookie' ); ?></p></div>
<?php endif; ?>

<div class="cocookie-banner-editor">
<form method="post" id="cocookie-banner-form" class="cocookie-banner-editor__form">
	<?php wp_nonce_field( 'cocookie_banner_action' ); ?>

	<!-- Sektionen Texter -->
	<div class="cocookie-settings-section">
		<div class="cocookie-settings-section__header">
			<span class="dashicons dashicons-editor-textcolor"></span>
			<h2><?php esc_html_e( 'Texter', 'cocookie' ); ?></h2>
		</div>
		<div class="cocookie-settings-section__body">
			<table class="form-table">
				<tr>
					<th><label for="banner_language"><?php esc_html_e( 'Bannerns språk', 'cocookie' ); ?></label></th>
					<td>
						<select id="banner_language" name="banner_language">
							<option value="auto" <?php selected( $s['banner_language'], 'auto' ); ?>><?php esc_html_e( 'Följ sidans språk', 'cocookie' ); ?></option>
							<?php foreach ( CoCookie_REST_Config::get_language_options() as $code => $name ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['banner_language'], $code ); ?>><?php echo esc_html( $name ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Styr flikar, kategorier, detaljvyn och "Om cookies". "Följ sidans språk" använder sidans språk från WordPress, Polylang, WPML eller Coscribe, och visar engelska när det saknas översättning för språket. Egna texter i fälten nedan visas alltid som de är skrivna.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="banner_title"><?php esc_html_e( 'Titel', 'cocookie' ); ?></label></th>
					<td>
						<input type="text" id="banner_title" name="banner_title" value="<?php echo esc_attr( $s['banner_title'] ); ?>" class="regular-text">
						<p class="description"><?php esc_html_e( 'Visas som rubrik i cookie-bannern.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="banner_text"><?php esc_html_e( 'Brödtext', 'cocookie' ); ?></label></th>
					<td>
						<textarea id="banner_text" name="banner_text" rows="4" class="large-text" placeholder="<?php echo esc_attr( $default_text ); ?>"><?php echo esc_textarea( CoCookie_REST_Config::normalize_banner_text( $s['banner_text'] ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Lämna tomt för att använda standardtexten (visas ovan i grått). Den nämner automatiskt de kategorier sajten använder och rätten att återkalla samtycket, och översätts till bannerns språk. Skriver du en egen text ska den nämna samma saker.', 'cocookie' ); ?></p>
						<p class="description"><?php esc_html_e( 'Tillåten HTML: <a href="…">, <strong>, <em> och <br>.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="cookie_policy_link"><?php esc_html_e( 'Länk till cookiepolicy', 'cocookie' ); ?></label></th>
					<td>
						<label>
							<input type="checkbox" id="cookie_policy_link" name="cookie_policy_link" value="1" <?php checked( ! empty( $s['cookie_policy_link'] ) ); ?>>
							<?php esc_html_e( 'Visa en länk till cookiepolicyn efter brödtexten', 'cocookie' ); ?>
						</label>
						<p class="description">
							<?php if ( $policy_page_published ) : ?>
								<?php
								printf(
									/* translators: %s: sidans titel. */
									esc_html__( 'Länken går till cookiepolicyn från Policyer: %s. Sidval och adress nedan används bara om den sidan avpubliceras.', 'cocookie' ),
									esc_html( get_the_title( $policy_page_id ) )
								);
								?>
							<?php else : ?>
								<?php esc_html_e( 'Ingen publicerad cookiepolicy finns under Policyer. Välj en sida eller ange en adress nedan.', 'cocookie' ); ?>
							<?php endif; ?>
						</p>
					</td>
				</tr>
				<tr class="cocookie-cookie-policy-field">
					<th><label for="cookie_policy_link_text"><?php esc_html_e( 'Länktext', 'cocookie' ); ?></label></th>
					<td><input type="text" id="cookie_policy_link_text" name="cookie_policy_link_text" value="<?php echo esc_attr( $s['cookie_policy_link_text'] ); ?>" class="regular-text"></td>
				</tr>
				<tr class="cocookie-cookie-policy-field">
					<th><label for="cookie_policy_page_id"><?php esc_html_e( 'Sida för cookiepolicy', 'cocookie' ); ?></label></th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'cookie_policy_page_id',
								'id'                => 'cookie_policy_page_id',
								'selected'          => absint( $s['cookie_policy_page_id'] ),
								'show_option_none'  => esc_html__( '— Ingen vald —', 'cocookie' ),
								'option_none_value' => '0',
								'post_status'       => 'publish',
							)
						);
						?>
					</td>
				</tr>
				<tr class="cocookie-cookie-policy-field">
					<th><label for="cookie_policy_url"><?php esc_html_e( 'Eller adress', 'cocookie' ); ?></label></th>
					<td>
						<input type="url" id="cookie_policy_url" name="cookie_policy_url" value="<?php echo esc_attr( $s['cookie_policy_url'] ); ?>" class="regular-text" placeholder="https://">
						<p class="description"><?php esc_html_e( 'Används om ingen sida är vald, till exempel när cookiepolicyn ligger på en annan webbplats.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="accept_all_text"><?php esc_html_e( 'Acceptera-knapp', 'cocookie' ); ?></label></th>
					<td><input type="text" id="accept_all_text" name="accept_all_text" value="<?php echo esc_attr( $s['accept_all_text'] ); ?>" class="regular-text"></td>
				</tr>
				<tr>
					<th><label for="reject_all_text"><?php esc_html_e( 'Avvisa-knapp', 'cocookie' ); ?></label></th>
					<td><input type="text" id="reject_all_text" name="reject_all_text" value="<?php echo esc_attr( $s['reject_all_text'] ); ?>" class="regular-text"></td>
				</tr>
				<tr>
					<th><label for="save_text"><?php esc_html_e( 'Spara val-knapp', 'cocookie' ); ?></label></th>
					<td>
						<input type="text" id="save_text" name="save_text" value="<?php echo esc_attr( $s['save_text'] ); ?>" class="regular-text">
						<p class="description"><?php esc_html_e( 'Visas i inställnings-panelen när användaren sparar sitt val.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="settings_text"><?php esc_html_e( 'Inställnings-knapp', 'cocookie' ); ?></label></th>
					<td>
						<input type="text" id="settings_text" name="settings_text" value="<?php echo esc_attr( $s['settings_text'] ); ?>" class="regular-text">
						<p class="description"><?php esc_html_e( 'Länk som öppnar den detaljerade inställnings-panelen.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="float_button_enabled"><?php esc_html_e( 'Flytande cookie-knapp', 'cocookie' ); ?></label></th>
					<td>
						<label>
							<input type="checkbox" id="float_button_enabled" name="float_button_enabled" value="1" <?php checked( ! empty( $s['float_button_enabled'] ) ); ?>>
							<?php esc_html_e( 'Visa den flytande cookie-knappen i sidans hörn', 'cocookie' ); ?>
						</label>
						<p class="description">
							<?php esc_html_e( 'Besökare måste alltid kunna ändra sitt samtycke i efterhand. Stänger du av den flytande knappen ansvarar du för att i stället lägga in knappen med kortkoden [cocookie_settings] på en sida som nås från hela webbplatsen, till exempel cookie-policyn länkad i sidfoten.', 'cocookie' ); ?>
						</p>
						<p class="description">
							<?php esc_html_e( 'Du kan också sätta klassen cocookie-open-settings på en egen knapp, eller låta en meny- eller knapplänk peka på #cookie-installningar.', 'cocookie' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th><label for="google_consent_enabled"><?php esc_html_e( 'Googles samtyckeslänk', 'cocookie' ); ?></label></th>
					<td>
						<label>
							<input type="checkbox" id="google_consent_enabled" name="google_consent_enabled" value="1" <?php checked( ! empty( $s['google_consent_enabled'] ) ); ?>>
							<?php esc_html_e( 'Visa länk till Googles hantering av personuppgifter i bannern', 'cocookie' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Aktivera om sajten använder Googles annonstjänster (Google Ads, AdSense). Länken pekar på business.safety.google/privacy och krävs av Googles EU-policy för användarsamtycke.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr class="cocookie-google-field">
					<th><label for="google_consent_intro"><?php esc_html_e( 'Google – inledande text', 'cocookie' ); ?></label></th>
					<td>
						<input type="text" id="google_consent_intro" name="google_consent_intro" value="<?php echo esc_attr( $s['google_consent_intro'] ); ?>" class="regular-text">
					</td>
				</tr>
				<tr class="cocookie-google-field">
					<th><label for="google_consent_link_text"><?php esc_html_e( 'Google – länktext', 'cocookie' ); ?></label></th>
					<td>
						<input type="text" id="google_consent_link_text" name="google_consent_link_text" value="<?php echo esc_attr( $s['google_consent_link_text'] ); ?>" class="regular-text">
					</td>
				</tr>
			</table>
		</div>
	</div>

	<!-- Sektionen Utseende -->
	<div class="cocookie-settings-section">
		<div class="cocookie-settings-section__header">
			<span class="dashicons dashicons-art"></span>
			<h2><?php esc_html_e( 'Utseende', 'cocookie' ); ?></h2>
		</div>
		<div class="cocookie-settings-section__body">
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Färdiga teman', 'cocookie' ); ?></th>
					<td>
						<div class="cocookie-theme-picker">
							<?php foreach ( $data['themes'] as $key => $theme ) : ?>
								<button type="button" class="cocookie-theme-picker__btn" data-cocookie-theme="<?php echo esc_attr( $key ); ?>">
									<span class="cocookie-theme-picker__swatch" aria-hidden="true">
										<span style="background:<?php echo esc_attr( $theme['values']['banner_bg_color'] ); ?>"></span>
										<span style="background:<?php echo esc_attr( $theme['values']['primary_color'] ); ?>"></span>
										<span style="background:<?php echo esc_attr( $theme['values']['reject_bg_color'] ); ?>"></span>
									</span>
									<?php echo esc_html( $theme['label'] ); ?>
								</button>
							<?php endforeach; ?>
						</div>
						<p class="description"><?php esc_html_e( 'Ett tema fyller i färger, hörn, skugga, ram och knappform. Du kan justera allt efteråt. Inget sparas förrän du klickar på Spara inställningar.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="position"><?php esc_html_e( 'Layout', 'cocookie' ); ?></label></th>
					<td>
						<select id="position" name="position">
							<?php foreach ( $layout_options as $key => $layout ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $design['layout'], $key ); ?>><?php echo esc_html( $layout['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Var på skärmen bannern visas och hur stor den är. På mobil visas kort och hörnrutor längs nederkanten.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="content_layout"><?php esc_html_e( 'Uppställning', 'cocookie' ); ?></label></th>
					<td>
						<select id="content_layout" name="content_layout">
							<?php foreach ( CoCookie_REST_Config::get_content_layout_options() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['content_layout'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Var loggan står och hur mycket plats bannern tar. Kompakt rad lägger logga, text och knappar på en rad och visar flikarna först när besökaren klickar på Inställningar. Den passar bäst i de breda layouterna. På mobil döljs loggan i alla uppställningar.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="banner_radius"><?php esc_html_e( 'Hörn', 'cocookie' ); ?></label></th>
					<td>
						<select id="banner_radius" name="banner_radius">
							<?php foreach ( $radius_options as $key => $option ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['banner_radius'], $key ); ?>><?php echo esc_html( $option['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Gäller kort, hörnrutor och modal. En bar i full bredd har alltid raka hörn.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="banner_shadow"><?php esc_html_e( 'Skugga', 'cocookie' ); ?></label></th>
					<td>
						<select id="banner_shadow" name="banner_shadow">
							<?php foreach ( CoCookie_REST_Config::get_shadow_options() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['banner_shadow'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th><label for="banner_border"><?php esc_html_e( 'Ram', 'cocookie' ); ?></label></th>
					<td>
						<label>
							<input type="checkbox" id="banner_border" name="banner_border" value="1" <?php checked( ! empty( $s['banner_border'] ) ); ?>>
							<?php esc_html_e( 'Visa en tunn ram runt bannern', 'cocookie' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th><label for="button_shape"><?php esc_html_e( 'Knappform', 'cocookie' ); ?></label></th>
					<td>
						<select id="button_shape" name="button_shape">
							<?php foreach ( $shape_options as $key => $option ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['button_shape'], $key ); ?>><?php echo esc_html( $option['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th><label for="float_style"><?php esc_html_e( 'Cookie-knappens stil', 'cocookie' ); ?></label></th>
					<td>
						<select id="float_style" name="float_style">
							<?php foreach ( CoCookie_REST_Config::get_float_style_options() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $design['float_style'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php // Fylls i av cocookie-banner-preview.js. ?>
						<div class="cocookie-float-preview" aria-hidden="true">
							<span id="cocookie-preview-float" class="<?php echo esc_attr( $design['float_classes'] ); ?>"></span>
						</div>
						<p class="description"><?php esc_html_e( 'Den flytande knappen som visas när besökaren har gjort sitt val. Rutan visar den i verklig storlek. De ritade stilarna följer bannerns färger och knappform. Statuspricken är fylld när allt är godkänt, halv vid eget val och en tom ring vid bara nödvändiga.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="float_icon"><?php esc_html_e( 'Cookie-knappens ikon', 'cocookie' ); ?></label></th>
					<td>
						<select id="float_icon" name="float_icon">
							<?php foreach ( $float_icon_options as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $design['float_icon'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Gäller de ritade stilarna. En egen bild under Cookie-ikon längre ner ersätter den ritade ikonen.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="float_side"><?php esc_html_e( 'Cookie-knappens sida', 'cocookie' ); ?></label></th>
					<td>
						<select id="float_side" name="float_side">
							<?php foreach ( CoCookie_REST_Config::get_float_side_options() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['float_side'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Välj den sida där knappen inte krockar med chatt eller andra flytande knappar.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Färger', 'cocookie' ); ?></th>
					<td>
						<div class="cocookie-color-grid">
							<div class="cocookie-color-pair">
								<label for="banner_bg_color"><?php esc_html_e( 'Bakgrund', 'cocookie' ); ?></label>
								<input type="color" id="banner_bg_color" name="banner_bg_color" value="<?php echo esc_attr( $s['banner_bg_color'] ); ?>">
							</div>
							<div class="cocookie-color-pair">
								<label for="banner_text_color"><?php esc_html_e( 'Text', 'cocookie' ); ?></label>
								<input type="color" id="banner_text_color" name="banner_text_color" value="<?php echo esc_attr( $s['banner_text_color'] ); ?>">
							</div>
							<div class="cocookie-color-pair">
								<label for="primary_color"><?php esc_html_e( 'Acceptera-knapp', 'cocookie' ); ?></label>
								<input type="color" id="primary_color" name="primary_color" value="<?php echo esc_attr( $s['primary_color'] ); ?>">
							</div>
							<div class="cocookie-color-pair">
								<label for="primary_text_color"><?php esc_html_e( 'Acceptera-text', 'cocookie' ); ?></label>
								<input type="color" id="primary_text_color" name="primary_text_color" value="<?php echo esc_attr( $s['primary_text_color'] ); ?>">
							</div>
							<div class="cocookie-color-pair">
								<label for="reject_bg_color"><?php esc_html_e( 'Avvisa-knapp', 'cocookie' ); ?></label>
								<input type="color" id="reject_bg_color" name="reject_bg_color" value="<?php echo esc_attr( $s['reject_bg_color'] ); ?>">
							</div>
							<div class="cocookie-color-pair">
								<label for="reject_text_color"><?php esc_html_e( 'Avvisa-text', 'cocookie' ); ?></label>
								<input type="color" id="reject_text_color" name="reject_text_color" value="<?php echo esc_attr( $s['reject_text_color'] ); ?>">
							</div>
						</div>
					</td>
				</tr>
				<tr>
					<th><label for="logo_url"><?php esc_html_e( 'Logotyp', 'cocookie' ); ?></label></th>
					<td>
						<div class="cocookie-media-field">
							<input type="hidden" id="logo_url" name="logo_url" value="<?php echo esc_attr( $s['logo_url'] ); ?>">
							<button type="button" id="cocookie-upload-logo" class="button">
								<span class="dashicons dashicons-upload" style="vertical-align:middle;font-size:15px;width:15px;height:15px;margin-right:4px;"></span>
								<?php esc_html_e( 'Välj bild', 'cocookie' ); ?>
							</button>
							<button type="button" id="cocookie-remove-logo" class="button" <?php echo empty( $s['logo_url'] ) ? 'style="display:none;"' : ''; ?>>
								<?php esc_html_e( 'Ta bort', 'cocookie' ); ?>
							</button>
							<div id="cocookie-logo-preview" class="cocookie-media-preview">
								<?php if ( ! empty( $s['logo_url'] ) ) : ?>
									<img src="<?php echo esc_url( $s['logo_url'] ); ?>" alt="">
								<?php endif; ?>
							</div>
						</div>
						<p class="description"><?php esc_html_e( 'Visas i bannern. Platsen väljs under Uppställning. Rekommenderad höjd: 40px.', 'cocookie' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="cookie_icon"><?php esc_html_e( 'Cookie-ikon', 'cocookie' ); ?></label></th>
					<td>
						<div class="cocookie-media-field">
							<input type="hidden" id="cookie_icon" name="cookie_icon" value="<?php echo esc_attr( $s['cookie_icon'] ); ?>">
							<button type="button" id="cocookie-upload-icon" class="button">
								<span class="dashicons dashicons-upload" style="vertical-align:middle;font-size:15px;width:15px;height:15px;margin-right:4px;"></span>
								<?php esc_html_e( 'Välj ikon', 'cocookie' ); ?>
							</button>
							<button type="button" id="cocookie-remove-icon" class="button" <?php echo empty( $s['cookie_icon'] ) ? 'style="display:none;"' : ''; ?>>
								<?php esc_html_e( 'Ta bort', 'cocookie' ); ?>
							</button>
							<div id="cocookie-icon-preview" class="cocookie-media-preview">
								<?php if ( ! empty( $s['cookie_icon'] ) ) : ?>
									<img src="<?php echo esc_url( $s['cookie_icon'] ); ?>" alt="" style="max-height:40px;">
								<?php endif; ?>
							</div>
						</div>
						<p class="description"><?php esc_html_e( 'Egen bild på den flytande cookie-knappen. Ersätter emojin eller den ritade ikonen. Rekommenderat: 32×32px SVG.', 'cocookie' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
	</div>

	<!-- Sektionen Övrigt -->
	<div class="cocookie-settings-section">
		<div class="cocookie-settings-section__header">
			<span class="dashicons dashicons-admin-settings"></span>
			<h2><?php esc_html_e( 'Övrigt', 'cocookie' ); ?></h2>
		</div>
		<div class="cocookie-settings-section__body">
			<table class="form-table">
				<tr>
					<th><label for="cookie_lifetime"><?php esc_html_e( 'Cookie-livslängd (dagar)', 'cocookie' ); ?></label></th>
					<td>
						<input type="number" id="cookie_lifetime" name="cookie_lifetime" value="<?php echo esc_attr( $s['cookie_lifetime'] ); ?>" min="1" max="395" class="small-text">
						<p class="description"><?php esc_html_e( 'Hur länge samtycket sparas. Max 395 dagar enligt EDPB-riktlinjerna (~13 månader).', 'cocookie' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
	</div>

	<script>
		( function () {
			// Visa/dölj Google-textfälten beroende på kryssrutans läge
			var toggle = document.getElementById( 'google_consent_enabled' );
			var rows   = document.querySelectorAll( '.cocookie-google-field' );
			if ( ! toggle ) {
				return;
			}
			function sync() {
				rows.forEach( function ( row ) {
					row.style.display = toggle.checked ? '' : 'none';
				} );
			}
			toggle.addEventListener( 'change', sync );
			sync();
		} )();
	</script>

	<?php submit_button( __( 'Spara inställningar', 'cocookie' ), 'primary', 'cocookie_save_banner' ); ?>

</form>

<!-- Förhandsvisning. Följer formuläret live via cocookie-banner-preview.js. -->
<aside class="cocookie-banner-editor__preview" aria-label="<?php esc_attr_e( 'Förhandsvisning', 'cocookie' ); ?>">
	<div class="cocookie-preview">
		<div class="cocookie-preview__header">
			<strong><?php esc_html_e( 'Förhandsvisning', 'cocookie' ); ?></strong>
			<span><?php esc_html_e( 'Så här ser bannern ut på en dator', 'cocookie' ); ?></span>
		</div>
		<div class="cocookie-preview__viewport" id="cocookie-preview-viewport">
			<div class="cocookie-preview__stage" id="cocookie-preview-stage" aria-hidden="true" inert>
				<div class="cocookie-preview__page">
					<div class="cocookie-preview__nav"><span></span><span></span><span></span><span></span></div>
					<div class="cocookie-preview__hero"></div>
					<div class="cocookie-preview__lines"><span></span><span></span><span></span><span></span></div>
				</div>
				<div id="cocookie-preview-banner"
					class="<?php echo esc_attr( $design['classes'] ); ?>"
					data-preview="<?php echo esc_attr( wp_json_encode( $preview_data ) ); ?>"
					style="--cocookie-bg: <?php echo esc_attr( $s['banner_bg_color'] ); ?>;
						--cocookie-text: <?php echo esc_attr( $s['banner_text_color'] ); ?>;
						--cocookie-accent: <?php echo esc_attr( $s['primary_color'] ); ?>;
						--cocookie-accent-text: <?php echo esc_attr( $s['primary_text_color'] ); ?>;
						--cocookie-reject-bg: <?php echo esc_attr( $s['reject_bg_color'] ); ?>;
						--cocookie-reject-text: <?php echo esc_attr( $s['reject_text_color'] ); ?>;
						--cocookie-radius: <?php echo esc_attr( $design['radius'] ); ?>;
						--cocookie-btn-radius: <?php echo esc_attr( $design['button_radius'] ); ?>;">
					<?php // Visas bara i modalläget, via CSS. ?>
					<div class="cocookie-banner__overlay"></div>
					<div class="cocookie-banner__inner">
						<img class="cocookie-banner__logo" data-preview-logo src="<?php echo esc_url( $s['logo_url'] ); ?>" alt="" <?php echo empty( $s['logo_url'] ) ? 'hidden' : ''; ?>>
						<div class="cocookie-banner__tabs">
							<span class="cocookie-banner__tab cocookie-banner__tab--active"><?php esc_html_e( 'Samtycke', 'cocookie' ); ?></span>
							<span class="cocookie-banner__tab"><?php esc_html_e( 'Detaljer', 'cocookie' ); ?></span>
							<span class="cocookie-banner__tab"><?php esc_html_e( 'Om cookies', 'cocookie' ); ?></span>
						</div>
						<div class="cocookie-banner__panel" data-cocookie-panel="consent">
							<p class="cocookie-banner__title" data-preview-text="banner_title"><?php echo esc_html( $s['banner_title'] ); ?></p>
							<p class="cocookie-banner__text">
								<span data-preview-html="banner_text"><?php echo wp_kses( '' !== CoCookie_REST_Config::normalize_banner_text( $s['banner_text'] ) ? CoCookie_REST_Config::normalize_banner_text( $s['banner_text'] ) : $default_text, CoCookie_REST_Config::get_banner_text_allowed_html() ); ?></span>
								<span class="cocookie-banner__policy-link" data-preview-cookie-link <?php echo ( empty( $s['cookie_policy_link'] ) || ! $preview_data['hasCookiePolicy'] ) ? 'hidden' : ''; ?>><?php echo esc_html( $s['cookie_policy_link_text'] ); ?></span>
								<span class="cocookie-banner__policy-link"><?php esc_html_e( 'Läs vår integritetspolicy.', 'cocookie' ); ?></span>
							</p>
							<p class="cocookie-banner__google" data-preview-google <?php echo empty( $s['google_consent_enabled'] ) ? 'hidden' : ''; ?>>
								<span data-preview-text="google_consent_intro"><?php echo esc_html( $s['google_consent_intro'] ); ?></span>
								<span class="cocookie-banner__google-link" data-preview-text="google_consent_link_text"><?php echo esc_html( $s['google_consent_link_text'] ); ?></span>
							</p>
						</div>
						<div class="cocookie-banner__buttons">
							<span class="cocookie-btn cocookie-btn--accept" data-preview-text="accept_all_text"><?php echo esc_html( $s['accept_all_text'] ); ?></span>
							<span class="cocookie-btn cocookie-btn--reject" data-preview-text="reject_all_text"><?php echo esc_html( $s['reject_all_text'] ); ?></span>
							<span class="cocookie-btn cocookie-btn--settings" data-preview-text="settings_text"><?php echo esc_html( $s['settings_text'] ); ?></span>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</aside>
</div>

<script>
// jQuery .val() skickar inga händelser. Förhandsvisningen lyssnar på
// vanliga change-händelser, så de skickas här när bildfälten ändras.
function cocookieNotifyPreview(id) {
	var el = document.getElementById(id);
	if (el) { el.dispatchEvent(new Event('change', { bubbles: true })); }
}

jQuery(function($){
	// Logotyp-uppladdning
	var logoFrame;
	$('#cocookie-upload-logo').on('click', function(e){
		e.preventDefault();
		if (logoFrame) { logoFrame.open(); return; }
		logoFrame = wp.media({ title: '<?php echo esc_js( __( 'Välj logotyp', 'cocookie' ) ); ?>', button: { text: '<?php echo esc_js( __( 'Använd', 'cocookie' ) ); ?>' }, multiple: false });
		logoFrame.on('select', function(){
			var a = logoFrame.state().get('selection').first().toJSON();
			$('#logo_url').val(a.url);
			cocookieNotifyPreview('logo_url');
			$('#cocookie-logo-preview').html('<img src="'+a.url+'" alt="">');
			$('#cocookie-remove-logo').show();
		});
		logoFrame.open();
	});
	$('#cocookie-remove-logo').on('click', function(e){
		e.preventDefault();
		$('#logo_url').val('');
		cocookieNotifyPreview('logo_url');
		$('#cocookie-logo-preview').html('');
		$(this).hide();
	});

	// Ikon-uppladdning
	var iconFrame;
	$('#cocookie-upload-icon').on('click', function(e){
		e.preventDefault();
		if (iconFrame) { iconFrame.open(); return; }
		iconFrame = wp.media({ title: '<?php echo esc_js( __( 'Välj ikon', 'cocookie' ) ); ?>', button: { text: '<?php echo esc_js( __( 'Använd', 'cocookie' ) ); ?>' }, multiple: false, library: { type: 'image' } });
		iconFrame.on('select', function(){
			var a = iconFrame.state().get('selection').first().toJSON();
			$('#cookie_icon').val(a.url);
			cocookieNotifyPreview('cookie_icon');
			$('#cocookie-icon-preview').html('<img src="'+a.url+'" alt="" style="max-height:40px;">');
			$('#cocookie-remove-icon').show();
		});
		iconFrame.open();
	});
	$('#cocookie-remove-icon').on('click', function(e){
		e.preventDefault();
		$('#cookie_icon').val('');
		cocookieNotifyPreview('cookie_icon');
		$('#cocookie-icon-preview').html('');
		$(this).hide();
	});
});
</script>
