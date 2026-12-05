<?php
/**
 * The setup shell.
 *
 * Header, four-segment progress, body, footer. The shell never moves between
 * steps: only the body changes, so the Back and Continue buttons stay exactly
 * where the hand already went. Jakob's law, and it costs nothing to honour.
 *
 * The progress row is four segments and "1 of 4" and no other words. Zeigarnik
 * says an unfinished sequence pulls people forward and goal-gradient says the
 * pull grows near the end, so showing where somebody is buys completion for
 * zero words from the budget.
 *
 * @package PookieMCP
 *
 * @var \Sovlix\PookieMCP\Setup\Wizard   $wizard  Flow controller.
 * @var string                         $step    Current step slug.
 * @var array<string, mixed>           $state   What has been chosen so far.
 * @var array<string, mixed>           $context Everything the step itself needs.
 */

use Sovlix\PookieMCP\Admin\Pookie;
use Sovlix\PookieMCP\Setup\Wizard;

defined( 'ABSPATH' ) || exit;

$pkmcp_steps    = Wizard::steps();
$pkmcp_position = $wizard->position( $step );
$pkmcp_previous = $wizard->previous( $step );

// The mark shows the state of the step it sits on, and never carries that
// state alone: every screen below says in words what is happening.
$pkmcp_mood = Wizard::DONE === $step ? Pookie::DONE : Pookie::IDLE;

if ( Wizard::CHECK === $step && isset( $context['ready'] ) && ! $context['ready'] ) {
	$pkmcp_mood = Pookie::BLOCKED;
}

?>
<div class="pkmcp-tw">
	<div class="pkmcp-max-w-3xl pkmcp-py-8 pkmcp-pr-6">
		<div class="pkmcp-card pkmcp-overflow-hidden">

			<div class="pkmcp-flex pkmcp-items-center pkmcp-gap-3 pkmcp-px-6 pkmcp-pt-5">
				<?php
				/*
				 * The mark is dropped from the header on the last step, because
				 * the body carries it there at 88px. It goes large exactly once,
				 * and twice on one screen is not once.
				 */
				if ( Wizard::DONE !== $step ) {
					echo wp_kses( Pookie::svg( $pkmcp_mood, 28 ), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() );
				}
				?>

				<span class="pkmcp-text-section pkmcp-text-ink"><?php echo esc_html( $pkmcp_steps[ $step ] ); ?></span>

				<span class="pkmcp-grow"></span>

				<?php
				/*
				 * An escape that is always present. Skipping records that setup
				 * is finished with this person, so the dashboard stops sending
				 * them back here, and the connections screen keeps a way in for
				 * anybody who changes their mind.
				 */
				?>
				<a
					class="pkmcp-btn pkmcp-btn-ghost"
					href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pkmcp_setup_skip' ), 'pkmcp_setup_skip' ) ); ?>"
				>
					<?php esc_html_e( 'Skip setup', 'pookie-mcp' ); ?>
				</a>
			</div>

			<?php
			/*
			 * The screen's name, for anybody navigating by headings.
			 *
			 * Every other screen in this plugin opens with an h1. The wizard
			 * did not: each step supplied its own h2 and one step supplied
			 * nothing at all, so a screen reader arriving here had no anchor
			 * and the heading order started at the second level.
			 *
			 * Visually hidden, because the step name is already on the screen
			 * twice, in the progress bar and in the step's own headline.
			 * Repeating it a third time in ink would be noise; leaving it out
			 * of the accessibility tree was the actual bug.
			 */
			?>
			<h1 class="pkmcp-sr-only">
				<?php
				printf(
					/* translators: 1: the step name, for example "Connect", 2: current step number, 3: total steps */
					esc_html__( 'Set up Pookie MCP: %1$s, step %2$d of %3$d', 'pookie-mcp' ),
					esc_html( isset( $pkmcp_steps[ $step ] ) ? $pkmcp_steps[ $step ] : $step ),
					(int) $pkmcp_position,
					count( $pkmcp_steps )
				);
				?>
			</h1>

			<div class="pkmcp-flex pkmcp-items-center pkmcp-gap-2 pkmcp-px-6 pkmcp-pt-4">
				<?php foreach ( array_keys( $pkmcp_steps ) as $pkmcp_index => $pkmcp_slug ) : ?>
					<span
						class="pkmcp-h-1.5 pkmcp-grow pkmcp-rounded-full <?php echo $pkmcp_index < $pkmcp_position ? 'pkmcp-bg-primary' : 'pkmcp-bg-hairline'; ?>"
						aria-hidden="true"
					></span>
				<?php endforeach; ?>

				<span class="pkmcp-text-meta pkmcp-text-subtle pkmcp-whitespace-nowrap pkmcp-pl-2">
					<?php
					printf(
						/* translators: 1: current step number, 2: total steps */
						esc_html__( '%1$d of %2$d', 'pookie-mcp' ),
						(int) $pkmcp_position,
						count( $pkmcp_steps )
					);
					?>
				</span>
			</div>

			<?php
			/*
			 * One form wraps the body and the footer, so a step that needs to
			 * carry a choice forward just puts an input inside it and Continue
			 * submits it. The alternative, a separate footer form joined by the
			 * `form` attribute, works and is one more thing to get wrong.
			 */
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="pkmcp_setup_next">
				<input type="hidden" name="step" value="<?php echo esc_attr( $step ); ?>">
				<?php wp_nonce_field( 'pkmcp_setup_next' ); ?>

				<div class="pkmcp-px-6 pkmcp-py-6 pkmcp-min-h-[320px]">
					<?php require PKMCP_PATH . 'src/Admin/views/wizard/step-' . $step . '.php'; ?>
				</div>

				<div class="pkmcp-flex pkmcp-items-center pkmcp-gap-3 pkmcp-px-6 pkmcp-py-4 pkmcp-border-t pkmcp-border-hairline pkmcp-bg-sunken">
					<?php if ( '' !== $pkmcp_previous ) : ?>
						<a
							class="pkmcp-btn pkmcp-btn-ghost"
							href="
							<?php
							echo esc_url(
								add_query_arg(
									array(
										'page' => 'pookie-mcp-setup',
										'step' => $pkmcp_previous,
									),
									admin_url( 'admin.php' )
								)
							);
							?>
							"
						>
							<?php esc_html_e( 'Back', 'pookie-mcp' ); ?>
						</a>
					<?php endif; ?>

					<span class="pkmcp-grow"></span>

					<?php
					$pkmcp_label = Wizard::DONE === $step ? __( 'Finish', 'pookie-mcp' ) : __( 'Continue', 'pookie-mcp' );

					// The connect step's one action creates the connection; after
					// that the same button moves on.
					if ( Wizard::CONNECT === $step && empty( $context['made'] ) ) {
						$pkmcp_label = __( 'Create connection', 'pookie-mcp' );
					}

					$pkmcp_blocked = ( isset( $context['continue'] ) && ! $context['continue'] )
						|| ( Wizard::CONNECT === $step && empty( $context['made'] ) && ( empty( $context['agent'] ) || empty( $context['can_users'] ) || empty( $context['app_ready'] ) ) );
					?>
					<button type="submit" class="pkmcp-btn <?php echo $pkmcp_blocked ? 'pkmcp-btn-secondary' : 'pkmcp-btn-primary'; ?>" <?php disabled( $pkmcp_blocked ); ?>>
						<?php echo esc_html( $pkmcp_label ); ?>
					</button>
				</div>
			</form>
		</div>
	</div>
</div>
