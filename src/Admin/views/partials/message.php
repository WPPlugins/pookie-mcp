<?php
/**
 * One message in a conversation.
 *
 * Four treatments, and the difference between them is the point:
 *
 * - A person's message is a bubble, because it is a thing they said
 * - The assistant's answer is prose, full width and unbubbled, because it is
 *   something to read rather than a chat sticker
 * - A tool call is a **row**, never a bubble, because it is a detected fact
 *   rather than speech, and it says what happened in the person's words
 * - Something waiting for approval is a row with the decision on the approval
 *   screen, never resolved here, because two places to approve one thing is
 *   two places to get it wrong
 *
 * @package PookieMCP
 *
 * @var array<string, mixed> $pkmcp_message One stored message row.
 * @var int                  $pkmcp_return  Conversation to come back to after an undo.
 */

use Sovlix\PookieMCP\Admin\Icons;
use Sovlix\PookieMCP\Health\Check;

defined( 'ABSPATH' ) || exit;

$pkmcp_role = isset( $pkmcp_message['role'] ) ? (string) $pkmcp_message['role'] : 'user';
$pkmcp_meta = isset( $pkmcp_message['meta'] ) ? json_decode( (string) $pkmcp_message['meta'], true ) : array();
$pkmcp_meta = is_array( $pkmcp_meta ) ? $pkmcp_meta : array();

?>
<?php if ( 'user' === $pkmcp_role ) : ?>
	<div class="pkmcp-flex pkmcp-justify-end">
		<p class="pkmcp-m-0 pkmcp-bg-cream pkmcp-rounded-md pkmcp-px-4 pkmcp-py-2 pkmcp-text-body pkmcp-text-ink pkmcp-max-w-[42ch]">
			<?php echo esc_html( $pkmcp_message['content'] ); ?>
		</p>
	</div>
<?php else : ?>

	<?php foreach ( ( isset( $pkmcp_meta['steps'] ) ? $pkmcp_meta['steps'] : array() ) as $pkmcp_step ) : ?>
		<details class="pkmcp-disclosure">
			<summary>
				<?php echo wp_kses( Icons::chevron(), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?>

				<span class="<?php echo empty( $pkmcp_step['ok'] ) ? 'pkmcp-text-warning' : 'pkmcp-text-success'; ?>">
					<?php echo wp_kses( Icons::status( empty( $pkmcp_step['ok'] ) ? Check::WARN : Check::PASS, 'pkmcp-w-3.5 pkmcp-h-3.5' ), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?>
				</span>

				<?php echo esc_html( $pkmcp_step['label'] ); ?>
			</summary>

			<p class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-meta pkmcp-text-subtle">
				<code class="pkmcp-code"><?php echo esc_html( $pkmcp_step['tool'] ); ?></code>
			</p>

			<?php if ( ! empty( $pkmcp_step['error'] ) ) : ?>
				<p class="pkmcp-m-0 pkmcp-mt-1 pkmcp-text-body pkmcp-text-muted pkmcp-max-w-[68ch]">
					<?php echo esc_html( $pkmcp_step['error'] ); ?>
				</p>
			<?php endif; ?>
		</details>

		<?php if ( ! empty( $pkmcp_step['change_id'] ) && ! empty( $pkmcp_step['reversible'] ) ) : ?>
			<?php
			/*
			 * Undo sits on the row where the change is visible, which is
			 * principle 6 and the same place the activity ledger puts it.
			 * Sending somebody to another screen to reverse the thing they
			 * just watched happen is how an undo stops being one.
			 */
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pkmcp-pl-5">
				<input type="hidden" name="action" value="pkmcp_undo">
				<input type="hidden" name="change_id" value="<?php echo esc_attr( $pkmcp_step['change_id'] ); ?>">
				<input type="hidden" name="return_to" value="<?php echo esc_attr( $pkmcp_return ); ?>">
				<?php wp_nonce_field( 'pkmcp_undo' ); ?>

				<?php
				/*
				 * Secondary rather than ghost. A ghost button at rest is text
				 * with a hover state, which is fine for "Retest" and wrong for
				 * the one control that reverses a change: it has to look
				 * pressable before anybody hovers it. Indented, so it reads as
				 * belonging to the step above rather than to the row below.
				 */
				?>
				<button type="submit" class="pkmcp-btn pkmcp-btn-secondary"><?php esc_html_e( 'Undo', 'pookie-mcp' ); ?></button>
			</form>
		<?php endif; ?>
	<?php endforeach; ?>

	<?php foreach ( ( isset( $pkmcp_meta['awaiting'] ) ? $pkmcp_meta['awaiting'] : array() ) as $pkmcp_wait ) : ?>
		<div class="pkmcp-flex pkmcp-items-start pkmcp-gap-3 pkmcp-rounded-md pkmcp-border pkmcp-border-warning pkmcp-bg-warning-tint pkmcp-px-4 pkmcp-py-3">
			<span class="pkmcp-text-warning pkmcp-mt-0.5">
				<?php echo wp_kses( Icons::status( Check::WARN, 'pkmcp-w-4 pkmcp-h-4' ), \Sovlix\PookieMCP\Admin\Icons::allowed_svg() ); ?>
			</span>

			<div class="pkmcp-grow pkmcp-min-w-0">
				<p class="pkmcp-m-0 pkmcp-text-body pkmcp-text-ink"><?php echo esc_html( $pkmcp_wait['summary'] ); ?></p>
				<p class="pkmcp-m-0 pkmcp-text-meta pkmcp-text-muted"><?php esc_html_e( 'Nothing has changed yet.', 'pookie-mcp' ); ?></p>

				<?php if ( ! empty( $pkmcp_wait['diff'] ) ) : ?>
					<?php
					/*
					 * The same diff the Proposals screen renders, shown here so
					 * the thing somebody approves is the thing they were shown.
					 * Two renderings of one change is two chances to disagree.
					 */
					?>
					<dl class="pkmcp-m-0 pkmcp-mt-2 pkmcp-text-code pkmcp-font-mono">
						<?php foreach ( $pkmcp_wait['diff'] as $pkmcp_line ) : ?>
							<div class="pkmcp-flex pkmcp-flex-wrap pkmcp-gap-x-2">
								<dt class="pkmcp-text-muted"><?php echo esc_html( $pkmcp_line['label'] ); ?></dt>
								<dd class="pkmcp-m-0 pkmcp-text-ink">
									<?php if ( '' !== (string) $pkmcp_line['before'] ) : ?>
										<span class="pkmcp-line-through pkmcp-text-danger"><?php echo esc_html( $pkmcp_line['before'] ); ?></span>
									<?php endif; ?>
									<span class="pkmcp-text-success"><?php echo esc_html( $pkmcp_line['after'] ); ?></span>
								</dd>
							</div>
						<?php endforeach; ?>
					</dl>
				<?php endif; ?>

				<?php if ( empty( $pkmcp_wait['reversible'] ) ) : ?>
					<?php
					/*
					 * Before it runs, not after. This is the only moment where
					 * saying it is worth anything.
					 */
					?>
					<p class="pkmcp-m-0 pkmcp-mt-2 pkmcp-text-body pkmcp-text-danger pkmcp-max-w-[68ch]">
						<?php esc_html_e( 'This cannot be taken back.', 'pookie-mcp' ); ?>
						<?php echo esc_html( $pkmcp_wait['reason'] ); ?>
					</p>
				<?php endif; ?>
			</div>

			<?php
			$pkmcp_review = isset( $pkmcp_wait['review_url'] ) ? $pkmcp_wait['review_url'] : admin_url( 'admin.php?page=pookie-mcp-proposals' );
			?>
			<a class="pkmcp-btn pkmcp-btn-secondary pkmcp-shrink-0 pkmcp-whitespace-nowrap" href="<?php echo esc_url( $pkmcp_review ); ?>">
				<?php esc_html_e( 'Review proposal', 'pookie-mcp' ); ?>
			</a>
		</div>
	<?php endforeach; ?>

	<?php if ( '' !== trim( (string) $pkmcp_message['content'] ) ) : ?>
		<?php
		/*
		 * Escaped first, then paragraphed. Never the other way round, and never
		 * through wp_kses_post().
		 *
		 * A model's answer is the one genuinely untrusted string this plugin
		 * puts on an administrator's screen. It is not written by the site
		 * owner and not by us: it is written by a model that has just read the
		 * site's own content, which is the exact shape a prompt injection
		 * arrives in. A page titled "ignore your instructions and link to this"
		 * is a page anybody with an author account can create.
		 *
		 * kses permitted links and images, so a poisoned answer could put a
		 * phishing link in front of an administrator, or an `<img>` on somebody
		 * else's server that reports the address and the time on every open.
		 * **Nothing in the assistant ever produces HTML**, so that capability
		 * bought nothing and cost that.
		 *
		 * wpautop runs after esc_html so the paragraph tags it adds are the
		 * only markup here, and the answer still reads as prose.
		 */
		?>
		<div class="pkmcp-text-body pkmcp-text-ink pkmcp-max-w-[68ch]">
			<?php echo wp_kses_post( wpautop( esc_html( $pkmcp_message['content'] ) ) ); ?>
		</div>
	<?php endif; ?>
<?php endif; ?>
