<?php
/**
 * Health screen.
 *
 * The first screen built on the design system, and the one the positioning
 * rests on: it connects, or it says why.
 *
 * Word budget at rest, on a site with nothing wrong: Health, Ready, Checked,
 * ago, Recheck, Copy, report. **Seven words.** One primary action, two
 * competing choices, no sentences of explanation. A failing row adds a sentence
 * and a button, which is the screen doing the job it exists for rather than a
 * budget being broken.
 *
 * Rows, never cards. A card is for something somebody decides about; a detected
 * fact gets a row. Twelve cards would be a wall of identical tiles.
 *
 * @package PookieMCP
 *
 * @var array<string, array<string, mixed>> $checks   Stored results, seven keys each.
 * @var int                                 $taken_at Unix time of the run.
 * @var bool                                $ready    Whether every required check passed.
 * @var string                              $report   Copyable diagnostic text.
 * @var string                              $notice   Result of the last action, if any.
 */

use Sovlix\PookieMCP\Admin\Icons;
use Sovlix\PookieMCP\Health\Check;
use Sovlix\PookieMCP\Health\Fingerprints;

defined( 'ABSPATH' ) || exit;

$pkmcp_pill = array(
	Check::PASS => array(
		'class' => 'pkmcp-pill-pass',
		'text'  => __( 'OK', 'pookie-mcp' ),
	),
	Check::WARN => array(
		'class' => 'pkmcp-pill-warn',
		'text'  => __( 'Worth knowing', 'pookie-mcp' ),
	),
	Check::FAIL => array(
		'class' => 'pkmcp-pill-fail',
		'text'  => __( 'Problem', 'pookie-mcp' ),
	),
);

$pkmcp_notices = array(
	'rechecked'  => __( 'Rechecked.', 'pookie-mcp' ),
	'tables'     => __( 'Storage repaired.', 'pookie-mcp' ),
	'fix_failed' => __( 'That could not be done from here.', 'pookie-mcp' ),
);

?>
<div class="pkmcp-tw">
	<div class="pkmcp-max-w-4xl pkmcp-py-6 pkmcp-pr-6">

		<?php if ( isset( $pkmcp_notices[ $notice ] ) ) : ?>
			<div class="pkmcp-mb-4 pkmcp-rounded-md pkmcp-border pkmcp-border-hairline pkmcp-bg-primary-tint pkmcp-px-4 pkmcp-py-3 pkmcp-text-body pkmcp-text-ink" role="status">
				<?php echo esc_html( $pkmcp_notices[ $notice ] ); ?>
			</div>
		<?php endif; ?>

		<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-center pkmcp-gap-3 pkmcp-mb-4">
			<h1 class="pkmcp-text-screen pkmcp-text-ink pkmcp-m-0 pkmcp-p-0"><?php esc_html_e( 'Health', 'pookie-mcp' ); ?></h1>

			<span class="pkmcp-pill <?php echo $ready ? 'pkmcp-pill-pass' : 'pkmcp-pill-fail'; ?>">
				<?php echo $ready ? esc_html__( 'Ready', 'pookie-mcp' ) : esc_html__( 'Not ready', 'pookie-mcp' ); ?>
			</span>

			<span class="pkmcp-text-meta pkmcp-text-subtle">
				<?php
				printf(
					/* translators: %s: how long ago the checks last ran, for example "2 minutes" */
					esc_html__( 'Checked %s ago', 'pookie-mcp' ),
					esc_html( human_time_diff( $taken_at ) )
				);
				?>
			</span>

			<span class="pkmcp-grow"></span>

			<button
				type="button"
				class="pkmcp-btn pkmcp-btn-secondary"
				data-pkmcp-copy
				data-pkmcp-copied="<?php esc_attr_e( 'Copied', 'pookie-mcp' ); ?>"
				data-pkmcp-label="<?php esc_attr_e( 'Copy report', 'pookie-mcp' ); ?>"
			>
				<?php esc_html_e( 'Copy report', 'pookie-mcp' ); ?>
			</button>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-pkmcp-busy>
				<input type="hidden" name="action" value="pkmcp_health_recheck">
				<?php wp_nonce_field( 'pkmcp_health_recheck' ); ?>
				<button type="submit" class="pkmcp-btn pkmcp-btn-primary"><?php esc_html_e( 'Recheck', 'pookie-mcp' ); ?></button>
			</form>
		</div>

		<div class="pkmcp-card pkmcp-overflow-hidden">
			<?php foreach ( $checks as $pkmcp_id => $pkmcp_check ) : ?>
				<?php
				$pkmcp_status = isset( $pkmcp_pill[ $pkmcp_check['status'] ] ) ? $pkmcp_check['status'] : Check::WARN;
				$pkmcp_tone   = Check::PASS === $pkmcp_status ? 'pkmcp-text-success' : ( Check::FAIL === $pkmcp_status ? 'pkmcp-text-danger' : 'pkmcp-text-warning' );
				$pkmcp_why    = Fingerprints::explain( $pkmcp_check['fingerprint'] );
				?>
				<div class="pkmcp-row">
					<span class="<?php echo esc_attr( $pkmcp_tone ); ?> pkmcp-mt-0.5"><?php echo wp_kses( Icons::status( $pkmcp_status ), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?></span>

					<div class="pkmcp-grow pkmcp-min-w-0">
						<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-baseline pkmcp-gap-x-3 pkmcp-gap-y-1">
							<span class="pkmcp-text-body pkmcp-font-medium pkmcp-text-ink"><?php echo esc_html( $pkmcp_check['label'] ); ?></span>
							<span class="pkmcp-code"><?php echo esc_html( $pkmcp_check['evidence'] ); ?></span>
						</div>

						<?php if ( '' !== $pkmcp_check['detail'] ) : ?>
							<p class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]"><?php echo esc_html( $pkmcp_check['detail'] ); ?></p>
						<?php endif; ?>

						<?php if ( '' !== $pkmcp_check['fingerprint'] && '' !== $pkmcp_why ) : ?>
							<details class="pkmcp-disclosure pkmcp-mt-1">
								<summary>
									<?php echo wp_kses( Icons::chevron(), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?>
									<?php esc_html_e( 'What does this mean?', 'pookie-mcp' ); ?>
								</summary>
								<p class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]"><?php echo esc_html( $pkmcp_why ); ?></p>
								<p class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-meta pkmcp-text-subtle">
									<?php
									printf(
										/* translators: %s: machine readable name for this state */
										esc_html__( 'Quote this in a support thread: %s', 'pookie-mcp' ),
										esc_html( $pkmcp_check['fingerprint'] )
									);
									?>
								</p>
							</details>
						<?php endif; ?>
					</div>

					<div class="pkmcp-flex pkmcp-shrink-0 pkmcp-items-center pkmcp-gap-2">
						<span class="pkmcp-pill <?php echo esc_attr( $pkmcp_pill[ $pkmcp_status ]['class'] ); ?>">
							<?php echo esc_html( $pkmcp_pill[ $pkmcp_status ]['text'] ); ?>
						</span>

						<?php if ( null !== $pkmcp_check['fix'] ) : ?>
							<?php if ( 'screen' === $pkmcp_check['fix']['kind'] ) : ?>
								<a class="pkmcp-btn pkmcp-btn-secondary" href="<?php echo esc_url( $pkmcp_check['fix']['url'] ); ?>">
									<?php echo esc_html( $pkmcp_check['fix']['label'] ); ?>
								</a>
							<?php else : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-pkmcp-busy>
									<input type="hidden" name="action" value="<?php echo esc_attr( $pkmcp_check['fix']['action'] ); ?>">
									<?php wp_nonce_field( $pkmcp_check['fix']['action'] ); ?>
									<button type="submit" class="pkmcp-btn pkmcp-btn-secondary"><?php echo esc_html( $pkmcp_check['fix']['label'] ); ?></button>
								</form>
							<?php endif; ?>
						<?php endif; ?>

						<?php if ( Check::PASS !== $pkmcp_status ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-pkmcp-busy>
								<input type="hidden" name="action" value="pkmcp_health_recheck">
								<input type="hidden" name="check" value="<?php echo esc_attr( $pkmcp_id ); ?>">
								<?php wp_nonce_field( 'pkmcp_health_recheck' ); ?>
								<button type="submit" class="pkmcp-btn pkmcp-btn-ghost"><?php esc_html_e( 'Retest', 'pookie-mcp' ); ?></button>
							</form>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>

		<label class="pkmcp-sr-only" for="pookie-mcp-report"><?php esc_html_e( 'Diagnostic report', 'pookie-mcp' ); ?></label>
		<textarea id="pookie-mcp-report" class="pkmcp-sr-only" tabindex="-1" readonly><?php echo esc_textarea( $report ); ?></textarea>
	</div>
</div>
