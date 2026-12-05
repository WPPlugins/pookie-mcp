<?php
/**
 * Step 1: is anything in the way.
 *
 * This screen is the product's first promise kept. Everything else in setup is
 * ordinary; this is the part that says "it connects, or it says why" before an
 * address has even been shown.
 *
 * Word budget at rest, when nothing is wrong: "Ready to connect" (3), "Skip
 * setup" (2), "Back" and "Continue" (2), "What is this?" (4). **Eleven words.**
 * One primary action. Check labels and evidence are data, not prose.
 *
 * When something is wrong the screen grows a headline, a sentence and a button,
 * which is the screen doing its job rather than a budget being broken.
 *
 * @package PookieMCP
 *
 * @var array<string, mixed> $context Checks, readiness and the address.
 */

use Sovlix\PookieMCP\Admin\Icons;
use Sovlix\PookieMCP\Health\Check;
use Sovlix\PookieMCP\Health\Fingerprints;

defined( 'ABSPATH' ) || exit;

$pkmcp_checks   = $context['checks'];
$pkmcp_ready    = $context['ready'];
$pkmcp_problems = array();
$pkmcp_passed   = array();

foreach ( $pkmcp_checks as $pkmcp_id => $pkmcp_check ) {
	if ( Check::PASS === $pkmcp_check['status'] ) {
		$pkmcp_passed[ $pkmcp_id ] = $pkmcp_check;
	} else {
		$pkmcp_problems[ $pkmcp_id ] = $pkmcp_check;
	}
}

?>
<h2 class="pkmcp-text-screen pkmcp-text-ink pkmcp-m-0 pkmcp-mb-4">
	<?php
	echo $pkmcp_ready
		? esc_html__( 'Ready to connect', 'pookie-mcp' )
		: esc_html__( 'Something is in the way', 'pookie-mcp' );
	?>
</h2>

<?php if ( ! empty( $pkmcp_problems ) && $pkmcp_ready ) : ?>
	<?php
	/*
	 * "Ready to connect" with three warning marks under it reads as a
	 * contradiction unless the list is labelled. Two words settle which of the
	 * two the reader should believe: both, and this one does not block them.
	 */
	?>
	<p class="pkmcp-m-0 pkmcp-mb-3 pkmcp-text-meta pkmcp-text-muted pkmcp-uppercase pkmcp-tracking-wide">
		<?php esc_html_e( 'Worth knowing', 'pookie-mcp' ); ?>
	</p>
<?php endif; ?>

<?php if ( ! empty( $pkmcp_problems ) ) : ?>
	<div class="pkmcp-flex pkmcp-flex-col pkmcp-gap-4 pkmcp-mb-5">
		<?php foreach ( $pkmcp_problems as $pkmcp_check ) : ?>
			<?php $pkmcp_bad = Check::FAIL === $pkmcp_check['status']; ?>
			<div class="pkmcp-flex pkmcp-items-start pkmcp-gap-3">
				<span class="<?php echo $pkmcp_bad ? 'pkmcp-text-danger' : 'pkmcp-text-warning'; ?> pkmcp-mt-0.5">
					<?php echo wp_kses( Icons::status( $pkmcp_check['status'] ), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?>
				</span>

				<div class="pkmcp-grow pkmcp-min-w-0">
					<p class="pkmcp-m-0 pkmcp-text-body pkmcp-font-medium pkmcp-text-ink">
						<?php echo esc_html( $pkmcp_check['label'] ); ?>
						<span class="pkmcp-code pkmcp-ml-2"><?php echo esc_html( $pkmcp_check['evidence'] ); ?></span>
					</p>

					<p class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]">
						<?php echo esc_html( $pkmcp_check['detail'] ); ?>
					</p>

					<?php if ( '' !== Fingerprints::explain( $pkmcp_check['fingerprint'] ) ) : ?>
						<details class="pkmcp-disclosure pkmcp-mt-1">
							<summary>
								<?php echo wp_kses( Icons::chevron(), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?>
								<?php esc_html_e( 'What does this mean?', 'pookie-mcp' ); ?>
							</summary>
							<p class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]">
								<?php echo esc_html( Fingerprints::explain( $pkmcp_check['fingerprint'] ) ); ?>
							</p>
						</details>
					<?php endif; ?>

					<?php if ( null !== $pkmcp_check['fix'] ) : ?>
						<p class="pkmcp-m-0 pkmcp-mt-2">
							<a class="pkmcp-btn pkmcp-btn-secondary" href="
							<?php
							echo esc_url(
								'screen' === $pkmcp_check['fix']['kind']
									? $pkmcp_check['fix']['url']
									: admin_url( 'admin.php?page=pookie-mcp-health' )
							);
							?>
							">
								<?php echo esc_html( $pkmcp_check['fix']['label'] ); ?>
							</a>
						</p>
					<?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
<?php endif; ?>

<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-gap-x-4 pkmcp-gap-y-1 pkmcp-mb-5">
	<?php foreach ( $pkmcp_passed as $pkmcp_check ) : ?>
		<span class="pkmcp-inline-flex pkmcp-items-center pkmcp-gap-1 pkmcp-text-meta pkmcp-text-muted">
			<span class="pkmcp-text-success"><?php echo wp_kses( Icons::status( Check::PASS, 'pkmcp-w-3.5 pkmcp-h-3.5' ), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?></span>
			<?php echo esc_html( $pkmcp_check['label'] ); ?>
		</span>
	<?php endforeach; ?>
</div>

<details class="pkmcp-disclosure">
	<summary>
		<?php echo wp_kses( Icons::chevron(), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?>
		<?php esc_html_e( 'What is this?', 'pookie-mcp' ); ?>
	</summary>
	<p class="pkmcp-m-0 pkmcp-mt-2 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]">
		<?php esc_html_e( 'Your AI assistant cannot see this site. Pookie MCP lets it read posts and pages and write drafts, and you apply every other change.', 'pookie-mcp' ); ?>
	</p>
</details>
