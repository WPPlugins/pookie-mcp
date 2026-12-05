<?php
/**
 * Which app, and what it may do. Shared by the Connections screen and setup.
 *
 * Two questions, five apps in a select and two access cards. The select keeps
 * the competing choices in view at three or fewer.
 *
 * @package PookieMCP
 *
 * @var string $pkmcp_selected Profile slug selected by default.
 */

use Sovlix\PookieMCP\Setup\Clients;

defined( 'ABSPATH' ) || exit;

?>
<label for="pookie-mcp-client" class="pkmcp-block pkmcp-text-section pkmcp-text-ink pkmcp-mb-2"><?php esc_html_e( 'Which app?', 'pookie-mcp' ); ?></label>
<select
	id="pookie-mcp-client"
	name="client"
	class="pkmcp-mb-4 pkmcp-h-9 pkmcp-max-w-md pkmcp-rounded-sm pkmcp-border pkmcp-border-edge pkmcp-bg-surface pkmcp-pl-3 pkmcp-pr-8 pkmcp-text-body pkmcp-text-ink"
>
	<?php foreach ( Clients::all() as $pkmcp_option ) : ?>
		<option value="<?php echo esc_attr( $pkmcp_option['id'] ); ?>"><?php echo esc_html( $pkmcp_option['name'] ); ?></option>
	<?php endforeach; ?>
</select>

<?php
$pkmcp_field = 'profile';

require PKMCP_PATH . 'src/Admin/views/partials/profile-choice.php';
