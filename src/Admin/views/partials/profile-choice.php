<?php
/**
 * The access choice: three cards and a link.
 *
 * S3 in DESIGN.md, built as a partial because the wizard renders the same
 * component. The design work is spent once on the piece that gets reused.
 *
 * Word budget at rest: the question (7), three card labels (4), and
 * "Recommended" (1). **Twelve words.** Three competing choices, because the
 * custom path is a link rather than a fourth card, and Miller's rule of three
 * holds. Zero sentences of explanation: the counts do that work, and one
 * disclosure covers all three at once rather than repeating a sentence per card
 * with a swapped noun.
 *
 * **The token cost is the part no competitor shows.** A catalogue of 240 tools
 * is presented everywhere as a feature, and it is a bill: every schema is sent
 * at handshake and carried on every request after. Putting the number on the
 * card turns a boast back into a price.
 *
 * @package PookieMCP
 *
 * @var string $pkmcp_selected Currently chosen profile slug.
 * @var string $pkmcp_field    Form field name.
 */

use Sovlix\PookieMCP\Policy\Profiles;

defined( 'ABSPATH' ) || exit;

$pkmcp_choices = array( Profiles::READ, Profiles::CONTENT );
$pkmcp_labels  = Profiles::all();

?>
<fieldset class="pkmcp-border-0 pkmcp-p-0 pkmcp-m-0">
	<legend class="pkmcp-text-section pkmcp-text-ink pkmcp-p-0 pkmcp-mb-3">
		<?php esc_html_e( 'What should it be allowed to do?', 'pookie-mcp' ); ?>
	</legend>

	<div class="pkmcp-grid pkmcp-gap-3 pkmcp-grid-cols-1 sm:pkmcp-grid-cols-2">
		<?php foreach ( $pkmcp_choices as $pkmcp_slug ) : ?>
			<?php
			$pkmcp_cost = Profiles::cost( $pkmcp_slug );
			$pkmcp_on   = $pkmcp_slug === $pkmcp_selected;
			?>
			<label class="pkmcp-choice <?php echo $pkmcp_on ? 'pkmcp-choice-on' : ''; ?>">
				<input
					type="radio"
					class="pkmcp-sr-only"
					name="<?php echo esc_attr( $pkmcp_field ); ?>"
					value="<?php echo esc_attr( $pkmcp_slug ); ?>"
					<?php checked( $pkmcp_on ); ?>
				>

				<span class="pkmcp-block pkmcp-text-body pkmcp-font-medium pkmcp-text-ink">
					<?php echo esc_html( $pkmcp_labels[ $pkmcp_slug ]['label'] ); ?>
				</span>

				<span class="pkmcp-block pkmcp-mt-2 pkmcp-code">
					<?php
					printf(
						/* translators: %d: how many tools this profile offers */
						esc_html( _n( '%d tool', '%d tools', $pkmcp_cost['tools'], 'pookie-mcp' ) ),
						(int) $pkmcp_cost['tools']
					);
					?>
				</span>

				<span class="pkmcp-block pkmcp-code">
					<?php
					printf(
						/* translators: %s: estimated number of tokens, already formatted */
						esc_html__( '~%s tokens', 'pookie-mcp' ),
						esc_html( number_format_i18n( $pkmcp_cost['tokens'] ) )
					);
					?>
				</span>

				<?php if ( Profiles::DEFAULT_PROFILE === $pkmcp_slug ) : ?>
					<span class="pkmcp-pill pkmcp-pill-pass pkmcp-mt-3"><?php esc_html_e( 'Recommended', 'pookie-mcp' ); ?></span>
				<?php endif; ?>
			</label>
		<?php endforeach; ?>
	</div>

	<details class="pkmcp-disclosure pkmcp-mt-3">
		<summary>
			<?php echo wp_kses( \Sovlix\PookieMCP\Admin\Icons::chevron(), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?>
			<?php esc_html_e( 'What is the difference?', 'pookie-mcp' ); ?>
		</summary>

		<dl class="pkmcp-m-0 pkmcp-mt-2 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]">
			<?php foreach ( $pkmcp_choices as $pkmcp_slug ) : ?>
				<dt class="pkmcp-font-medium pkmcp-text-ink pkmcp-mt-2"><?php echo esc_html( $pkmcp_labels[ $pkmcp_slug ]['label'] ); ?></dt>
				<dd class="pkmcp-m-0"><?php echo esc_html( $pkmcp_labels[ $pkmcp_slug ]['summary'] ); ?></dd>
			<?php endforeach; ?>
		</dl>

		<p class="pkmcp-mt-2 pkmcp-mb-0 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]">
			<?php esc_html_e( 'Every one of these can be changed later, and every change can be taken back.', 'pookie-mcp' ); ?>
		</p>
	</details>
</fieldset>
