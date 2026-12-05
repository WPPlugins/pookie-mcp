<?php
/**
 * Step 2: the agent account.
 *
 * Assistants act as this account, never as the person setting them up. Until
 * it exists, creating it is the step's one action and Continue is disabled.
 *
 * Word budget at rest without an account: the headline (4), one line (9),
 * the button (3). With one: the headline, the account name, Continue.
 *
 * @package PookieMCP
 *
 * @var array<string, mixed> $context Agent account and capability.
 */

defined( 'ABSPATH' ) || exit;

$pkmcp_agent = $context['agent'];

?>
<h2 class="pkmcp-text-screen pkmcp-text-ink pkmcp-m-0 pkmcp-mb-1">
	<?php
	echo null === $pkmcp_agent
		? esc_html__( 'Create the agent account', 'pookie-mcp' )
		: esc_html__( 'Agent account ready', 'pookie-mcp' );
	?>
</h2>

<?php if ( null === $pkmcp_agent ) : ?>
	<p class="pkmcp-m-0 pkmcp-mb-5 pkmcp-text-body pkmcp-text-muted">
		<?php esc_html_e( 'Assistants act as this account. It cannot publish or delete.', 'pookie-mcp' ); ?>
	</p>

	<?php if ( $context['can_users'] ) : ?>
		<a
			class="pkmcp-btn pkmcp-btn-primary"
			href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pkmcp_setup_agent' ), 'pkmcp_setup_agent' ) ); ?>"
		>
			<?php esc_html_e( 'Create agent account', 'pookie-mcp' ); ?>
		</a>
	<?php else : ?>
		<p class="pkmcp-m-0 pkmcp-text-meta pkmcp-text-muted"><?php esc_html_e( 'An administrator who can add users can create it.', 'pookie-mcp' ); ?></p>
	<?php endif; ?>
<?php else : ?>
	<p class="pkmcp-m-0 pkmcp-text-body pkmcp-text-muted" role="status">
		<span class="pkmcp-pill pkmcp-pill-pass"><?php esc_html_e( 'Created', 'pookie-mcp' ); ?></span>
		<code class="pkmcp-code pkmcp-ml-2"><?php echo esc_html( $pkmcp_agent->user_login ); ?></code>
	</p>
<?php endif; ?>
