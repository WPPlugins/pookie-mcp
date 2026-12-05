<?php
/**
 * Permissions for one connection.
 *
 * What this screen refuses to hide: when a higher layer overrides a setting,
 * the row says so. **It no longer shows three dead radios beside the reason.**
 * A locked row now reads as what it is, a decision already made somewhere else,
 * because a switch that does nothing teaches people to distrust every switch on
 * the page, and this screen has a hundred and fourteen of them.
 *
 * Two forms, one primary action. The access level above can only be narrowed by
 * the list below, never widened, and that sentence sits between them rather
 * than in a tooltip nobody opens.
 *
 * The policy labels are `$pkmcp_policy_labels` rather than the obvious
 * `$pkmcp_choices`, and the reason is a bug that PHPCS and the test suite
 * both missed. `require` shares scope, and the profile-choice partial below
 * assigns `$pkmcp_choices` for its own three cards, so every row on this
 * screen offered "read / content / full" instead of "Just do it / Ask me first
 * / Never". It was only visible in a browser. A test now fails when a partial
 * and the view that includes it write to the same name.
 *
 * @package PookieMCP
 *
 * @var \Sovlix\PookieMCP\Auth\Connection|null $connection The connection being edited.
 * @var array<string, mixed>                 $abilities  Every registered ability.
 */

use Sovlix\PookieMCP\Policy\Policy;

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a query argument to decide what to show. It changes nothing, so there is nothing to forge.
$pkmcp_notice = isset( $_GET['notice'] ) ? sanitize_text_field( wp_unslash( $_GET['notice'] ) ) : '';

$pkmcp_reasons = array(
	'outside_profile'      => __( 'Not in this access level', 'pookie-mcp' ),
	'tool_not_allowed'     => __( 'Not in this connection list', 'pookie-mcp' ),
	'read_only_connection' => __( 'This connection is read only', 'pookie-mcp' ),
);

$pkmcp_policy_labels = array(
	Policy::ALLOW => __( 'Just do it', 'pookie-mcp' ),
	Policy::ASK   => __( 'Ask me first', 'pookie-mcp' ),
	Policy::DENY  => __( 'Never', 'pookie-mcp' ),
);

?>
<div class="pkmcp-tw">
	<div class="pkmcp-max-w-4xl pkmcp-py-6 pkmcp-pr-6">

		<?php if ( null === $connection ) : ?>
			<h1 class="pkmcp-text-screen pkmcp-text-ink pkmcp-m-0 pkmcp-p-0 pkmcp-mb-4"><?php esc_html_e( 'Permissions', 'pookie-mcp' ); ?></h1>

			<div class="pkmcp-card pkmcp-px-6 pkmcp-py-8">
				<p class="pkmcp-m-0 pkmcp-text-body pkmcp-text-ink"><?php esc_html_e( 'That connection no longer exists.', 'pookie-mcp' ); ?></p>
				<a class="pkmcp-btn pkmcp-btn-secondary pkmcp-mt-4" href="<?php echo esc_url( admin_url( 'admin.php?page=pookie-mcp' ) ); ?>">
					<?php esc_html_e( 'Back to connections', 'pookie-mcp' ); ?>
				</a>
			</div>
		<?php else : ?>

			<?php if ( 'saved' === $pkmcp_notice ) : ?>
				<div class="pkmcp-mb-4 pkmcp-rounded-md pkmcp-border pkmcp-border-hairline pkmcp-bg-success-tint pkmcp-px-4 pkmcp-py-3 pkmcp-text-body pkmcp-text-ink" role="status">
					<?php esc_html_e( 'Saved.', 'pookie-mcp' ); ?>
				</div>
			<?php endif; ?>

			<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-center pkmcp-gap-3 pkmcp-mb-4">
				<h1 class="pkmcp-text-screen pkmcp-text-ink pkmcp-m-0 pkmcp-p-0"><?php esc_html_e( 'Permissions', 'pookie-mcp' ); ?></h1>
				<span class="pkmcp-text-meta pkmcp-text-subtle"><?php echo esc_html( $connection->label() ); ?></span>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pkmcp-card pkmcp-px-6 pkmcp-py-5 pkmcp-mb-3">
				<input type="hidden" name="action" value="pkmcp_save_profile">
				<input type="hidden" name="connection_id" value="<?php echo esc_attr( $connection->id() ); ?>">
				<?php wp_nonce_field( 'pkmcp_save_profile' ); ?>

				<?php
				$pkmcp_selected = $connection->profile();
				$pkmcp_field    = 'profile';

				require PKMCP_PATH . 'src/Admin/views/partials/profile-choice.php';
				?>

				<button type="submit" class="pkmcp-btn pkmcp-btn-secondary pkmcp-mt-4"><?php esc_html_e( 'Save access', 'pookie-mcp' ); ?></button>
			</form>

			<p class="pkmcp-m-0 pkmcp-mb-3 pkmcp-text-meta pkmcp-text-muted pkmcp-max-w-[68ch]">
				<?php esc_html_e( 'The list below can only narrow what the choice above allows, never widen it.', 'pookie-mcp' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="pkmcp_save_permissions">
				<input type="hidden" name="connection_id" value="<?php echo esc_attr( $connection->id() ); ?>">
				<?php wp_nonce_field( 'pkmcp_save_permissions' ); ?>

				<div class="pkmcp-card pkmcp-overflow-hidden">
					<?php foreach ( $abilities as $pkmcp_slug => $pkmcp_ability ) : ?>
						<?php
						$pkmcp_reason  = Policy::explain( $connection, $pkmcp_slug );
						$pkmcp_current = Policy::resolve( $connection, $pkmcp_slug );
						$pkmcp_locked  = isset( $pkmcp_reasons[ $pkmcp_reason ] );
						$pkmcp_default = Policy::default_for( $pkmcp_slug );
						?>
						<div class="pkmcp-row">
							<div class="pkmcp-grow pkmcp-min-w-0">
								<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-baseline pkmcp-gap-x-3 pkmcp-gap-y-1">
									<span class="pkmcp-text-body pkmcp-font-medium pkmcp-text-ink"><?php echo esc_html( $pkmcp_ability->label() ); ?></span>
									<code class="pkmcp-code"><?php echo esc_html( $pkmcp_slug ); ?></code>
								</div>

								<p class="pkmcp-m-0 pkmcp-mt-0.5 pkmcp-text-meta pkmcp-text-subtle">
									<?php if ( $pkmcp_locked ) : ?>
										<?php echo esc_html( $pkmcp_reasons[ $pkmcp_reason ] ); ?>
									<?php elseif ( 'per_tool' === $pkmcp_reason ) : ?>
										<?php esc_html_e( 'Set by you', 'pookie-mcp' ); ?>
									<?php else : ?>
										<?php
										printf(
											/* translators: %s: the shipped default for this tool */
											esc_html__( 'Default (%s)', 'pookie-mcp' ),
											esc_html( $pkmcp_default )
										);
										?>
									<?php endif; ?>
								</p>
							</div>

							<div class="pkmcp-shrink-0">
								<?php if ( $pkmcp_locked ) : ?>
									<?php
									/*
									 * A pill, not three disabled radios. The
									 * decision has already been made a layer up,
									 * so this row states the outcome rather than
									 * offering a control that would refuse.
									 */
									?>
									<span class="pkmcp-pill pkmcp-pill-note">
										<?php echo esc_html( isset( $pkmcp_policy_labels[ $pkmcp_current ] ) ? $pkmcp_policy_labels[ $pkmcp_current ] : $pkmcp_current ); ?>
									</span>
								<?php else : ?>
									<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-center pkmcp-gap-1">
										<?php foreach ( array_intersect_key( $pkmcp_policy_labels, array_flip( Policy::choices( $pkmcp_slug ) ) ) as $pkmcp_value => $pkmcp_text ) : ?>
											<label class="pkmcp-radio">
												<input
													type="radio"
													name="policy[<?php echo esc_attr( $pkmcp_slug ); ?>]"
													value="<?php echo esc_attr( $pkmcp_value ); ?>"
													<?php checked( $pkmcp_current, $pkmcp_value ); ?>
												>
												<?php echo esc_html( $pkmcp_text ); ?>
											</label>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<button type="submit" class="pkmcp-btn pkmcp-btn-primary pkmcp-mt-4"><?php esc_html_e( 'Save permissions', 'pookie-mcp' ); ?></button>
			</form>

			<p class="pkmcp-m-0 pkmcp-mt-3 pkmcp-text-meta pkmcp-text-muted pkmcp-max-w-[68ch]">
				<?php esc_html_e( 'A permission here can never let an assistant do something the WordPress account behind it cannot do.', 'pookie-mcp' ); ?>
			</p>
		<?php endif; ?>
	</div>
</div>
