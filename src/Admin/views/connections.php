<?php
/**
 * Connections screen.
 *
 * Answers three questions: is the server on, which apps are connected, and how
 * to connect another. One primary action at a time: "Create agent account"
 * until the agent account exists, then "Create connection".
 *
 * Word budget at rest with an agent account and connections listed: the
 * title, the state, two field labels, two card labels, one button, and a line
 * per connection. No sentences of explanation at rest.
 *
 * @package Pookie
 *
 * @var array<int, array<string, mixed>> $connections Connection rows.
 * @var bool                             $enabled     Whether the server answers.
 * @var string                           $endpoint    The MCP address.
 * @var \WP_User|null                    $agent       The agent account, if it exists.
 * @var bool                             $can_users   Whether this person may create users.
 * @var bool                             $app_ready   Whether Application Passwords are available.
 * @var array<string, mixed>|null        $fresh       A connection to show once, if one was just made.
 */

use Sovlix\PookieMCP\Policy\Profiles;

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a query argument to decide what to show. It changes nothing, so there is nothing to forge.
$pkmcp_notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';

$pkmcp_notices = array(
	'revoked'       => __( 'Disconnected.', 'pookie-mcp' ),
	'saved'         => __( 'Saved.', 'pookie-mcp' ),
	'agent_created' => __( 'Agent account created.', 'pookie-mcp' ),
	'connected'     => __( 'Setup finished.', 'pookie-mcp' ),
);

$pkmcp_errors = array(
	'error'             => __( 'That did not work.', 'pookie-mcp' ),
	'agent_failed'      => __( 'The agent account could not be created.', 'pookie-mcp' ),
	'connection_failed' => __( 'The connection could not be created. Check that Application Passwords are available.', 'pookie-mcp' ),
);

$pkmcp_names = Profiles::all();

?>
<div class="pkmcp-tw">
	<div class="pkmcp-max-w-4xl pkmcp-py-6 pkmcp-pr-6">

		<?php if ( isset( $pkmcp_notices[ $pkmcp_notice ] ) ) : ?>
			<div class="pkmcp-mb-4 pkmcp-rounded-md pkmcp-border pkmcp-border-hairline pkmcp-bg-success-tint pkmcp-px-4 pkmcp-py-3 pkmcp-text-body pkmcp-text-ink" role="status">
				<?php echo esc_html( $pkmcp_notices[ $pkmcp_notice ] ); ?>
			</div>
		<?php elseif ( isset( $pkmcp_errors[ $pkmcp_notice ] ) ) : ?>
			<div class="pkmcp-mb-4 pkmcp-rounded-md pkmcp-border pkmcp-border-danger pkmcp-bg-danger-tint pkmcp-px-4 pkmcp-py-3 pkmcp-text-body pkmcp-text-ink" role="alert">
				<?php echo esc_html( $pkmcp_errors[ $pkmcp_notice ] ); ?>
			</div>
		<?php endif; ?>

		<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-center pkmcp-gap-3 pkmcp-mb-4">
			<h1 class="pkmcp-text-screen pkmcp-text-ink pkmcp-m-0 pkmcp-p-0"><?php esc_html_e( 'Pookie MCP', 'pookie-mcp' ); ?></h1>

			<span class="pkmcp-pill <?php echo $enabled ? 'pkmcp-pill-pass' : 'pkmcp-pill-note'; ?>">
				<?php echo $enabled ? esc_html__( 'Answering', 'pookie-mcp' ) : esc_html__( 'Not answering', 'pookie-mcp' ); ?>
			</span>
		</div>

		<?php if ( is_array( $fresh ) ) : ?>
			<?php
			$pkmcp_fresh   = $fresh;
			$pkmcp_address = $endpoint;

			require PKMCP_PATH . 'src/Admin/views/partials/new-connection.php';
			?>
		<?php endif; ?>

		<?php if ( ! $app_ready ) : ?>
			<div class="pkmcp-mb-4 pkmcp-flex pkmcp-flex-wrap pkmcp-items-center pkmcp-gap-3 pkmcp-rounded-md pkmcp-border pkmcp-border-warning pkmcp-bg-warning-tint pkmcp-px-4 pkmcp-py-3" role="alert">
				<span class="pkmcp-grow pkmcp-text-body pkmcp-text-ink"><?php esc_html_e( 'Application Passwords are off on this site, so no app can sign in. They need https.', 'pookie-mcp' ); ?></span>
				<a class="pkmcp-btn pkmcp-btn-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=pookie-mcp-health' ) ); ?>"><?php esc_html_e( 'Open Health', 'pookie-mcp' ); ?></a>
			</div>
		<?php endif; ?>

		<?php if ( null === $agent ) : ?>
			<div class="pkmcp-card pkmcp-px-6 pkmcp-py-5 pkmcp-mb-4">
				<h2 class="pkmcp-text-section pkmcp-text-ink pkmcp-m-0 pkmcp-p-0"><?php esc_html_e( 'Agent account', 'pookie-mcp' ); ?></h2>
				<p class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-meta pkmcp-text-muted"><?php esc_html_e( 'Assistants act as this account. It can read, and write drafts.', 'pookie-mcp' ); ?></p>

				<?php if ( $can_users ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pkmcp-mt-4">
						<input type="hidden" name="action" value="pkmcp_create_agent">
						<?php wp_nonce_field( 'pkmcp_create_agent' ); ?>
						<button type="submit" class="pkmcp-btn pkmcp-btn-primary"><?php esc_html_e( 'Create agent account', 'pookie-mcp' ); ?></button>
					</form>
				<?php else : ?>
					<p class="pkmcp-m-0 pkmcp-mt-3 pkmcp-text-meta pkmcp-text-muted"><?php esc_html_e( 'An administrator who can add users can create it.', 'pookie-mcp' ); ?></p>
				<?php endif; ?>
			</div>
		<?php elseif ( $can_users && $app_ready ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pkmcp-card pkmcp-px-6 pkmcp-py-5 pkmcp-mb-4">
				<input type="hidden" name="action" value="pkmcp_create_connection">
				<?php wp_nonce_field( 'pkmcp_create_connection' ); ?>

				<?php
				$pkmcp_selected = Profiles::DEFAULT_PROFILE;

				require PKMCP_PATH . 'src/Admin/views/partials/connection-fields.php';
				?>

				<button type="submit" class="pkmcp-btn pkmcp-btn-primary pkmcp-mt-4"><?php esc_html_e( 'Create connection', 'pookie-mcp' ); ?></button>
			</form>
		<?php endif; ?>

		<?php if ( ! empty( $connections ) ) : ?>
			<div class="pkmcp-card pkmcp-overflow-hidden pkmcp-mb-4">
				<?php foreach ( $connections as $pkmcp_row ) : ?>
					<?php
					$pkmcp_active  = 'active' === $pkmcp_row['status'];
					$pkmcp_profile = (string) $pkmcp_row['profile'];
					$pkmcp_label   = isset( $pkmcp_names[ $pkmcp_profile ]['label'] ) ? $pkmcp_names[ $pkmcp_profile ]['label'] : $pkmcp_names[ Profiles::READ ]['label'];
					?>
					<div class="pkmcp-row">
						<div class="pkmcp-grow pkmcp-min-w-0">
							<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-baseline pkmcp-gap-x-3 pkmcp-gap-y-1">
								<span class="pkmcp-text-body pkmcp-font-medium pkmcp-text-ink"><?php echo esc_html( $pkmcp_row['label'] ); ?></span>
								<span class="pkmcp-text-meta pkmcp-text-muted"><?php echo esc_html( $pkmcp_label ); ?></span>
								<span class="pkmcp-text-meta pkmcp-text-muted">
									<?php
									echo empty( $pkmcp_row['last_used_at'] )
										? esc_html__( 'Never used', 'pookie-mcp' )
										: esc_html(
											sprintf(
												/* translators: %s: how long ago, for example "2 minutes" */
												__( 'Used %s ago', 'pookie-mcp' ),
												human_time_diff( strtotime( $pkmcp_row['last_used_at'] . ' UTC' ) )
											)
										);
									?>
								</span>
							</div>
						</div>

						<div class="pkmcp-shrink-0 pkmcp-flex pkmcp-items-center pkmcp-gap-2">
							<?php if ( $pkmcp_active ) : ?>
								<a
									class="pkmcp-btn pkmcp-btn-secondary pkmcp-whitespace-nowrap"
									href="
									<?php
									echo esc_url(
										add_query_arg(
											array(
												'page' => 'pookie-mcp-permissions',
												'connection' => $pkmcp_row['id'],
											),
											admin_url( 'admin.php' )
										)
									);
									?>
									"
								><?php esc_html_e( 'Permissions', 'pookie-mcp' ); ?></a>

								<?php if ( $can_users ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="pkmcp_revoke">
										<input type="hidden" name="connection_id" value="<?php echo esc_attr( $pkmcp_row['id'] ); ?>">
										<?php wp_nonce_field( 'pkmcp_revoke' ); ?>
										<button type="submit" class="pkmcp-btn pkmcp-btn-secondary pkmcp-whitespace-nowrap"><?php esc_html_e( 'Disconnect', 'pookie-mcp' ); ?></button>
									</form>
								<?php endif; ?>
							<?php else : ?>
								<span class="pkmcp-pill pkmcp-pill-note"><?php esc_html_e( 'Disconnected', 'pookie-mcp' ); ?></span>
							<?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pkmcp-card pkmcp-overflow-hidden">
			<input type="hidden" name="action" value="pkmcp_save">
			<?php wp_nonce_field( 'pkmcp_save' ); ?>

			<div class="pkmcp-row">
				<div class="pkmcp-grow pkmcp-min-w-0">
					<label for="pookie-mcp-address" class="pkmcp-block pkmcp-text-body pkmcp-font-medium pkmcp-text-ink"><?php esc_html_e( 'Address', 'pookie-mcp' ); ?></label>
					<input
						type="text"
						id="pookie-mcp-address"
						readonly
						value="<?php echo esc_attr( $endpoint ); ?>"
						data-pkmcp-select
						class="pkmcp-mt-1 pkmcp-w-full pkmcp-rounded-sm pkmcp-border pkmcp-border-edge pkmcp-bg-sunken pkmcp-px-3 pkmcp-py-2 pkmcp-font-mono pkmcp-text-code pkmcp-text-ink"
					>
				</div>
			</div>

			<div class="pkmcp-row">
				<div class="pkmcp-grow pkmcp-min-w-0">
					<label class="pkmcp-flex pkmcp-items-center pkmcp-gap-2 pkmcp-cursor-pointer">
						<input type="checkbox" name="pkmcp_enabled" value="1" <?php checked( $enabled ); ?>>
						<span class="pkmcp-text-body pkmcp-text-ink"><?php esc_html_e( 'Let connected apps reach this site', 'pookie-mcp' ); ?></span>
					</label>
				</div>

				<button type="submit" class="pkmcp-btn pkmcp-btn-secondary pkmcp-shrink-0"><?php esc_html_e( 'Save', 'pookie-mcp' ); ?></button>
			</div>
		</form>
	</div>
</div>
