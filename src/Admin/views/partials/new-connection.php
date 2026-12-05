<?php
/**
 * The one time a connection's password is shown.
 *
 * Shown once and never again, so it says so before the value. The config
 * block is already filled in, so the person copies one thing.
 *
 * @package PookieMCP
 *
 * @var array<string, mixed> $pkmcp_fresh   Username, password and client id of the new connection.
 * @var string               $pkmcp_address The MCP address.
 */

use Sovlix\PookieMCP\Setup\Clients;

defined( 'ABSPATH' ) || exit;

$pkmcp_client = Clients::find( (string) $pkmcp_fresh['client'] );
$pkmcp_client = null === $pkmcp_client ? Clients::find( 'other' ) : $pkmcp_client;
$pkmcp_block  = Clients::fill( $pkmcp_client['config'], $pkmcp_address );

?>
<div class="pkmcp-mb-4 pkmcp-rounded-md pkmcp-border pkmcp-border-primary pkmcp-bg-primary-tint pkmcp-p-4">
	<p class="pkmcp-m-0 pkmcp-mb-3 pkmcp-text-body pkmcp-font-medium pkmcp-text-ink" role="status">
		<?php esc_html_e( 'Connection created. Copy this now; it is shown once.', 'pookie-mcp' ); ?>
	</p>

	<?php if ( '' !== (string) $pkmcp_client['file'] ) : ?>
		<p class="pkmcp-m-0 pkmcp-mb-2 pkmcp-text-meta pkmcp-text-muted">
			<?php
			printf(
				/* translators: %s: a file name */
				esc_html__( 'Paste into %s', 'pookie-mcp' ),
				'<code class="pkmcp-code">' . esc_html( $pkmcp_client['file'] ) . '</code>'
			);
			?>
		</p>
	<?php endif; ?>

	<div class="pkmcp-flex pkmcp-items-start pkmcp-gap-2">
		<label class="pkmcp-sr-only" for="pookie-mcp-config"><?php echo esc_html( $pkmcp_client['name'] ); ?></label>
		<textarea
			id="pookie-mcp-config"
			readonly
			data-pkmcp-basic-user="<?php echo esc_attr( (string) $pkmcp_fresh['username'] ); ?>"
			data-pkmcp-basic-pass="<?php echo esc_attr( (string) $pkmcp_fresh['password'] ); ?>"
			rows="<?php echo (int) max( 3, min( 12, substr_count( $pkmcp_block, "\n" ) + 1 ) ); ?>"
			class="pkmcp-grow pkmcp-min-w-0 pkmcp-p-3 pkmcp-rounded-md pkmcp-border pkmcp-border-edge pkmcp-bg-surface pkmcp-font-mono pkmcp-text-code pkmcp-text-ink"
		><?php echo esc_textarea( $pkmcp_block ); ?></textarea>
		<button
			type="button"
			class="pkmcp-btn pkmcp-btn-secondary"
			data-pkmcp-copy-from="pookie-mcp-config"
			data-pkmcp-copied="<?php esc_attr_e( 'Copied', 'pookie-mcp' ); ?>"
			data-pkmcp-label="<?php esc_attr_e( 'Copy', 'pookie-mcp' ); ?>"
		>
			<?php esc_html_e( 'Copy', 'pookie-mcp' ); ?>
		</button>
	</div>

	<details class="pkmcp-disclosure pkmcp-mt-3">
		<summary>
			<?php echo wp_kses( \Sovlix\PookieMCP\Admin\Icons::chevron(), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?>
			<?php esc_html_e( 'Address, user name and password', 'pookie-mcp' ); ?>
		</summary>

		<dl class="pkmcp-m-0 pkmcp-mt-2 pkmcp-text-code pkmcp-font-mono pkmcp-text-ink">
			<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-gap-x-2">
				<dt class="pkmcp-text-muted"><?php esc_html_e( 'Address', 'pookie-mcp' ); ?></dt>
				<dd class="pkmcp-m-0 pkmcp-break-all"><?php echo esc_html( $pkmcp_address ); ?></dd>
			</div>
			<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-gap-x-2">
				<dt class="pkmcp-text-muted"><?php esc_html_e( 'User name', 'pookie-mcp' ); ?></dt>
				<dd class="pkmcp-m-0"><?php echo esc_html( (string) $pkmcp_fresh['username'] ); ?></dd>
			</div>
			<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-gap-x-2">
				<dt class="pkmcp-text-muted"><?php esc_html_e( 'Application Password', 'pookie-mcp' ); ?></dt>
				<dd class="pkmcp-m-0"><?php echo esc_html( (string) $pkmcp_fresh['password'] ); ?></dd>
			</div>
		</dl>
	</details>
</div>
