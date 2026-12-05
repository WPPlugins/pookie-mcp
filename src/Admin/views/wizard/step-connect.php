<?php
/**
 * Step 3: create a connection, then copy it once.
 *
 * Before: which app, and what it may do, with "Create connection" as the
 * footer's one action. After: the filled-in config for that app, shown once,
 * and Continue.
 *
 * @package PookieMCP
 *
 * @var array<string, mixed> $context Address, agent, the fresh connection and readiness.
 */

use Sovlix\PookieMCP\Policy\Profiles;

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a query argument to decide what to show. It changes nothing, so there is nothing to forge.
$pkmcp_notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';

?>
<h2 class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-center pkmcp-gap-2 pkmcp-text-screen pkmcp-text-ink pkmcp-m-0 pkmcp-mb-4">
	<?php esc_html_e( 'Connect an app', 'pookie-mcp' ); ?>
	<span class="pkmcp-pill pkmcp-pill-pass"><?php esc_html_e( 'Answering', 'pookie-mcp' ); ?></span>
</h2>

<?php if ( 'connection_failed' === $pkmcp_notice ) : ?>
	<div class="pkmcp-mb-4 pkmcp-rounded-md pkmcp-border pkmcp-border-danger pkmcp-bg-danger-tint pkmcp-px-4 pkmcp-py-3 pkmcp-text-body pkmcp-text-ink" role="alert">
		<?php esc_html_e( 'The connection could not be created.', 'pookie-mcp' ); ?>
	</div>
<?php endif; ?>

<?php if ( is_array( $context['fresh'] ) ) : ?>
	<?php
	$pkmcp_fresh   = $context['fresh'];
	$pkmcp_address = $context['address'];

	require PKMCP_PATH . 'src/Admin/views/partials/new-connection.php';
	?>
<?php elseif ( ! empty( $context['made'] ) ) : ?>
	<p class="pkmcp-m-0 pkmcp-text-body pkmcp-text-muted"><?php esc_html_e( 'Connection created.', 'pookie-mcp' ); ?></p>
<?php elseif ( empty( $context['agent'] ) ) : ?>
	<p class="pkmcp-m-0 pkmcp-text-body pkmcp-text-muted"><?php esc_html_e( 'Go back and create the agent account first.', 'pookie-mcp' ); ?></p>
<?php elseif ( empty( $context['app_ready'] ) ) : ?>
	<p class="pkmcp-m-0 pkmcp-text-body pkmcp-text-muted"><?php esc_html_e( 'Application Passwords are off on this site. They need https.', 'pookie-mcp' ); ?></p>
<?php elseif ( empty( $context['can_users'] ) ) : ?>
	<p class="pkmcp-m-0 pkmcp-text-body pkmcp-text-muted"><?php esc_html_e( 'An administrator who can add users can create connections.', 'pookie-mcp' ); ?></p>
<?php else : ?>
	<?php
	$pkmcp_selected = Profiles::DEFAULT_PROFILE;

	require PKMCP_PATH . 'src/Admin/views/partials/connection-fields.php';
	?>
<?php endif; ?>
