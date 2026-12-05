<?php
/**
 * Activity screen.
 *
 * The promise: every change an assistant made, what it touched, and a button
 * that takes it back. A journal nobody can act on is a log, and a log is not
 * what was promised.
 *
 * Rows, never cards. Each entry is something that happened, not something
 * anybody decides here, and fifty cards would be a wall of tiles. The change
 * leads with the tool's own label rather than its machine name, because
 * `wp_propose_update` is a row written for us; the machine name sits beside
 * it in monospace for anybody who wants it.
 *
 * Word budget at rest: Activity, plus one line per change, which is the screen
 * doing the job it exists for. **No sentences of explanation at rest**, and
 * the empty state is where the words are, because that is the only moment
 * somebody needs telling what this screen is for.
 *
 * @package PookieMCP
 *
 * @var array<int, array<string, mixed>> $changes Recent journal rows.
 * @var array<string, string>            $labels  Tool slug to its human label.
 * @var array<int, string>               $prompts Starter prompts for the empty state.
 * @var \Sovlix\PookieMCP\Journal\Journal  $journal Journal service.
 * @var string|false                     $error   Message from a refused undo, if any.
 */

use Sovlix\PookieMCP\Journal\Diff;
use Sovlix\PookieMCP\Journal\Strategies;

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a query argument to decide what to show. It changes nothing, so there is nothing to forge.
$pkmcp_notice = isset( $_GET['notice'] ) ? sanitize_text_field( wp_unslash( $_GET['notice'] ) ) : '';

// Batches are only worth showing when they hold more than one change. A "put
// all of it back" button above a single row is noise pretending to be a feature.
$pkmcp_batch_sizes = array();

// Where a change came from, in the reader's words.
$pkmcp_surfaces = array(
	'mcp'       => __( 'Connected app', 'pookie-mcp' ),
	'assistant' => __( 'Ask Pookie', 'pookie-mcp' ),
	'proposal'  => __( 'Applied proposal', 'pookie-mcp' ),
	'admin'     => __( 'You, in wp-admin', 'pookie-mcp' ),
);

foreach ( $changes as $pkmcp_counted ) {
	$pkmcp_key = (string) $pkmcp_counted['batch_id'];

	// Only rows that can still be put back count, so a batch that has
	// already been undone stops offering to undo it again.
	if ( '' === $pkmcp_key || 'applied' !== $pkmcp_counted['status'] || empty( $pkmcp_counted['reversible'] ) ) {
		continue;
	}

	$pkmcp_batch_sizes[ $pkmcp_key ] = isset( $pkmcp_batch_sizes[ $pkmcp_key ] ) ? $pkmcp_batch_sizes[ $pkmcp_key ] + 1 : 1;
}

$pkmcp_last_batch = '';

?>
<div class="pkmcp-tw">
	<div class="pkmcp-max-w-4xl pkmcp-py-6 pkmcp-pr-6">

		<?php if ( 'undone' === $pkmcp_notice ) : ?>
			<div class="pkmcp-mb-4 pkmcp-rounded-md pkmcp-border pkmcp-border-hairline pkmcp-bg-success-tint pkmcp-px-4 pkmcp-py-3 pkmcp-text-body pkmcp-text-ink" role="status">
				<?php esc_html_e( 'Put back.', 'pookie-mcp' ); ?>
			</div>
		<?php elseif ( 'undo_failed' === $pkmcp_notice ) : ?>
			<div class="pkmcp-mb-4 pkmcp-rounded-md pkmcp-border pkmcp-border-danger pkmcp-bg-danger-tint pkmcp-px-4 pkmcp-py-3 pkmcp-text-body pkmcp-text-ink" role="alert">
				<?php echo esc_html( $error ? $error : __( 'That could not be undone.', 'pookie-mcp' ) ); ?>
			</div>
		<?php endif; ?>

		<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-center pkmcp-gap-3 pkmcp-mb-4">
			<h1 class="pkmcp-text-screen pkmcp-text-ink pkmcp-m-0 pkmcp-p-0"><?php esc_html_e( 'Activity', 'pookie-mcp' ); ?></h1>

			<?php if ( ! empty( $changes ) ) : ?>
				<span class="pkmcp-text-meta pkmcp-text-subtle">
					<?php
					printf(
						/* translators: %d: how many changes are listed */
						esc_html( _n( '%d change', '%d changes', count( $changes ), 'pookie-mcp' ) ),
						count( $changes )
					);
					?>
				</span>
			<?php endif; ?>
		</div>

		<?php if ( empty( $changes ) ) : ?>
			<?php
			/*
			 * An empty state that only says "nothing here" leaves somebody
			 * staring at a blank screen, which is exactly where a
			 * non-technical person gives up. These are the same five prompts
			 * the last step of setup hands over, so the way forward is the
			 * same sentence in both places.
			 */
			?>
			<div class="pkmcp-card pkmcp-px-6 pkmcp-py-8">
				<p class="pkmcp-m-0 pkmcp-text-body pkmcp-text-ink"><?php esc_html_e( 'Nothing has been changed yet.', 'pookie-mcp' ); ?></p>
				<p class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]"><?php esc_html_e( 'Every change an assistant makes shows up here, with a button to take it back.', 'pookie-mcp' ); ?></p>

				<p class="pkmcp-m-0 pkmcp-mt-5 pkmcp-text-meta pkmcp-text-subtle"><?php esc_html_e( 'Try asking', 'pookie-mcp' ); ?></p>

				<?php
				/*
				 * Plain rows, not the suggestion buttons the chat screen uses.
				 * These are examples to read, and nothing happens when they are
				 * clicked. A control that cannot act must not look like a
				 * control, and a hover state on inert text is exactly how a
				 * person learns to distrust the rest of the screen.
				 */
				?>
				<ul class="pkmcp-m-0 pkmcp-mt-2 pkmcp-flex pkmcp-flex-col pkmcp-gap-2 pkmcp-list-none pkmcp-p-0">
					<?php foreach ( $prompts as $pkmcp_prompt ) : ?>
						<li class="pkmcp-rounded-md pkmcp-bg-sunken pkmcp-border pkmcp-border-hairline pkmcp-px-4 pkmcp-py-2 pkmcp-text-body pkmcp-text-muted">
							<?php echo esc_html( $pkmcp_prompt ); ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php else : ?>
			<div class="pkmcp-card pkmcp-overflow-hidden">
				<?php foreach ( $changes as $pkmcp_row ) : ?>
					<?php
					$pkmcp_tool       = (string) $pkmcp_row['tool'];
					$pkmcp_undone     = 'undone' === $pkmcp_row['status'];
					$pkmcp_strategy   = Strategies::for_tool( $pkmcp_tool );
					$pkmcp_lines      = Diff::for_change( $pkmcp_row, $journal );
					$pkmcp_batch      = (string) $pkmcp_row['batch_id'];
					$pkmcp_new_batch  = $pkmcp_batch !== $pkmcp_last_batch;
					$pkmcp_last_batch = $pkmcp_batch;
					$pkmcp_label      = isset( $labels[ $pkmcp_tool ] ) ? $labels[ $pkmcp_tool ] : $pkmcp_tool;
					?>

					<?php if ( $pkmcp_new_batch && '' !== $pkmcp_batch && isset( $pkmcp_batch_sizes[ $pkmcp_batch ] ) && $pkmcp_batch_sizes[ $pkmcp_batch ] > 1 ) : ?>
						<div class="pkmcp-row pkmcp-bg-sunken">
							<span class="pkmcp-grow pkmcp-text-meta pkmcp-text-muted">
								<?php
								printf(
									/* translators: %d: how many changes were made together */
									esc_html( _n( '%d change made together', '%d changes made together', $pkmcp_batch_sizes[ $pkmcp_batch ], 'pookie-mcp' ) ),
									(int) $pkmcp_batch_sizes[ $pkmcp_batch ]
								);
								?>
							</span>

							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pkmcp-shrink-0">
								<input type="hidden" name="action" value="pkmcp_undo_batch">
								<input type="hidden" name="batch_id" value="<?php echo esc_attr( $pkmcp_batch ); ?>">
								<?php wp_nonce_field( 'pkmcp_undo_batch' ); ?>
								<button type="submit" class="pkmcp-btn pkmcp-btn-secondary pkmcp-whitespace-nowrap"><?php esc_html_e( 'Put all of it back', 'pookie-mcp' ); ?></button>
							</form>
						</div>
					<?php endif; ?>

					<div class="pkmcp-row">
						<div class="pkmcp-grow pkmcp-min-w-0">
							<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-baseline pkmcp-gap-x-3 pkmcp-gap-y-1">
								<span class="pkmcp-text-body pkmcp-font-medium pkmcp-text-ink"><?php echo esc_html( $pkmcp_label ); ?></span>
								<code class="pkmcp-code"><?php echo esc_html( $pkmcp_tool ); ?></code>
								<span class="pkmcp-text-meta pkmcp-text-subtle">
									<?php
									printf(
										/* translators: %s: how long ago, for example "20 hours" */
										esc_html__( '%s ago', 'pookie-mcp' ),
										esc_html( human_time_diff( strtotime( $pkmcp_row['created_at'] . ' UTC' ) ) )
									);
									?>
								</span>
								<span class="pkmcp-text-meta pkmcp-text-subtle">
									<?php echo esc_html( isset( $pkmcp_surfaces[ $pkmcp_row['surface'] ] ) ? $pkmcp_surfaces[ $pkmcp_row['surface'] ] : $pkmcp_surfaces['mcp'] ); ?>
								</span>
							</div>

							<?php if ( ! empty( $pkmcp_lines ) ) : ?>
								<dl class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-code pkmcp-font-mono">
									<?php foreach ( $pkmcp_lines as $pkmcp_line ) : ?>
										<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-gap-x-2">
											<dt class="pkmcp-text-muted"><?php echo esc_html( $pkmcp_line['label'] ); ?></dt>
											<dd class="pkmcp-m-0 pkmcp-text-ink pkmcp-min-w-0 pkmcp-break-words">
												<?php if ( '' !== (string) $pkmcp_line['before'] ) : ?>
													<span class="pkmcp-line-through pkmcp-text-danger"><?php echo esc_html( $pkmcp_line['before'] ); ?></span>
												<?php endif; ?>
												<span class="pkmcp-text-success"><?php echo esc_html( $pkmcp_line['after'] ); ?></span>
											</dd>
										</div>
									<?php endforeach; ?>
								</dl>
							<?php endif; ?>
						</div>

						<?php
						/*
						 * State on the left of the action, never instead of it,
						 * and never as a disabled button. A control that cannot
						 * act must not look like a control.
						 */
						?>
						<div class="pkmcp-shrink-0">
							<?php if ( $pkmcp_undone ) : ?>
								<span class="pkmcp-pill pkmcp-pill-note"><?php esc_html_e( 'Already put back', 'pookie-mcp' ); ?></span>
							<?php elseif ( null === $pkmcp_strategy ) : ?>
								<span class="pkmcp-pill pkmcp-pill-note"><?php esc_html_e( 'Cannot be undone', 'pookie-mcp' ); ?></span>
							<?php else : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="pkmcp_undo">
									<input type="hidden" name="change_id" value="<?php echo esc_attr( $pkmcp_row['id'] ); ?>">
									<?php wp_nonce_field( 'pkmcp_undo' ); ?>
									<button type="submit" class="pkmcp-btn pkmcp-btn-secondary pkmcp-whitespace-nowrap"><?php esc_html_e( 'Put it back', 'pookie-mcp' ); ?></button>
								</form>
							<?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</div>
