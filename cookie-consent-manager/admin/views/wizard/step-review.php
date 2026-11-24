<?php
/**
 * Wizard Steg 2: Granska skanningsresultat
 *
 * @package CoCookie
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$scan_results = CoCookie_REST_Scanner::get_scan_results();
$categories   = CoCookie_Categories::get_all();
$total_found  = count( $scan_results );
$imported     = array_filter( $scan_results, fn( $sr ) => $sr['is_imported'] );
$not_imported = $total_found - count( $imported );
?>

<div class="cocookie-wizard__content">

	<!-- Hero-ikon -->
	<div class="cocookie-wizard__icon-hero cocookie-wizard__icon-hero--review">
		<span class="dashicons dashicons-clipboard"></span>
	</div>

	<h2><?php esc_html_e( 'Granska hittade cookies', 'cocookie' ); ?></h2>
	<p class="cocookie-wizard__desc">
		<?php
		printf(
			esc_html__( 'Vi hittade %d cookies på din webbplats. De har automatiskt kategoriserats baserat på kända mönster. Kryssa ur de som bara sätts för dig som inloggad, eller ignorera dem så att de inte dyker upp igen.', 'cocookie' ),
			$total_found
		);
		?>
	</p>

	<?php if ( ! empty( $scan_results ) ) : ?>

		<!-- Summering -->
		<div style="display:flex;gap:12px;margin-bottom:20px;flex-wrap:wrap;">
			<div style="display:flex;align-items:center;gap:6px;padding:8px 14px;background:var(--cocookie-green-50);border:1px solid var(--cocookie-green-100);border-radius:var(--cocookie-radius-md);font-size:13px;font-weight:600;color:var(--cocookie-green-600);">
				<span class="dashicons dashicons-yes-alt" style="font-size:15px;width:15px;height:15px;"></span>
				<?php echo esc_html( count( $imported ) ); ?> <?php esc_html_e( 'importerade', 'cocookie' ); ?>
			</div>
			<?php if ( $not_imported > 0 ) : ?>
				<div style="display:flex;align-items:center;gap:6px;padding:8px 14px;background:var(--cocookie-amber-50);border:1px solid #FCD34D;border-radius:var(--cocookie-radius-md);font-size:13px;font-weight:600;color:#92400E;">
					<span class="dashicons dashicons-warning" style="font-size:15px;width:15px;height:15px;"></span>
					<?php echo esc_html( $not_imported ); ?> <?php esc_html_e( 'ej importerade', 'cocookie' ); ?>
				</div>
			<?php endif; ?>
		</div>

		<div class="cocookie-wizard__table-wrap">
			<table class="cocookie-table">
				<thead>
					<tr>
						<th style="width:32px;">
							<input type="checkbox" id="cocookie-wizard-check-all" <?php echo $not_imported > 0 ? '' : 'disabled'; ?> aria-label="<?php esc_attr_e( 'Markera alla', 'cocookie' ); ?>">
						</th>
						<th><?php esc_html_e( 'Cookie', 'cocookie' ); ?></th>
						<th><?php esc_html_e( 'Kategori', 'cocookie' ); ?></th>
						<th><?php esc_html_e( 'Leverantör', 'cocookie' ); ?></th>
						<th><?php esc_html_e( 'Syfte', 'cocookie' ); ?></th>
						<th><?php esc_html_e( 'Status', 'cocookie' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $scan_results as $sr ) : ?>
						<?php
						// Heuristiken varnar för cookies som troligen bara sätts för inloggade
						// admins. De är avmarkerade som standard så att de inte importeras av misstag.
						$role_hint = class_exists( 'CoCookie_Cookie_Heuristics' ) ? CoCookie_Cookie_Heuristics::suggest( $sr['name'] ) : null;
						$checked   = ! $sr['is_imported'] && empty( $role_hint );
						?>
						<tr data-name="<?php echo esc_attr( $sr['name'] ); ?>">
							<td>
								<?php if ( ! $sr['is_imported'] ) : ?>
									<input type="checkbox" class="cocookie-wizard-check" value="<?php echo esc_attr( $sr['id'] ); ?>" <?php checked( $checked ); ?> aria-label="<?php esc_attr_e( 'Importera', 'cocookie' ); ?>">
								<?php endif; ?>
							</td>
							<td>
								<code><?php echo esc_html( $sr['name'] ); ?></code>
								<?php if ( $role_hint ) : ?>
									<div class="cocookie-role-hint">⚠ <?php echo esc_html( $role_hint ); ?></div>
								<?php endif; ?>
							</td>
							<td>
								<span class="cocookie-badge cocookie-badge--<?php echo esc_attr( $sr['suggested_category'] ); ?>">
									<?php echo esc_html( $sr['suggested_category'] ); ?>
								</span>
							</td>
							<td><?php echo esc_html( $sr['suggested_provider'] ?: '—' ); ?></td>
							<td style="max-width:200px;font-size:12px;color:var(--cocookie-neutral-600);">
								<?php echo esc_html( $sr['suggested_purpose'] ?: '—' ); ?>
							</td>
							<td>
								<?php if ( $sr['is_imported'] ) : ?>
									<span class="cocookie-badge cocookie-badge--success">
										<span class="dashicons dashicons-yes" style="font-size:12px;width:12px;height:12px;margin-right:2px;"></span>
										<?php esc_html_e( 'Importerad', 'cocookie' ); ?>
									</span>
								<?php else : ?>
									<span class="cocookie-badge cocookie-badge--muted"><?php esc_html_e( 'Ej importerad', 'cocookie' ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<button type="button" class="button button-small button-link-delete cocookie-wizard-ignore" data-name="<?php echo esc_attr( $sr['name'] ); ?>" title="<?php esc_attr_e( 'Ignorera — visas inte i kommande skanningar', 'cocookie' ); ?>">
									<?php esc_html_e( 'Ignorera', 'cocookie' ); ?>
								</button>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<?php if ( $not_imported > 0 ) : ?>
			<div style="margin-bottom:20px;">
				<button type="button" id="cocookie-wizard-import-all" class="button button-secondary">
					<span class="dashicons dashicons-download" style="font-size:15px;width:15px;height:15px;vertical-align:middle;margin-right:4px;"></span>
					<?php esc_html_e( 'Importera markerade till registret', 'cocookie' ); ?>
				</button>
			</div>
		<?php endif; ?>

	<?php else : ?>

		<div style="text-align:center;padding:32px 0;">
			<div style="width:56px;height:56px;background:var(--cocookie-amber-100);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
				<span class="dashicons dashicons-warning" style="color:#92400E;font-size:26px;width:26px;height:26px;"></span>
			</div>
			<p style="font-size:15px;font-weight:600;color:var(--cocookie-neutral-700);margin-bottom:8px;"><?php esc_html_e( 'Inga skanningsresultat', 'cocookie' ); ?></p>
			<p style="font-size:13px;color:var(--cocookie-neutral-500);"><?php esc_html_e( 'Gå tillbaka och kör en skanning först.', 'cocookie' ); ?></p>
		</div>

	<?php endif; ?>

	<div class="cocookie-wizard__nav">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=cocookie-wizard&step=1' ) ); ?>" class="button">
			&larr; <?php esc_html_e( 'Tillbaka', 'cocookie' ); ?>
		</a>
		<?php
		// Finns det cookies kvar att importera importeras de markerade när man
		// går vidare (cocookie-wizard.js). Annars hamnar inget i registret, och
		// kakspärren gäller bara cookies som står där.
		?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=cocookie-wizard&step=3' ) ); ?>" class="button button-primary" id="cocookie-wizard-next">
			<?php
			if ( ! empty( $scan_results ) && $not_imported > 0 ) {
				esc_html_e( 'Importera markerade och fortsätt', 'cocookie' );
			} else {
				esc_html_e( 'Konfigurera banner', 'cocookie' );
			}
			?>
			&rarr;
		</a>
	</div>

</div>
