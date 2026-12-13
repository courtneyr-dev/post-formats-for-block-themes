<?php
/**
 * Real Daymark 0.23.0 Marks under each Post Formats policy.
 *
 * Reproduces the saved mixed-media control
 * (daymark-interoperability/evidence/mixed-media-mark/mixed-mark.php):
 * a staged PNG and MP4 posted through Daymark's own REST endpoint. The
 * saved run recorded Image with Post Formats on and Standard with the
 * reverse bridge off; this suite adds the policy that chooses between them.
 *
 * @package PostFormatsBlockThemes
 */

// edit_post() and the inline-save Ajax handler; the WordPress test library
// loads neither.
require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * A mixed-media Mark created through Daymark's own REST endpoint.
 */
trait PFBT_Daymark_Mark_Fixture {

	/**
	 * Stage the fixture PNG and MP4 the way Daymark's upload endpoint does.
	 *
	 * @return int[] Attachment IDs.
	 */
	private function stage_media() {
		$ids = array();

		foreach ( array( 'fixture.png' => 'image/png', 'fixture.mp4' => 'video/mp4' ) as $name => $mime ) {
			$bytes = file_get_contents( dirname( __DIR__ ) . '/fixtures/daymark/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
			$this->assertNotFalse( $bytes, "$name fixture" );

			$file = wp_upload_bits( $name, null, $bytes );
			$this->assertEmpty( $file['error'], "$name upload" );

			$id = wp_insert_attachment(
				array(
					'post_mime_type' => $mime,
					'post_title'     => $name,
					'post_author'    => get_current_user_id(),
				),
				$file['file'],
				0,
				true
			);
			$this->assertIsInt( $id, "$name attachment" );

			update_post_meta( $id, Daymark_Uploads::STAGED_META, get_current_user_id() );
			update_post_meta( $id, Daymark_Uploads::STAGED_AT_META, time() );
			$ids[] = $id;
		}

		return $ids;
	}

	/**
	 * Send a JSON request to a Daymark or core route.
	 *
	 * @param string $path    Route.
	 * @param array  $payload Body.
	 * @param string $method  HTTP method.
	 * @return array Response data.
	 */
	private function request( $path, array $payload, $method = 'POST' ) {
		( new Daymark_Rate_Limiter() )->reset( Daymark_Rate_Limiter::ACTION_PUBLISH );

		$request = new WP_REST_Request( $method, $path );
		$request->set_header( 'Content-Type', 'application/json' );
		// Daymark's own permission callback checks the REST nonce.
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_body( wp_json_encode( $payload ) );

		$response = rest_do_request( $request );
		$this->assertFalse( $response->is_error(), $path . ' ' . wp_json_encode( $response->get_data() ) );

		return $response->get_data();
	}

	/**
	 * Create a mixed Mark through Daymark's REST endpoint.
	 *
	 * @param array $extra Extra payload fields.
	 * @return int Mark ID.
	 */
	private function create_mark( array $extra = array() ) {
		$data = $this->request(
			'/daymark/v1/marks',
			$extra + array(
				'caption'     => 'Synthetic mixed-media Mark',
				'media_ids'   => $this->stage_media(),
				'status'      => 'publish',
				'targets_set' => true,
			)
		);

		$post_id = (int) ( $data['id'] ?? 0 );
		$this->assertGreaterThan( 0, $post_id, wp_json_encode( $data ) );
		$this->assertSame( 'mixed', get_post_meta( $post_id, '_daymark_primary_type', true ) );

		return $post_id;
	}

	/**
	 * Ensure the Post Kinds terms the Daymark fixture uses exist.
	 *
	 * WordPress 7.2's WP_UnitTestCase_Base::set_up_before_class() calls
	 * _delete_all_data(), which deletes plugin-seeded terms created during
	 * bootstrap while leaving default_term_kind pointing at the old term ID.
	 */
	protected function ensure_kind_terms() {
		$taxonomy = PKIW\Plugin::get_instance()->get_taxonomy();
		if ( null === $taxonomy ) {
			$this->fail( 'Post Kinds taxonomy component is not loaded.' );
		}

		if (
			! is_array( term_exists( 'photo', 'kind' ) )
			|| ! is_array( term_exists( 'note', 'kind' ) )
		) {
			$taxonomy->create_default_terms();
		}

		$note = term_exists( 'note', 'kind' );
		if ( ! is_array( $note ) ) {
			$this->fail( "Kind 'note' term is missing after seeding." );
		}

		update_option( 'default_term_kind', (int) $note['term_id'] );
	}
}

/**
 * Daymark Mark format ownership.
 */
class Test_Daymark_Mark_Format_Policy extends WP_UnitTestCase {

	use PFBT_Daymark_Mark_Fixture;

	/**
	 * Site option that selects the Daymark origin's format policy.
	 */
	const OPTION = 'pfbt_daymark_format_policy';

	/**
	 * Formats seen at wp_after_insert_post, per post ID.
	 *
	 * @var array<int, string[]>
	 */
	private $insert_formats = array();

	/**
	 * Fixture author, set up with Daymark's publishing permissions.
	 */
	public function set_up() {
		parent::set_up();

		$this->ensure_kind_terms();
		$GLOBALS['wp_rest_server'] = null;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_action( 'wp_after_insert_post', array( $this, 'record_insert_format' ), 8 );
	}

	/**
	 * Remove the spy and the stored policy.
	 */
	public function tear_down() {
		remove_action( 'wp_after_insert_post', array( $this, 'record_insert_format' ), 8 );
		delete_option( self::OPTION );
		$GLOBALS['wp_rest_server'] = null;

		parent::tear_down();
	}

	/**
	 * Record the format visible to wp_after_insert_post listeners.
	 *
	 * @param int $post_id Post ID.
	 */
	public function record_insert_format( $post_id ) {
		$this->insert_formats[ $post_id ][] = get_post_format( $post_id ) ?: 'standard';
	}

	/**
	 * All three plugins loaded from their checkouts.
	 */
	public function test_classification_none_with_formats() {
		update_option( 'pkiw_daymark_marks', array( 'classification' => 'none' ) );
		$events = array();
		$observe = static function ( $id, $kind, $format ) use ( &$events ) {
			$events[ $id ][] = array( $kind, $format, (bool) get_post_meta( $id, '_daymark_is_mark', true ) );
		};
		add_action( 'pfbt_kind_auto_suggested', $observe, 10, 3 );
		try {
			foreach ( array( true, false ) as $bridge ) {
				if ( ! $bridge ) {
					add_filter( 'pfbt_auto_suggest_kind', '__return_false' );
				}
				foreach ( array( 'daymark', 'post-formats' ) as $owner ) {
					update_option( self::OPTION, $owner );
					$id = $this->create_mark();
					$snapshot = static function () use ( $id ) {
						return array( get_post_format( $id ) ?: 'standard', wp_get_object_terms( $id, 'kind', array( 'fields' => 'slugs' ) ) );
					};
					$created = $snapshot();
					$this->update_mark( $id, 'publish', 'Edited with classification off' );
					$edited = $snapshot();
					fwrite( STDERR, 'Classification probe ' . wp_json_encode( array( get_bloginfo( 'version' ), get_option( 'pkiw_daymark_marks' ), $bridge, $owner, $events[ $id ] ?? array(), $created, $edited ) ) . PHP_EOL );
					$this->assertSame( $created, $edited );
				}
			}
		} finally {
			remove_action( 'pfbt_kind_auto_suggested', $observe, 10 );
			remove_filter( 'pfbt_auto_suggest_kind', '__return_false' );
			delete_option( 'pkiw_daymark_marks' );
		}
	}

	public function test_plugins_loaded() {
		$this->assertSame( '0.23.0', DAYMARK_VERSION );
		$this->assertTrue( defined( 'PKIW_VERSION' ) );
		$this->assertTrue( taxonomy_exists( 'kind' ) );
		$this->assertIsArray( term_exists( 'photo', 'kind' ), "Kind 'photo' is missing." );
		$this->assertArrayHasKey( '/daymark/v1/marks', rest_get_server()->get_routes() );
	}

	/**
	 * Edit a Mark through Daymark's REST endpoint.
	 *
	 * @param int    $post_id Mark ID.
	 * @param string $status  Status to save.
	 * @param string $caption Caption to save.
	 */
	private function update_mark( $post_id, $status, $caption ) {
		$this->request(
			'/daymark/v1/marks/' . $post_id,
			array(
				'status'  => $status,
				'caption' => $caption,
			)
		);
	}

	/**
	 * Assert the Mark's media blocks, Mark type, kind and format.
	 *
	 * @param int    $post_id Mark ID.
	 * @param string $format  Expected format.
	 * @param string $stage   Lifecycle stage.
	 */
	private function assert_mark( $post_id, $format, $stage ) {
		$this->assertSame( '1', get_post_meta( $post_id, '_daymark_is_mark', true ), "$stage: Mark flag" );
		$this->assertSame( 'mixed', get_post_meta( $post_id, '_daymark_primary_type', true ), "$stage: Mark type" );
		$this->assertSame( $format, get_post_format( $post_id ) ?: 'standard', "$stage: format" );
		$this->assertSame( array( 'photo' ), wp_get_object_terms( $post_id, 'kind', array( 'fields' => 'slugs' ) ), "$stage: kind" );
		$this->assertSame(
			array( 'core/image', 'core/video', 'core/paragraph' ),
			array_values( array_filter( array_column( parse_blocks( get_post_field( 'post_content', $post_id ) ), 'blockName' ) ) ),
			"$stage: media blocks"
		);
	}

	/**
	 * Create, draft edit, scheduled publish and later update under one policy.
	 *
	 * @param string $format Expected format at every stage.
	 */
	private function assert_lifecycle( $format ) {
		$published = $this->create_mark();
		$this->assertSame( 'publish', get_post_status( $published ) );
		$this->assert_mark( $published, $format, 'immediate create' );
		$this->update_mark( $published, 'publish', 'Edited after publishing' );
		$this->assert_mark( $published, $format, 'later update' );

		$draft = $this->create_mark( array( 'status' => 'draft' ) );
		$this->assertSame( 'draft', get_post_status( $draft ) );
		$this->assert_mark( $draft, $format, 'draft create' );
		$this->update_mark( $draft, 'draft', 'Edited draft' );
		$this->assert_mark( $draft, $format, 'draft edit' );
		$this->update_mark( $draft, 'publish', 'Edited draft' );
		$this->assertSame( 'publish', get_post_status( $draft ) );
		$this->assert_mark( $draft, $format, 'draft publish' );

		$scheduled = $this->create_mark( array( 'publish_at' => gmdate( 'c', time() + HOUR_IN_SECONDS ) ) );
		$this->assertSame( 'future', get_post_status( $scheduled ) );
		$this->assert_mark( $scheduled, $format, 'scheduled create' );
		wp_publish_post( $scheduled );
		$this->assertSame( 'publish', get_post_status( $scheduled ) );
		$this->assert_mark( $scheduled, $format, 'scheduled publish' );
		$this->update_mark( $scheduled, 'publish', 'Edited after the schedule' );
		$this->assert_mark( $scheduled, $format, 'scheduled later update' );
	}

	/**
	 * Daymark policy: the mixed Mark stays Standard.
	 */
	public function test_daymark_policy_keeps_standard() {
		update_option( self::OPTION, 'daymark' );

		$this->assert_lifecycle( 'standard' );
	}

	/**
	 * Companion policy: the mixed Mark is classified as Image.
	 */
	public function test_companion_policy_applies_image() {
		update_option( self::OPTION, 'post-formats' );

		$this->assert_lifecycle( 'image' );
	}

	/**
	 * Companion policy holds with the reverse bridge off, the saved
	 * reverse-bridge-off.json mode that ended at Standard.
	 */
	public function test_companion_policy_without_reverse_bridge() {
		update_option( self::OPTION, 'post-formats' );
		add_filter( 'pfbt_auto_suggest_format', '__return_false' );

		$this->assert_lifecycle( 'image' );
	}

	/**
	 * An explicit format sent through core REST on a Mark outranks the
	 * companion site default across a later Daymark edit.
	 */
	public function test_explicit_core_rest_format_outranks_companion() {
		update_option( self::OPTION, 'post-formats' );
		$post_id = $this->create_mark();

		$this->request( '/wp/v2/posts/' . $post_id, array( 'format' => 'standard' ) );
		$this->assertFalse( get_post_format( $post_id ) );

		$this->update_mark( $post_id, 'publish', 'Edited after an explicit format' );
		$this->assert_mark( $post_id, 'standard', 'explicit Standard after Daymark edit' );
	}

	/**
	 * Daymark 0.23.0 sets _daymark_is_mark after wp_insert_post()
	 * (includes/class-publisher.php:874 then :929), so Post Formats cannot
	 * tell a Mark's first insert from an ordinary post. The detector's Image
	 * is visible at that first wp_after_insert_post under either policy;
	 * proposals/daymark-mark-flag-at-insert.md asks Daymark to pass the
	 * flag in meta_input. This test fails once that lands, as a reminder
	 * to tighten it to Standard.
	 */
	public function test_first_insert_shows_detected_image_until_upstream_flag() {
		update_option( self::OPTION, 'daymark' );
		$post_id = $this->create_mark();

		$this->assertSame( 'image', $this->insert_formats[ $post_id ][0] ?? null, 'first wp_after_insert_post' );
		$this->assert_mark( $post_id, 'standard', 'final' );
	}

	/**
	 * A format picked in the classic editor survives its own save and a
	 * later core save under the default policy. Core edit_post() sets the
	 * format (wp-admin/includes/post.php) before wp_update_post() fires
	 * save_post, so a save_post reclassification would revert it.
	 */
	public function test_edit_post_format_survives_default_policy() {
		$post_id = $this->create_mark();
		$this->assert_mark( $post_id, 'image', 'default policy create' );

		edit_post(
			array(
				'post_ID'     => $post_id,
				'post_format' => 'video',
			)
		);
		$this->assertSame( 'video', get_post_format( $post_id ), 'after edit_post()' );

		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'Retitled in wp-admin',
			)
		);
		$this->assertSame( 'video', get_post_format( $post_id ), 'after a later core save' );
	}

	/**
	 * A format set outside wp-admin (WP-CLI, another plugin, an old Mark
	 * edited after Daymark is deactivated) survives a later core save.
	 */
	public function test_programmatic_format_survives_core_save() {
		$post_id = $this->create_mark();

		set_post_format( $post_id, 'video' );
		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'Retitled elsewhere',
			)
		);

		$this->assertSame( 'video', get_post_format( $post_id ) );
	}

	/**
	 * Deleting a Mark through Daymark trashes it with wp_trash_post(), which
	 * saves through wp_update_post(). That save isn't a Daymark edit, so a
	 * format picked in wp-admin survives the trash and a restore.
	 */
	public function test_daymark_delete_keeps_picked_format() {
		$post_id = $this->create_mark();
		edit_post(
			array(
				'post_ID'     => $post_id,
				'post_format' => 'video',
			)
		);
		$this->assertSame( 'video', get_post_format( $post_id ), 'after edit_post()' );

		$this->request( '/daymark/v1/marks/' . $post_id, array(), 'DELETE' );
		$this->assertSame( 'trash', get_post_status( $post_id ) );
		$this->assertSame( 'video', get_post_format( $post_id ), 'after a Daymark delete' );

		wp_untrash_post( $post_id );
		$this->assertNotSame( 'trash', get_post_status( $post_id ) );
		$this->assertSame( 'video', get_post_format( $post_id ), 'after restore' );
	}

	/**
	 * A REST request nested inside a Daymark edit (here from a
	 * pre_post_update listener) doesn't end the edit early: the Mark still
	 * reclassifies when Daymark saves it. The reverse bridge is off so only
	 * the detector can set Image.
	 */
	public function test_nested_rest_request_keeps_daymark_edit() {
		update_option( self::OPTION, 'post-formats' );
		add_filter( 'pfbt_auto_suggest_format', '__return_false' );
		$post_id = $this->create_mark();
		$this->assert_mark( $post_id, 'image', 'create' );

		$nested = static function () {
			rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/types/post' ) );
		};
		add_action( 'pre_post_update', $nested );
		$this->update_mark( $post_id, 'publish', 'Edited with a nested request' );
		remove_action( 'pre_post_update', $nested );

		$this->assert_mark( $post_id, 'image', 'Daymark edit with a nested request' );
	}

	/**
	 * A Daymark edit that throws leaves no Daymark write behind: a later
	 * wp-admin format pick on that Mark survives a core save.
	 */
	public function test_failed_daymark_edit_ends_the_edit() {
		$post_id = $this->create_mark();

		$throw = static function () {
			throw new RuntimeException( 'Simulated failure inside a Daymark edit' );
		};
		add_action( 'pre_post_update', $throw );
		try {
			$this->update_mark( $post_id, 'publish', 'Edit that fails' );
			$this->fail( 'The Daymark edit should have thrown.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'Simulated failure inside a Daymark edit', $e->getMessage() );
		} finally {
			remove_action( 'pre_post_update', $throw );
		}

		edit_post(
			array(
				'post_ID'     => $post_id,
				'post_format' => 'video',
			)
		);
		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'Retitled after a failed edit',
			)
		);
		$this->assertSame( 'video', get_post_format( $post_id ) );
	}
}

/**
 * Quick Edit on a Mark, through core's inline-save Ajax handler.
 */
class Test_Daymark_Mark_Quick_Edit extends WP_Ajax_UnitTestCase {

	use PFBT_Daymark_Mark_Fixture;

	/**
	 * An administrator with Daymark's publishing permissions.
	 */
	public function set_up() {
		parent::set_up();

		$this->ensure_kind_terms();
		$GLOBALS['wp_rest_server'] = null;
		$this->_setRole( 'administrator' );
	}

	/**
	 * Reset the REST server.
	 */
	public function tear_down() {
		$GLOBALS['wp_rest_server'] = null;

		parent::tear_down();
	}

	/**
	 * A format picked in Quick Edit survives the save under the default
	 * policy. wp_ajax_inline_save() passes the choice to edit_post().
	 */
	public function test_quick_edit_format_survives_inline_save() {
		$post_id = $this->create_mark();
		$post    = get_post( $post_id );
		$this->assertSame( 'image', get_post_format( $post_id ), 'default policy create' );

		$_POST['_inline_edit'] = wp_create_nonce( 'inlineeditnonce' );
		$_POST['post_ID']      = $post_id;
		$_POST['post_type']    = 'post';
		$_POST['post_title']   = $post->post_title;
		$_POST['post_name']    = $post->post_name;
		$_POST['_status']      = $post->post_status;
		$_POST['post_status']  = $post->post_status;
		$_POST['post_format']  = 'video';
		$_POST['screen']       = 'edit-post';
		$_POST['post_view']    = 'list';

		try {
			$this->_handleAjax( 'inline-save' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$this->assertSame( 'video', get_post_format( $post_id ), 'after Quick Edit' );
	}
}
