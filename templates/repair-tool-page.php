<?php
/**
 * Repair Tool Admin Page Template
 *
 * @package PostFormatsBlockThemes
 * @since 1.0.0
 *
 * Accessibility: Uses semantic HTML, proper form labels, ARIA attributes,
 * and WordPress admin UI patterns for consistency and accessibility.
 *
 * @var array $scan_results Scan results from PFBT_Repair_Tool::scan_posts()
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Post format repair tool', 'post-formats-for-block-themes' ); ?></h1>

	<p class="description">
		<?php esc_html_e( 'This tool scans your posts and identifies format mismatches based on content structure. It suggests corrections that you can apply individually or in bulk.', 'post-formats-for-block-themes' ); ?>
	</p>

	<?php
	// Display transient messages.
	$pfbt_repair_message = get_transient( 'pfbt_repair_message' );
	if ( $pfbt_repair_message ) {
		$pfbt_notice_class = 'success' === $pfbt_repair_message['type'] ? 'notice-success' : 'notice-error';
		?>
		<div class="notice <?php echo esc_attr( $pfbt_notice_class ); ?> is-dismissible">
			<p><strong><?php echo esc_html( $pfbt_repair_message['message'] ); ?></strong></p>
		</div>
		<?php
		delete_transient( 'pfbt_repair_message' );
	}

	settings_errors( 'pfbt_repair' );
	?>

	<div class="pfbt-repair-summary card">
		<h2 id="pfbt-repair-scan-results" tabindex="-1"><?php esc_html_e( 'Scan results', 'post-formats-for-block-themes' ); ?></h2>

		<table class="widefat striped">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Total posts scanned:', 'post-formats-for-block-themes' ); ?></th>
					<td><strong><?php echo esc_html( number_format_i18n( $scan_results['total_scanned'] ) ); ?></strong></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Correctly formatted:', 'post-formats-for-block-themes' ); ?></th>
					<td><?php echo esc_html( number_format_i18n( $scan_results['correct'] ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Format mismatches:', 'post-formats-for-block-themes' ); ?></th>
					<td>
						<?php if ( $scan_results['mismatch_count'] > 0 ) : ?>
							<strong><?php echo esc_html( number_format_i18n( $scan_results['mismatch_count'] ) ); ?></strong>
						<?php else : ?>
							<?php esc_html_e( 'None', 'post-formats-for-block-themes' ); ?>
						<?php endif; ?>
					</td>
				</tr>
			</tbody>
		</table>
	</div>

	<?php if ( $scan_results['mismatch_count'] > 0 ) : ?>
		<div class="pfbt-repair-actions" style="margin-top: 20px;">
			<h2><?php esc_html_e( 'Bulk actions', 'post-formats-for-block-themes' ); ?></h2>

			<form method="post" action="" id="pfbt-bulk-repair-form">
				<?php wp_nonce_field( 'pfbt_repair_action', 'pfbt_repair_nonce' ); ?>
				<input type="hidden" name="pfbt_repair_action" value="apply_all" />

				<p>
					<label for="pfbt_dry_run">
						<input type="checkbox" name="pfbt_dry_run" id="pfbt_dry_run" value="1" checked="checked" />
						<?php esc_html_e( 'Dry run (preview changes without applying)', 'post-formats-for-block-themes' ); ?>
					</label>
				</p>

				<p class="description">
					<?php esc_html_e( 'Dry run mode shows what would change without actually modifying your posts. Uncheck to apply changes.', 'post-formats-for-block-themes' ); ?>
				</p>

				<p>
					<button type="submit" class="button button-primary button-large">
						<?php esc_html_e( 'Apply all suggestions', 'post-formats-for-block-themes' ); ?>
					</button>
				</p>

				<p class="description">
					<?php esc_html_e( 'Note: A revision will be created for each post before any changes are applied.', 'post-formats-for-block-themes' ); ?>
				</p>
			</form>
		</div>

		<div class="pfbt-mismatches" style="margin-top: 30px;">
			<h2><?php esc_html_e( 'Detected mismatches', 'post-formats-for-block-themes' ); ?></h2>

			<p class="description">
				<?php esc_html_e( "Each row's Apply button changes its post right away. Dry run applies only to Apply all suggestions.", 'post-formats-for-block-themes' ); ?>
			</p>

			<table class="wp-list-table widefat striped table-view-list">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Post title', 'post-formats-for-block-themes' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Current format', 'post-formats-for-block-themes' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Suggested format', 'post-formats-for-block-themes' ); ?></th>
						<th scope="col"><?php esc_html_e( 'First block', 'post-formats-for-block-themes' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Action', 'post-formats-for-block-themes' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $scan_results['mismatches'] as $pfbt_mismatch ) : ?>
						<tr>
							<td>
								<strong>
									<a href="<?php echo esc_url( $pfbt_mismatch['post_url'] ); ?>" target="_blank">
										<?php echo esc_html( $pfbt_mismatch['post_title'] ? $pfbt_mismatch['post_title'] : __( '(no title)', 'post-formats-for-block-themes' ) ); ?>
										<span class="screen-reader-text"><?php esc_html_e( '(opens in new tab)', 'post-formats-for-block-themes' ); ?></span>
									</a>
								</strong>
								<br />
								<span class="description">
									<?php
									/* translators: %d: Post ID */
									echo esc_html( sprintf( __( 'ID: %d', 'post-formats-for-block-themes' ), $pfbt_mismatch['post_id'] ) );
									?>
								</span>
							</td>
							<td>
								<?php echo esc_html( get_post_format_string( $pfbt_mismatch['current_format'] ) ); ?>
							</td>
							<td>
								<strong><?php echo esc_html( get_post_format_string( $pfbt_mismatch['suggested_format'] ) ); ?></strong>
							</td>
							<td>
								<code><?php echo esc_html( $pfbt_mismatch['first_block'] ); ?></code>
							</td>
							<td>
								<form method="post" action="" style="display: inline;">
									<?php wp_nonce_field( 'pfbt_repair_action', 'pfbt_repair_nonce' ); ?>
									<input type="hidden" name="pfbt_repair_action" value="apply_single" />
									<input type="hidden" name="post_id" value="<?php echo esc_attr( $pfbt_mismatch['post_id'] ); ?>" />
									<input type="hidden" name="format" value="<?php echo esc_attr( $pfbt_mismatch['suggested_format'] ); ?>" />
									<input type="hidden" name="pfbt_dry_run" value="0" />
									<button type="submit" class="button button-small">
										<?php
										echo wp_kses(
											sprintf(
												/* translators: Visible label "Apply", then screen-reader text. 1: Suggested post format. 2: Post title. 3: Post ID. */
												__( 'Apply<span class="screen-reader-text"> %1$s format to %2$s (ID %3$d)</span>', 'post-formats-for-block-themes' ),
												esc_html( get_post_format_string( $pfbt_mismatch['suggested_format'] ) ),
												esc_html( $pfbt_mismatch['post_title'] ? $pfbt_mismatch['post_title'] : __( '(no title)', 'post-formats-for-block-themes' ) ),
												(int) $pfbt_mismatch['post_id']
											),
											array( 'span' => array( 'class' => true ) )
										);
										?>
									</button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php else : ?>
		<div class="notice notice-success inline" style="margin-top: 20px;">
			<p>
				<strong><?php esc_html_e( 'Great job!', 'post-formats-for-block-themes' ); ?></strong>
				<?php esc_html_e( 'All your posts have the correct format based on their content structure.', 'post-formats-for-block-themes' ); ?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( $scan_results['undo_repairs'] ) : ?>
		<h2><?php esc_html_e( 'Undo format repairs', 'post-formats-for-block-themes' ); ?></h2>
		<ul>
			<?php foreach ( $scan_results['undo_repairs'] as $pfbt_undo ) : ?>
				<li>
					<form method="post" action="">
						<input type="hidden" name="pfbt_repair_nonce" value="<?php echo esc_attr( wp_create_nonce( 'pfbt_repair_action' ) ); ?>" />
						<input type="hidden" name="pfbt_repair_action" value="undo_format" />
						<input type="hidden" name="repair_token" value="<?php echo esc_attr( $pfbt_undo['token'] ); ?>" />
						<button type="submit" class="button" name="post_id" value="<?php echo esc_attr( $pfbt_undo['post_id'] ); ?>">
							<?php
							/* translators: 1: Post title. 2: Post ID. 3: Previous post format. */
							echo esc_html( sprintf( __( 'Restore %1$s (ID %2$d) to %3$s', 'post-formats-for-block-themes' ), $pfbt_undo['post_title'] ? $pfbt_undo['post_title'] : __( '(no title)', 'post-formats-for-block-themes' ), $pfbt_undo['post_id'], get_post_format_string( $pfbt_undo['previous'] ) ) );
							?>
						</button>
					</form>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<!-- Template Assignment Section -->
	<hr />

	<div class="pfbt-template-section">
		<h2><?php esc_html_e( 'Template assignments', 'post-formats-for-block-themes' ); ?></h2>

		<div class="pfbt-repair-summary card">
			<h3><?php esc_html_e( 'Template scan results', 'post-formats-for-block-themes' ); ?></h3>

			<table class="widefat striped">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Total posts scanned:', 'post-formats-for-block-themes' ); ?></th>
						<td><strong><?php echo esc_html( number_format_i18n( $template_results['total_scanned'] ) ); ?></strong></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Correct templates:', 'post-formats-for-block-themes' ); ?></th>
						<td><?php echo esc_html( number_format_i18n( $template_results['correct'] ) ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Incorrect templates:', 'post-formats-for-block-themes' ); ?></th>
						<td>
							<?php if ( $template_results['issue_count'] > 0 ) : ?>
								<strong><?php echo esc_html( number_format_i18n( $template_results['issue_count'] ) ); ?></strong>
							<?php else : ?>
								<?php esc_html_e( 'None', 'post-formats-for-block-themes' ); ?>
							<?php endif; ?>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<?php if ( $template_results['issue_count'] > 0 ) : ?>
			<div class="pfbt-template-actions" style="margin-top: 20px;">
				<h3><?php esc_html_e( 'Fix template assignments', 'post-formats-for-block-themes' ); ?></h3>

				<p class="description">
					<?php if ( $template_results['templates_enabled'] ?? true ) : ?>
						<?php esc_html_e( 'The following posts have incorrect template assignments. This can happen after plugin updates or changes to the template system.', 'post-formats-for-block-themes' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'The following posts still point at a format template from an earlier version of this plugin. Format templates are off, so that template doesn\'t render and WordPress already shows these posts with your theme\'s template. Nothing changes until you click Fix: it clears only that old assignment. It never touches a template from your theme, the Site Editor or another plugin, or one an author chose for a post.', 'post-formats-for-block-themes' ); ?>
						<?php esc_html_e( 'After switching themes, a template the previous theme supplied under a single-format name can appear here, because the new theme doesn\'t supply it. Check the post before you fix it.', 'post-formats-for-block-themes' ); ?>
					<?php endif; ?>
				</p>

				<form method="post" action="" id="pfbt-fix-templates-form">
					<?php wp_nonce_field( 'pfbt_repair_action', 'pfbt_repair_nonce' ); ?>
					<input type="hidden" name="pfbt_repair_action" value="fix_all_templates" />

					<p>
						<button type="submit" class="button button-primary button-large">
							<?php esc_html_e( 'Fix all template assignments', 'post-formats-for-block-themes' ); ?>
						</button>
					</p>
				</form>
			</div>

			<div class="pfbt-template-issues" style="margin-top: 30px;">
				<h3><?php esc_html_e( 'Template issues', 'post-formats-for-block-themes' ); ?></h3>

				<p class="description">
					<?php esc_html_e( "Each row's Fix button changes its post's template right away.", 'post-formats-for-block-themes' ); ?>
				</p>

				<table class="wp-list-table widefat striped table-view-list">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Post title', 'post-formats-for-block-themes' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Format', 'post-formats-for-block-themes' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Current template', 'post-formats-for-block-themes' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Expected template', 'post-formats-for-block-themes' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Action', 'post-formats-for-block-themes' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $template_results['issues'] as $pfbt_issue ) : ?>
							<tr>
								<td>
									<strong>
										<a href="<?php echo esc_url( $pfbt_issue['post_url'] ); ?>" target="_blank">
											<?php echo esc_html( $pfbt_issue['post_title'] ? $pfbt_issue['post_title'] : __( '(no title)', 'post-formats-for-block-themes' ) ); ?>
											<span class="screen-reader-text"><?php esc_html_e( '(opens in new tab)', 'post-formats-for-block-themes' ); ?></span>
										</a>
									</strong>
									<br />
									<span class="description">
										<?php
										/* translators: %d: Post ID */
										echo esc_html( sprintf( __( 'ID: %d', 'post-formats-for-block-themes' ), $pfbt_issue['post_id'] ) );
										?>
									</span>
								</td>
								<td>
									<?php echo esc_html( get_post_format_string( $pfbt_issue['format'] ) ); ?>
								</td>
								<td>
									<code><?php echo esc_html( $pfbt_issue['current_template'] ); ?></code>
								</td>
								<td>
									<code><?php echo esc_html( $pfbt_issue['expected_template'] ); ?></code>
								</td>
								<td>
									<form method="post" action="" style="display: inline;">
										<?php wp_nonce_field( 'pfbt_repair_action', 'pfbt_repair_nonce' ); ?>
										<input type="hidden" name="pfbt_repair_action" value="fix_single_template" />
										<input type="hidden" name="post_id" value="<?php echo esc_attr( $pfbt_issue['post_id'] ); ?>" />
										<input type="hidden" name="format" value="<?php echo esc_attr( $pfbt_issue['format'] ); ?>" />
										<button type="submit" class="button button-small">
											<?php
											echo wp_kses(
												sprintf(
													/* translators: Visible label "Fix", then screen-reader text. 1: Post title. 2: Post ID. */
													__( 'Fix<span class="screen-reader-text"> template for %1$s (ID %2$d)</span>', 'post-formats-for-block-themes' ),
													esc_html( $pfbt_issue['post_title'] ? $pfbt_issue['post_title'] : __( '(no title)', 'post-formats-for-block-themes' ) ),
													(int) $pfbt_issue['post_id']
												),
												array( 'span' => array( 'class' => true ) )
											);
											?>
										</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php else : ?>
			<div class="notice notice-success inline" style="margin-top: 20px;">
				<p>
					<strong><?php esc_html_e( 'Perfect!', 'post-formats-for-block-themes' ); ?></strong>
					<?php esc_html_e( 'All your posts have the correct template assignments.', 'post-formats-for-block-themes' ); ?>
				</p>
			</div>
		<?php endif; ?>
	</div>

	<hr />

	<div class="pfbt-help-section">
		<h3><?php esc_html_e( 'How format detection works', 'post-formats-for-block-themes' ); ?></h3>
		<ul>
			<li><?php esc_html_e( 'Gallery: First block is core/gallery', 'post-formats-for-block-themes' ); ?></li>
			<li><?php esc_html_e( 'Image: First block is core/image', 'post-formats-for-block-themes' ); ?></li>
			<li><?php esc_html_e( 'Video: First block is core/video', 'post-formats-for-block-themes' ); ?></li>
			<li><?php esc_html_e( 'Audio: First block is core/audio', 'post-formats-for-block-themes' ); ?></li>
			<li><?php esc_html_e( 'Quote: First block is core/quote', 'post-formats-for-block-themes' ); ?></li>
			<li><?php esc_html_e( 'Link: First block is bookmark-card/bookmark-card', 'post-formats-for-block-themes' ); ?></li>
			<li><?php esc_html_e( 'Chat: First block is chatlog/conversation', 'post-formats-for-block-themes' ); ?></li>
			<li><?php esc_html_e( 'Aside: First block is core/group with "aside-bubble" class', 'post-formats-for-block-themes' ); ?></li>
			<li><?php esc_html_e( 'Status: First block is core/paragraph with "status-paragraph" class', 'post-formats-for-block-themes' ); ?></li>
			<li><?php esc_html_e( 'Standard: Everything else or no content', 'post-formats-for-block-themes' ); ?></li>
		</ul>
	</div>
</div>

<script>
jQuery(document).ready(function($) {
	// Add loading state to bulk repair form
	$('#pfbt-bulk-repair-form').on('submit', function(e) {
		var $button = $(this).find('button[type="submit"]');

		// Disable button and show loading state
		$button.prop('disabled', true);
		$button.append('<span class="spinner is-active" style="float: none; margin-left: 8px;"></span>');
	});

	// Add loading state to individual apply buttons
	$('.pfbt-mismatches form').on('submit', function(e) {
		var $button = $(this).find('button[type="submit"]');
		$button.prop('disabled', true).text('<?php echo esc_js( __( 'Applying...', 'post-formats-for-block-themes' ) ); ?>');
	});
});
</script>
