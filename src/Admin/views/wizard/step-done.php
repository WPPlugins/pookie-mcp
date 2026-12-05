<?php
/**
 * Step 4: connected, now try it.
 *
 * **This is the peak-end moment and the only place cuteness is allowed.** One
 * spring on the mark, then it settles, and it never appears at this size
 * anywhere else in the plugin.
 *
 * It ends in doing rather than staring. A blank chat window is where a
 * non-technical person gives up, so the screen hands over five prompts ordered
 * easy to ambitious, each one copyable, and a live row that fills in the moment
 * the assistant actually calls something.
 *
 * Word budget at rest: "Connected." (1), "Try asking" (2), "Waiting for the
 * first call" (5), "Finish" (1). **Nine words.** The prompts are content, and
 * they are the point of the screen.
 *
 * @package PookieMCP
 *
 * @var array<string, mixed> $context Starter prompts and the watch nonce.
 */

use Sovlix\PookieMCP\Admin\Pookie;

defined( 'ABSPATH' ) || exit;

?>
<div class="pkmcp-text-center pkmcp-mb-6">
	<?php echo wp_kses( Pookie::svg( Pookie::DONE, 88 ), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?>

	<h2 class="pkmcp-text-screen pkmcp-text-ink pkmcp-m-0 pkmcp-mt-3"><?php esc_html_e( 'Connected.', 'pookie-mcp' ); ?></h2>
</div>

<p class="pkmcp-m-0 pkmcp-mb-2 pkmcp-text-meta pkmcp-text-muted pkmcp-uppercase pkmcp-tracking-wide">
	<?php esc_html_e( 'Try asking', 'pookie-mcp' ); ?>
</p>

<div class="pkmcp-flex pkmcp-flex-col pkmcp-gap-2 pkmcp-mb-6">
	<?php foreach ( $context['prompts'] as $pkmcp_index => $pkmcp_prompt ) : ?>
		<?php $pkmcp_pid = 'pookie-mcp-prompt-' . (int) $pkmcp_index; ?>
		<div class="pkmcp-flex pkmcp-items-center pkmcp-gap-2">
			<?php
			/*
			 * Numbered, because five fields all announcing "Starter prompt"
			 * give somebody using a screen reader five identical labels and no
			 * way to tell which one they are on.
			 */
			?>
			<label class="pkmcp-sr-only" for="<?php echo esc_attr( $pkmcp_pid ); ?>">
				<?php
				printf(
					/* translators: %d: which prompt this is */
					esc_html__( 'Starter prompt %d', 'pookie-mcp' ),
					(int) $pkmcp_index + 1
				);
				?>
			</label>
			<input
				id="<?php echo esc_attr( $pkmcp_pid ); ?>"
				type="text"
				readonly
				value="<?php echo esc_attr( $pkmcp_prompt ); ?>"
				class="pkmcp-grow pkmcp-min-w-0 pkmcp-h-9 pkmcp-px-3 pkmcp-rounded-sm pkmcp-border pkmcp-border-hairline pkmcp-bg-sunken pkmcp-text-body pkmcp-text-ink"
			>
			<button
				type="button"
				class="pkmcp-btn pkmcp-btn-ghost"
				data-pkmcp-copy-from="<?php echo esc_attr( $pkmcp_pid ); ?>"
				data-pkmcp-copied="<?php esc_attr_e( 'Copied', 'pookie-mcp' ); ?>"
				data-pkmcp-label="<?php esc_attr_e( 'Copy', 'pookie-mcp' ); ?>"
			>
				<?php esc_html_e( 'Copy', 'pookie-mcp' ); ?>
			</button>
		</div>
	<?php endforeach; ?>
</div>

<?php
/*
 * The live row. It says what it is waiting for, and it fills in the moment a
 * tool is actually called, which is the difference between believing the setup
 * worked and seeing it work.
 */
?>
<div
	id="pookie-mcp-first-call"
	class="pkmcp-flex pkmcp-items-center pkmcp-gap-3 pkmcp-rounded-md pkmcp-border pkmcp-border-hairline pkmcp-bg-sunken pkmcp-px-4 pkmcp-py-3"
	data-pkmcp-watch="<?php echo esc_attr( $context['watch_nonce'] ); ?>"
	data-pkmcp-since="<?php echo esc_attr( $context['since'] ); ?>"
	role="status"
>
	<?php
	/*
	 * A dot, not the mark. The mark goes large exactly once on this screen and
	 * a second one three inches below it makes neither of them the moment.
	 */
	?>
	<span class="pkmcp-dot" aria-hidden="true"></span>
	<span class="pkmcp-text-body pkmcp-text-muted"><?php esc_html_e( 'Waiting for the first call', 'pookie-mcp' ); ?></span>
</div>
