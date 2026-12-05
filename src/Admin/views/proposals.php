<?php
/**
 * Proposals screen.
 *
 * Who proposed it, what it changes, field by field, and two buttons. **A
 * person cannot agree to something described only as "wp_propose_update".**
 *
 * Cards here, because every item is a decision. One primary action per card:
 * Apply. Reject sits beside it as a secondary, because rejecting is the safe
 * outcome and never needs to shout.
 *
 * Applying runs as the person who presses it, after a check that their
 * account can edit that post and that the post has not changed since.
 *
 * @package PookieMCP
 *
 * @var array<int, array<string, mixed>>               $pending   Proposals waiting for an answer.
 * @var \Sovlix\PookieMCP\Approval\Approvals     $approvals Proposals service.
 * @var string|false                                   $error     Why the last apply failed, if it did.
 */

use Sovlix\PookieMCP\Journal\Diff;

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a query argument to decide what to show. It changes nothing, so there is nothing to forge.
$pkmcp_notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';

?>
<div class="pkmcp-tw">
	<div class="pkmcp-max-w-4xl pkmcp-py-6 pkmcp-pr-6">

		<?php if ( 'applied' === $pkmcp_notice ) : ?>
			<div class="pkmcp-mb-4 pkmcp-rounded-md pkmcp-border pkmcp-border-hairline pkmcp-bg-success-tint pkmcp-px-4 pkmcp-py-3 pkmcp-text-body pkmcp-text-ink" role="status">
				<?php esc_html_e( 'Applied. Undo is in Activity.', 'pookie-mcp' ); ?>
			</div>
		<?php elseif ( 'rejected' === $pkmcp_notice ) : ?>
			<div class="pkmcp-mb-4 pkmcp-rounded-md pkmcp-border pkmcp-border-hairline pkmcp-bg-primary-tint pkmcp-px-4 pkmcp-py-3 pkmcp-text-body pkmcp-text-ink" role="status">
				<?php esc_html_e( 'Rejected. Nothing was changed.', 'pookie-mcp' ); ?>
			</div>
		<?php elseif ( 'error' === $pkmcp_notice ) : ?>
			<div class="pkmcp-mb-4 pkmcp-rounded-md pkmcp-border pkmcp-border-danger pkmcp-bg-danger-tint pkmcp-px-4 pkmcp-py-3 pkmcp-text-body pkmcp-text-ink" role="alert">
				<?php echo $error ? esc_html( $error ) : esc_html__( 'That was not applied.', 'pookie-mcp' ); ?>
			</div>
		<?php endif; ?>

		<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-center pkmcp-gap-3 pkmcp-mb-4">
			<h1 class="pkmcp-text-screen pkmcp-text-ink pkmcp-m-0 pkmcp-p-0"><?php esc_html_e( 'Proposals', 'pookie-mcp' ); ?></h1>

			<?php if ( ! empty( $pending ) ) : ?>
				<span class="pkmcp-pill pkmcp-pill-warn">
					<?php
					printf(
						/* translators: %d: how many proposals are waiting */
						esc_html( _n( '%d waiting', '%d waiting', count( $pending ), 'pookie-mcp' ) ),
						count( $pending )
					);
					?>
				</span>
			<?php endif; ?>
		</div>

		<?php if ( empty( $pending ) ) : ?>
			<div class="pkmcp-card pkmcp-px-6 pkmcp-py-8">
				<p class="pkmcp-m-0 pkmcp-text-body pkmcp-text-ink"><?php esc_html_e( 'Nothing is waiting.', 'pookie-mcp' ); ?></p>
				<p class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-meta pkmcp-text-muted"><?php esc_html_e( 'Changes an assistant proposes appear here.', 'pookie-mcp' ); ?></p>
			</div>
		<?php else : ?>
			<div class="pkmcp-flex pkmcp-flex-col pkmcp-gap-4">
				<?php foreach ( $pending as $pkmcp_row ) : ?>
					<?php
					$pkmcp_args   = json_decode( (string) $pkmcp_row['arguments'], true );
					$pkmcp_args   = is_array( $pkmcp_args ) ? $pkmcp_args : array();
					$pkmcp_diff   = Diff::for_proposal( (string) $pkmcp_row['tool'], $pkmcp_args );
					$pkmcp_target = isset( $pkmcp_args['id'] ) ? (int) $pkmcp_args['id'] : 0;
					$pkmcp_can    = $pkmcp_target > 0 && current_user_can( 'edit_post', $pkmcp_target );
					?>
					<div class="pkmcp-card pkmcp-px-6 pkmcp-py-5">
						<h2 class="pkmcp-text-section pkmcp-text-ink pkmcp-m-0 pkmcp-p-0"><?php echo esc_html( $pkmcp_row['summary'] ); ?></h2>

						<p class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-meta pkmcp-text-muted">
							<?php
							printf(
								/* translators: 1: the connection's name, 2: how long ago it was proposed */
								esc_html__( '%1$s, %2$s ago', 'pookie-mcp' ),
								esc_html( '' === (string) $pkmcp_row['client_name'] ? __( 'An assistant', 'pookie-mcp' ) : $pkmcp_row['client_name'] ),
								esc_html( human_time_diff( strtotime( $pkmcp_row['created_at'] . ' UTC' ) ) )
							);
							?>
						</p>

						<?php if ( empty( $pkmcp_diff ) ) : ?>
							<p class="pkmcp-m-0 pkmcp-mt-3 pkmcp-text-body pkmcp-text-muted"><?php esc_html_e( 'No difference from the current version.', 'pookie-mcp' ); ?></p>
						<?php else : ?>
							<dl class="pkmcp-m-0 pkmcp-mt-3 pkmcp-rounded-md pkmcp-bg-sunken pkmcp-px-4 pkmcp-py-3 pkmcp-text-code pkmcp-font-mono">
								<?php foreach ( $pkmcp_diff as $pkmcp_line ) : ?>
									<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-gap-x-2">
										<dt class="pkmcp-text-muted"><?php echo esc_html( $pkmcp_line['label'] ); ?></dt>
										<dd class="pkmcp-m-0 pkmcp-min-w-0 pkmcp-break-words">
											<?php if ( '' === (string) $pkmcp_line['before'] ) : ?>
												<span class="pkmcp-text-muted pkmcp-italic"><?php esc_html_e( 'empty', 'pookie-mcp' ); ?></span>
											<?php else : ?>
												<span class="pkmcp-line-through pkmcp-text-danger"><?php echo esc_html( $pkmcp_line['before'] ); ?></span>
											<?php endif; ?>
											<span class="pkmcp-text-success"><?php echo esc_html( $pkmcp_line['after'] ); ?></span>
										</dd>
									</div>
								<?php endforeach; ?>
							</dl>

							<?php $pkmcp_long = wp_list_filter( $pkmcp_diff, array( 'shortened' => true ) ); ?>
							<?php if ( ! empty( $pkmcp_long ) ) : ?>
								<details class="pkmcp-disclosure pkmcp-mt-2">
									<summary>
										<?php echo wp_kses( \Sovlix\PookieMCP\Admin\Icons::chevron(), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?>
										<?php esc_html_e( 'See full change', 'pookie-mcp' ); ?>
									</summary>
									<?php foreach ( $pkmcp_long as $pkmcp_line ) : ?>
										<div class="pkmcp-full-diff">
											<?php echo wp_kses_post( Diff::full( $pkmcp_line ) ); ?>
										</div>
									<?php endforeach; ?>
								</details>
							<?php endif; ?>
						<?php endif; ?>

						<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-center pkmcp-gap-2 pkmcp-mt-4">
							<?php if ( $pkmcp_can ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="pkmcp_apply_proposal">
									<input type="hidden" name="proposal_id" value="<?php echo esc_attr( $pkmcp_row['id'] ); ?>">
									<?php wp_nonce_field( 'pkmcp_apply_proposal' ); ?>
									<button type="submit" class="pkmcp-btn pkmcp-btn-primary"><?php esc_html_e( 'Apply', 'pookie-mcp' ); ?></button>
								</form>
							<?php else : ?>
								<span class="pkmcp-pill pkmcp-pill-note"><?php esc_html_e( 'Your account cannot edit this', 'pookie-mcp' ); ?></span>
							<?php endif; ?>

							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="pkmcp_reject_proposal">
								<input type="hidden" name="proposal_id" value="<?php echo esc_attr( $pkmcp_row['id'] ); ?>">
								<?php wp_nonce_field( 'pkmcp_reject_proposal' ); ?>
								<button type="submit" class="pkmcp-btn pkmcp-btn-secondary"><?php esc_html_e( 'Reject', 'pookie-mcp' ); ?></button>
							</form>

							<?php if ( $pkmcp_target > 0 && current_user_can( 'edit_post', $pkmcp_target ) ) : ?>
								<a class="pkmcp-btn pkmcp-btn-ghost" href="<?php echo esc_url( (string) get_edit_post_link( $pkmcp_target ) ); ?>"><?php esc_html_e( 'Open post', 'pookie-mcp' ); ?></a>
							<?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</div>
