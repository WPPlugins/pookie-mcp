<?php
/**
 * History screen.
 *
 * The audit log, named for a person. It answers "what did the assistant do",
 * including everything it was stopped from doing, which is the half most audit
 * logs quietly omit. A refusal is the product working, so it is listed in the
 * same place and the same weight as a success.
 *
 * Rows, never cards. Each entry is a thing that happened, and fifty cards would
 * be a wall of tiles. The call leads with the tool's own label; the machine
 * name sits beside it for anybody who wants it.
 *
 * Word budget at rest: History, the three counts, four filters, plus one line
 * per call. **No sentences of explanation at rest** except the one under the
 * list saying what is never recorded, which is a privacy statement and earns
 * its line.
 *
 * @package Pookie
 *
 * @var array<int, array<string, mixed>> $rows    Audit rows.
 * @var array<int, array<string, mixed>> $counts  Totals per outcome.
 * @var array<string, string>            $labels  Tool slug to its human label.
 * @var string                           $outcome Active filter.
 */

use Sovlix\PookieMCP\Admin\Icons;
use Sovlix\PookieMCP\Audit\Reasons;
use Sovlix\PookieMCP\Health\Check;

defined( 'ABSPATH' ) || exit;

$pkmcp_totals = array(
	'success' => 0,
	'denied'  => 0,
	'error'   => 0,
);

foreach ( $counts as $pkmcp_count ) {
	$pkmcp_totals[ $pkmcp_count['outcome'] ] = (int) $pkmcp_count['total'];
}

$pkmcp_filters = array(
	''        => __( 'All', 'pookie-mcp' ),
	'success' => __( 'Worked', 'pookie-mcp' ),
	'denied'  => __( 'Refused', 'pookie-mcp' ),
	'error'   => __( 'Failed', 'pookie-mcp' ),
);

/*
 * A refusal is not a fault. It is the gates doing exactly what somebody set
 * them to do, so it reads as a note rather than as a failure, and only a real
 * error gets the danger tone.
 */
$pkmcp_tone = array(
	'success' => array( 'pkmcp-pill-pass', Check::PASS, 'pkmcp-text-success' ),
	'denied'  => array( 'pkmcp-pill-note', Check::WARN, 'pkmcp-text-subtle' ),
	'error'   => array( 'pkmcp-pill-fail', Check::FAIL, 'pkmcp-text-danger' ),
);

?>
<div class="pkmcp-tw">
	<div class="pkmcp-max-w-4xl pkmcp-py-6 pkmcp-pr-6">

		<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-center pkmcp-gap-3 pkmcp-mb-3">
			<h1 class="pkmcp-text-screen pkmcp-text-ink pkmcp-m-0 pkmcp-p-0"><?php esc_html_e( 'History', 'pookie-mcp' ); ?></h1>

			<span class="pkmcp-text-meta pkmcp-text-subtle">
				<?php
				printf(
					/* translators: 1: number that worked, 2: number refused, 3: number that failed */
					esc_html__( '%1$d worked, %2$d refused, %3$d failed', 'pookie-mcp' ),
					(int) $pkmcp_totals['success'],
					(int) $pkmcp_totals['denied'],
					(int) $pkmcp_totals['error']
				);
				?>
			</span>
		</div>

		<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-center pkmcp-gap-1 pkmcp-mb-4">
			<?php foreach ( $pkmcp_filters as $pkmcp_key => $pkmcp_label ) : ?>
				<?php
				$pkmcp_url = add_query_arg(
					array_filter(
						array(
							'page'    => 'pookie-mcp-history',
							'outcome' => $pkmcp_key,
						)
					),
					admin_url( 'admin.php' )
				);
				?>
				<a
					class="pkmcp-filter<?php echo $outcome === $pkmcp_key ? ' pkmcp-filter-on' : ''; ?>"
					href="<?php echo esc_url( $pkmcp_url ); ?>"
					<?php echo $outcome === $pkmcp_key ? 'aria-current="page"' : ''; ?>
				>
					<?php echo esc_html( $pkmcp_label ); ?>
				</a>
			<?php endforeach; ?>
		</div>

		<?php if ( empty( $rows ) ) : ?>
			<div class="pkmcp-card pkmcp-px-6 pkmcp-py-8">
				<p class="pkmcp-m-0 pkmcp-text-body pkmcp-text-ink"><?php esc_html_e( 'Nothing yet.', 'pookie-mcp' ); ?></p>
				<p class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]">
					<?php esc_html_e( 'Every call an assistant makes is listed here, whether it worked or was refused. Connect an assistant and ask it something to see the first row.', 'pookie-mcp' ); ?>
				</p>
			</div>
		<?php else : ?>
			<div class="pkmcp-card pkmcp-overflow-hidden">
				<?php foreach ( $rows as $pkmcp_row ) : ?>
					<?php
					$pkmcp_result = (string) $pkmcp_row['outcome'];
					$pkmcp_shown  = isset( $pkmcp_filters[ $pkmcp_result ] ) ? $pkmcp_filters[ $pkmcp_result ] : $pkmcp_result;
					$pkmcp_style  = isset( $pkmcp_tone[ $pkmcp_result ] ) ? $pkmcp_tone[ $pkmcp_result ] : $pkmcp_tone['error'];
					$pkmcp_tool   = (string) $pkmcp_row['tool'];
					$pkmcp_label  = isset( $labels[ $pkmcp_tool ] ) ? $labels[ $pkmcp_tool ] : $pkmcp_tool;
					?>
					<div class="pkmcp-row">
						<span class="<?php echo esc_attr( $pkmcp_style[2] ); ?> pkmcp-mt-0.5">
							<?php echo wp_kses( Icons::status( $pkmcp_style[1], 'pkmcp-w-4 pkmcp-h-4' ), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?>
						</span>

						<div class="pkmcp-grow pkmcp-min-w-0">
							<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-baseline pkmcp-gap-x-3 pkmcp-gap-y-1">
								<span class="pkmcp-text-body pkmcp-font-medium pkmcp-text-ink"><?php echo esc_html( $pkmcp_label ); ?></span>
								<code class="pkmcp-code"><?php echo esc_html( $pkmcp_tool ); ?></code>
								<span class="pkmcp-text-meta pkmcp-text-subtle">
									<?php echo esc_html( '' === (string) $pkmcp_row['client_name'] ? __( 'Unknown assistant', 'pookie-mcp' ) : $pkmcp_row['client_name'] ); ?>
								</span>
								<?php
								/*
								 * The site's own date format, in the site's own
								 * timezone, and the full stamp on hover. A raw
								 * `2026-09-05 23:56:41` in UTC is the column as
								 * the database stores it, which is nobody's
								 * local time and reads as developer output.
								 */
								$pkmcp_when = strtotime( $pkmcp_row['created_at'] . ' UTC' );
								?>
								<span class="pkmcp-text-meta pkmcp-text-subtle" title="<?php echo esc_attr( wp_date( 'c', $pkmcp_when ) ); ?>">
									<?php echo esc_html( wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $pkmcp_when ) ); ?>
								</span>

								<?php if ( '' !== (string) $pkmcp_row['duration_ms'] ) : ?>
									<span class="pkmcp-code"><?php echo esc_html( $pkmcp_row['duration_ms'] . 'ms' ); ?></span>
								<?php endif; ?>
							</div>

							<?php if ( '' !== (string) $pkmcp_row['deny_reason'] ) : ?>
								<?php
								/*
								 * A sentence when we have one, and the raw code
								 * when we do not. A wrong explanation of a
								 * refusal is worse than an unexplained one, so
								 * an unknown code is shown as a code rather
								 * than guessed at.
								 */
								$pkmcp_why = Reasons::explain( (string) $pkmcp_row['deny_reason'] );
								?>
								<p class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]">
									<?php if ( '' === $pkmcp_why ) : ?>
										<code class="pkmcp-code"><?php echo esc_html( $pkmcp_row['deny_reason'] ); ?></code>
									<?php else : ?>
										<?php echo esc_html( $pkmcp_why ); ?>
										<code class="pkmcp-code"><?php echo esc_html( $pkmcp_row['deny_reason'] ); ?></code>
									<?php endif; ?>
								</p>
							<?php endif; ?>
						</div>

						<span class="pkmcp-pill <?php echo esc_attr( $pkmcp_style[0] ); ?> pkmcp-shrink-0"><?php echo esc_html( $pkmcp_shown ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>

			<p class="pkmcp-m-0 pkmcp-mt-3 pkmcp-text-meta pkmcp-text-muted pkmcp-max-w-[68ch]">
				<?php esc_html_e( 'What an assistant sent is never recorded here, only what it asked to do and whether it was allowed.', 'pookie-mcp' ); ?>
			</p>
		<?php endif; ?>
	</div>
</div>
