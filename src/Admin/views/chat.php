<?php
/**
 * Ask Pookie.
 *
 * S10 in DESIGN.md, wireframed there before this file existed.
 *
 * Words visible at rest: Ask Pookie (2), the access state (2), History (1), the
 * placeholder (2), Send (1). **Eight.** One primary action, which is Send, and
 * two competing choices, both demoted into menus.
 *
 * **The assistant is not a character.** No avatar, no name badge, no face, and
 * the mark never appears beside an answer as if it were the one speaking. The
 * answers come from a model and the screen says so once, quietly, under the
 * composer.
 *
 * @package PookieMCP
 *
 * @var array<string, mixed>            $state         Availability, with a named reason when it is off.
 * @var array<int, array<string,mixed>> $messages      This conversation so far.
 * @var array<int, array<string,mixed>> $conversations Recent conversations.
 * @var int                             $current       Conversation being shown.
 * @var string                          $profile       What the assistant may do.
 * @var array<int, string>              $prompts       Starter prompts.
 * @var string                          $nonce         Nonce for asking.
 */

use Sovlix\PookieMCP\Admin\Icons;
use Sovlix\PookieMCP\Policy\Profiles;

defined( 'ABSPATH' ) || exit;

$pkmcp_names = Profiles::all();

?>
<div class="pkmcp-tw">
	<div class="pkmcp-max-w-3xl pkmcp-py-6 pkmcp-pr-6">

		<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-items-center pkmcp-gap-3 pkmcp-mb-4">
			<h1 class="pkmcp-text-screen pkmcp-text-ink pkmcp-m-0 pkmcp-p-0"><?php esc_html_e( 'Ask Pookie', 'pookie-mcp' ); ?></h1>

			<span class="pkmcp-grow"></span>

			<?php
			/*
			 * State, not an instruction. "Read only", never "Set access level".
			 * Changing it is a menu behind the state, because this is a change
			 * to something that already exists rather than a first choice.
			 */
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pkmcp-flex pkmcp-items-center pkmcp-gap-2">
				<input type="hidden" name="action" value="pkmcp_assistant_profile">
				<?php wp_nonce_field( 'pkmcp_assistant_profile' ); ?>

				<label class="pkmcp-sr-only" for="pookie-mcp-access"><?php esc_html_e( 'What Pookie MCP may do', 'pookie-mcp' ); ?></label>
				<select
					id="pookie-mcp-access"
					name="profile"
					class="pkmcp-h-9 pkmcp-pl-2 pkmcp-pr-8 pkmcp-rounded-sm pkmcp-border pkmcp-border-edge pkmcp-bg-surface pkmcp-text-body pkmcp-text-ink"
				>
					<?php foreach ( array( Profiles::READ, Profiles::CONTENT ) as $pkmcp_slug ) : ?>
						<option value="<?php echo esc_attr( $pkmcp_slug ); ?>" <?php selected( $profile, $pkmcp_slug ); ?>>
							<?php echo esc_html( $pkmcp_names[ $pkmcp_slug ]['label'] ); ?>
						</option>
					<?php endforeach; ?>
				</select>

				<?php
				/*
				 * A button, always, rather than submitting when the value
				 * changes.
				 *
				 * Auto-submit was an inline `onchange`, which is JavaScript in
				 * an attribute and dies silently under a content security
				 * policy. It was also a genuine accessibility failure: arrowing
				 * through a select fires change on every option it passes, so a
				 * keyboard user changing from Read to Full would have submitted
				 * Content on the way. WCAG 3.2.2 is about exactly this.
				 *
				 * The button was already here inside a `noscript`. All that
				 * changed is that everybody gets it, which is what widening
				 * what an assistant may do deserves anyway.
				 */
				?>
				<button type="submit" class="pkmcp-btn pkmcp-btn-secondary"><?php esc_html_e( 'Change', 'pookie-mcp' ); ?></button>
			</form>

			<?php if ( ! empty( $conversations ) ) : ?>
				<details class="pkmcp-disclosure">
					<summary>
						<?php echo wp_kses( Icons::chevron(), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?>
						<?php esc_html_e( 'History', 'pookie-mcp' ); ?>
					</summary>

					<ul class="pkmcp-m-0 pkmcp-mt-2 pkmcp-p-0 pkmcp-list-none">
						<?php foreach ( $conversations as $pkmcp_row ) : ?>
							<li class="pkmcp-mb-1">
								<?php
								/*
								 * A block, so the whole line is the target
								 * rather than the width of whatever the
								 * conversation happened to be called. On a
								 * touch device it also grows to 44 pixels,
								 * which a bare text link never would.
								 */
								?>
								<a
									class="pkmcp-conversation pkmcp-text-body"
									href="
									<?php
									echo esc_url(
										add_query_arg(
											array(
												'page' => 'pookie-mcp-ask',
												'conversation' => (int) $pkmcp_row['id'],
											),
											admin_url( 'admin.php' )
										)
									);
									?>
									"
								>
									<?php
									echo '' === (string) $pkmcp_row['title']
										? esc_html__( 'Untitled', 'pookie-mcp' )
										: esc_html( $pkmcp_row['title'] );
									?>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endif; ?>
		</div>

		<?php if ( ! $state['available'] ) : ?>
			<?php
			/*
			 * The named reason and nothing else. A disabled box with no
			 * explanation is the blank wall this whole plugin exists to
			 * replace, and it would be a particularly bad one here.
			 */
			?>
			<div class="pkmcp-card pkmcp-p-6">
				<p class="pkmcp-m-0 pkmcp-text-body pkmcp-text-ink pkmcp-max-w-[68ch]"><?php echo esc_html( $state['detail'] ); ?></p>

				<p class="pkmcp-m-0 pkmcp-mt-3 pkmcp-text-meta pkmcp-text-subtle">
					<?php
					printf(
						/* translators: %s: machine readable name for this state */
						esc_html__( 'Quote this in a support thread: %s', 'pookie-mcp' ),
						esc_html( $state['reason'] )
					);
					?>
				</p>
			</div>
		<?php else : ?>

			<div class="pkmcp-card pkmcp-overflow-hidden">
				<div id="pookie-mcp-thread" class="pkmcp-px-6 pkmcp-py-5 pkmcp-flex pkmcp-flex-col pkmcp-gap-4 pkmcp-min-h-[320px]">
					<?php if ( empty( $messages ) ) : ?>
						<?php
						/*
						 * The empty state says what to ask, not what the feature
						 * is. A blank box with a description above it is where a
						 * non-technical person gives up.
						 */
						?>
						<p class="pkmcp-m-0 pkmcp-text-meta pkmcp-text-muted pkmcp-uppercase pkmcp-tracking-wide">
							<?php esc_html_e( 'Try asking', 'pookie-mcp' ); ?>
						</p>

						<?php foreach ( $prompts as $pkmcp_prompt ) : ?>
							<button type="button" class="pkmcp-suggest" data-pkmcp-suggest>
								<?php echo esc_html( $pkmcp_prompt ); ?>
							</button>
						<?php endforeach; ?>
					<?php else : ?>
						<?php foreach ( $messages as $pkmcp_message ) : ?>
							<?php
							// So an Undo pressed in this conversation comes
							// back to this conversation.
							$pkmcp_return = $current;

							require PKMCP_PATH . 'src/Admin/views/partials/message.php';
							?>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>

				<div class="pkmcp-border-t pkmcp-border-hairline pkmcp-bg-sunken pkmcp-px-6 pkmcp-py-4">
					<form id="pookie-mcp-ask" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="pkmcp_ask">
						<input type="hidden" name="conversation" value="<?php echo esc_attr( $current ); ?>">
						<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">

						<div class="pkmcp-flex pkmcp-items-end pkmcp-gap-2">
							<label class="pkmcp-sr-only" for="pookie-mcp-question"><?php esc_html_e( 'Ask something', 'pookie-mcp' ); ?></label>
							<textarea
								id="pookie-mcp-question"
								name="question"
								rows="2"
								required
								placeholder="<?php esc_attr_e( 'Ask something', 'pookie-mcp' ); ?>"
								class="pkmcp-grow pkmcp-min-w-0 pkmcp-p-3 pkmcp-rounded-md pkmcp-border pkmcp-border-edge pkmcp-bg-surface pkmcp-text-body pkmcp-text-ink"
							></textarea>

							<button type="submit" class="pkmcp-btn pkmcp-btn-primary" data-pkmcp-busy-label="<?php esc_attr_e( 'Thinking', 'pookie-mcp' ); ?>">
								<?php esc_html_e( 'Send', 'pookie-mcp' ); ?>
							</button>
						</div>

						<?php
						/*
						 * "Include this screen" is not here, and its absence is
						 * deliberate. On this screen the only thing to include
						 * is this screen, which tells the assistant nothing. It
						 * belongs where the assistant is opened from somewhere
						 * else, and that does not exist yet.
						 *
						 * A control that cannot act must not look like a
						 * control. Shipping a checkbox that does nothing is how
						 * people learn to distrust every checkbox on the page.
						 * The context code behind it is built and tested and
						 * waiting for a surface worth putting it on.
						 */
						?>
					</form>
				</div>
			</div>

			<p class="pkmcp-m-0 pkmcp-mt-3 pkmcp-text-meta pkmcp-text-subtle pkmcp-max-w-[68ch]">
				<?php esc_html_e( 'Answers come from the AI service this site is connected to. Your question and the results of any tools it uses are sent there. Your keys and passwords never are.', 'pookie-mcp' ); ?>
			</p>
		<?php endif; ?>
	</div>
</div>
