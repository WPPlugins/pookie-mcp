<?php
/**
 * Privacy screen.
 *
 * The answer to "where does my data go", in the place somebody looks for it,
 * with the whole list rather than the flattering half of it.
 *
 * Rows, never cards. Each destination is a detected fact about the plugin, not
 * something anybody decides here, and four identical cards would be a wall of
 * tiles. The details sit inside the row, because the reader arrived with one
 * question and only some of them have the second one.
 *
 * **The row is the control.** The first version put a "What is sent" link
 * inside each row, which put the same five words on the screen four times.
 * Several items differing only by nothing at all is the loudest tell that a
 * screen was generated rather than written, so the label went and the row
 * itself opens.
 *
 * Word budget at rest: **forty five words**, measured in a browser rather than
 * counted here. That is over the twenty this project holds itself to, and is
 * the right number for a screen whose entire job is enumeration. The rule that
 * bites is the other one, and it is met: **no sentences of explanation at
 * rest**. Every sentence is inside a row somebody opened on purpose.
 *
 * @package PookieMCP
 *
 * @var array<int, array<string, string>> $destinations Everything that can leave.
 * @var string                            $inbound      How connected assistants work.
 * @var bool                              $can_edit     Whether this person may edit the site's policy.
 */

use Sovlix\PookieMCP\Admin\Icons;

defined( 'ABSPATH' ) || exit;

?>
<div class="pkmcp-tw">
	<div class="pkmcp-max-w-4xl pkmcp-py-6 pkmcp-pr-6">

		<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-center pkmcp-gap-3 pkmcp-mb-4">
			<h1 class="pkmcp-text-screen pkmcp-text-ink pkmcp-m-0 pkmcp-p-0"><?php esc_html_e( 'Privacy', 'pookie-mcp' ); ?></h1>

			<span class="pkmcp-pill pkmcp-pill-pass"><?php esc_html_e( 'Nothing sent to us', 'pookie-mcp' ); ?></span>

			<span class="pkmcp-grow"></span>

			<?php if ( $can_edit ) : ?>
				<?php
				/*
				 * A button that lands on the exact screen, never a link to
				 * documentation. WordPress already collects suggested policy
				 * text from every plugin, and this plugin has contributed its
				 * own, so the useful thing to do from here is go and use it.
				 */
				?>
				<a class="pkmcp-btn pkmcp-btn-primary" href="<?php echo esc_url( admin_url( 'options-privacy.php?tab=policyguide' ) ); ?>">
					<?php esc_html_e( 'Add this to my privacy policy', 'pookie-mcp' ); ?>
				</a>
			<?php endif; ?>
		</div>

		<div class="pkmcp-card pkmcp-overflow-hidden">
			<?php foreach ( $destinations as $pkmcp_place ) : ?>
				<details class="pkmcp-disclosure-row">
					<summary>
						<span class="pkmcp-text-subtle pkmcp-mt-0.5"><?php echo wp_kses( Icons::direction( 'out' ), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?></span>

						<span class="pkmcp-grow pkmcp-min-w-0 pkmcp-flex pkmcp-flex-wrap pkmcp-items-baseline pkmcp-gap-x-3 pkmcp-gap-y-1">
							<span class="pkmcp-text-body pkmcp-font-medium pkmcp-text-ink"><?php echo esc_html( $pkmcp_place['where'] ); ?></span>
							<span class="pkmcp-text-meta pkmcp-text-subtle"><?php echo esc_html( $pkmcp_place['when'] ); ?></span>
						</span>

						<span class="pkmcp-text-subtle pkmcp-mt-1"><?php echo wp_kses( Icons::chevron(), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?></span>
					</summary>

					<div class="pkmcp-pl-14 pkmcp-pr-6 pkmcp-pb-4">
						<p class="pkmcp-m-0 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]">
							<?php echo esc_html( $pkmcp_place['sent'] ); ?>
						</p>

						<p class="pkmcp-m-0 pkmcp-mt-2 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]">
							<span class="pkmcp-text-ink pkmcp-font-medium"><?php esc_html_e( 'Never sent.', 'pookie-mcp' ); ?></span>
							<?php echo esc_html( $pkmcp_place['never'] ); ?>
						</p>

						<?php if ( '' !== $pkmcp_place['note'] ) : ?>
							<p class="pkmcp-m-0 pkmcp-mt-2 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]">
								<?php echo esc_html( $pkmcp_place['note'] ); ?>
							</p>
						<?php endif; ?>
					</div>
				</details>
			<?php endforeach; ?>

			<?php
			/*
			 * Last, and pointing the other way. Every row above is something
			 * leaving; this one is the thing people get backwards, which is
			 * that a connected assistant asks and the site answers. The arrow
			 * says it before the words do.
			 */
			?>
			<details class="pkmcp-disclosure-row">
				<summary>
					<span class="pkmcp-text-subtle pkmcp-mt-0.5"><?php echo wp_kses( Icons::direction( 'in' ), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?></span>

					<span class="pkmcp-grow pkmcp-min-w-0 pkmcp-flex pkmcp-flex-wrap pkmcp-items-baseline pkmcp-gap-x-3 pkmcp-gap-y-1">
						<span class="pkmcp-text-body pkmcp-font-medium pkmcp-text-ink"><?php esc_html_e( 'Assistants you connect', 'pookie-mcp' ); ?></span>
						<span class="pkmcp-text-meta pkmcp-text-subtle"><?php esc_html_e( 'They ask, your site answers', 'pookie-mcp' ); ?></span>
					</span>

					<span class="pkmcp-text-subtle pkmcp-mt-1"><?php echo wp_kses( Icons::chevron(), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?></span>
				</summary>

				<div class="pkmcp-pl-14 pkmcp-pr-6 pkmcp-pb-4">
					<p class="pkmcp-m-0 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]">
						<?php echo esc_html( $inbound ); ?>
					</p>

					<p class="pkmcp-m-0 pkmcp-mt-2 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]">
						<?php esc_html_e( 'Disconnect any of them on the Connections screen and it stops working immediately.', 'pookie-mcp' ); ?>
					</p>
				</div>
			</details>
		</div>
	</div>
</div>
