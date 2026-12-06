<?php
/**
 * Per-origin format policy: Daymark Marks versus ordinary posts.
 *
 * The Daymark cases replay the write order of Daymark 0.23.0
 * (jeffpaul/daymark 2391a7629bee47dba82aab73b530e0ec03e444a0):
 *
 *   publish(): wp_insert_post()            includes/class-publisher.php:874
 *              _daymark_is_mark = '1'       includes/class-publisher.php:929
 *              apply_post_format( mixed )   includes/class-publisher.php:1006 (clears the term)
 *              set_mark_kind( mixed )       includes/class-publisher.php:1007 (kind = photo)
 *              daymark_published            includes/class-publisher.php:1027
 *   update():  POST /daymark/v1/marks/<id>   includes/class-rest-controller.php:4466
 *              (the edit handler; this suite registers a stand-in)
 *              apply_post_format( mixed )   includes/class-publisher.php:1336
 *              wp_update_post()             includes/class-publisher.php:1394
 *              set_mark_kind( mixed )       includes/class-publisher.php:1477
 *
 * tests/integration-daymark/ runs the same lifecycle against the real
 * Daymark plugin; these cases run on every PHP and WordPress matrix row.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Format ownership for Daymark Marks and ordinary posts.
 */
class Test_Format_Policy extends WP_UnitTestCase {

	/**
	 * Site option that selects the Daymark origin's format policy.
	 */
	const OPTION = 'pfbt_daymark_format_policy';

	/**
	 * Mixed image and video Mark body, in Daymark's block order.
	 */
	const MIXED_CONTENT = '<!-- wp:image --><figure class="wp-block-image"><img src="https://example.test/fixture.png" alt=""/></figure><!-- /wp:image --><!-- wp:video --><figure class="wp-block-video"><video controls src="https://example.test/fixture.mp4"></video></figure><!-- /wp:video --><!-- wp:paragraph --><p>Synthetic mixed-media Mark</p><!-- /wp:paragraph -->';

	/**
	 * Post Kinds integration under test.
	 *
	 * @var PFBT_Post_Kinds_Integration|null
	 */
	private $integration = null;

	/**
	 * Register the kind taxonomy like Post Kinds does and rebuild the
	 * integration against it.
	 */
	public function set_up() {
		parent::set_up();

		register_taxonomy(
			'kind',
			array( 'post' ),
			array(
				'hierarchical' => false,
				'public'       => true,
				'show_in_rest' => true,
			)
		);

		foreach ( array( 'note', 'article', 'photo', 'listen', 'watch', 'video' ) as $slug ) {
			wp_insert_term( $slug, 'kind' );
		}

		$this->integration = $this->fresh_integration();

		// Rebuild routes so the posts schema includes the kind taxonomy.
		$GLOBALS['wp_rest_server'] = null;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Detach the integration and drop the taxonomy.
	 */
	public function tear_down() {
		if ( $this->integration ) {
			remove_action( 'init', array( $this->integration, 'register_kind_meta' ), 20 );
			remove_filter( 'pfbt_editor_script_data', array( $this->integration, 'add_kind_mapping_to_editor' ) );
			remove_action( 'set_object_terms', array( $this->integration, 'suggest_kind_on_format_terms' ) );
			remove_action( 'set_object_terms', array( $this->integration, 'suggest_format_on_kind_change' ) );
			remove_action( 'rest_api_init', array( $this->integration, 'register_rest_routes' ) );
			$this->integration = null;
		}

		$this->reset_singleton();

		if ( taxonomy_exists( 'kind' ) ) {
			unregister_taxonomy( 'kind' );
		}

		delete_option( self::OPTION );
		$GLOBALS['wp_rest_server'] = null;

		parent::tear_down();
	}

	/**
	 * Null the integration singleton.
	 */
	private function reset_singleton() {
		$prop = new ReflectionProperty( PFBT_Post_Kinds_Integration::class, 'instance' );
		$prop->setAccessible( true );
		$prop->setValue( null, null );
	}

	/**
	 * Build a fresh integration against the current taxonomy state.
	 *
	 * @return PFBT_Post_Kinds_Integration
	 */
	private function fresh_integration() {
		$this->reset_singleton();
		return PFBT_Post_Kinds_Integration::instance();
	}

	/**
	 * Replay Daymark 0.23.0's publish() writes for a mixed Mark.
	 *
	 * @param string $status Post status Daymark inserts with.
	 * @param string $date   Optional post date for a scheduled Mark.
	 * @return int Post ID.
	 */
	private function daymark_publish( $status = 'publish', $date = '' ) {
		$postarr = array(
			'post_type'    => 'post',
			'post_status'  => $status,
			'post_title'   => 'Synthetic mixed-media Mark',
			'post_content' => wp_slash( self::MIXED_CONTENT ),
		);

		if ( $date ) {
			$postarr['post_date']     = $date;
			$postarr['post_date_gmt'] = get_gmt_from_date( $date );
		}

		$post_id = wp_insert_post( $postarr, true );
		$this->assertIsInt( $post_id );

		update_post_meta( $post_id, '_daymark_is_mark', '1' );
		update_post_meta( $post_id, '_daymark_primary_type', 'mixed' );
		set_post_format( $post_id, false );
		wp_set_object_terms( $post_id, 'photo', 'kind' );
		do_action(
			'daymark_published',
			$post_id,
			array(
				'post_id'      => $post_id,
				'primary_type' => 'mixed',
				'post_status'  => get_post_status( $post_id ),
			)
		);

		return $post_id;
	}

	/**
	 * Replay Daymark 0.23.0's update() writes for a mixed Mark.
	 *
	 * @param int    $post_id Mark ID.
	 * @param string $status  Status Daymark saves.
	 */
	private function daymark_update( $post_id, $status ) {
		// Daymark runs update() from the edit handler of this route, so the
		// replay goes through a stand-in for that handler.
		$update = function () use ( $post_id, $status ) {
			set_post_format( $post_id, false );
			$result = wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => wp_slash( self::MIXED_CONTENT ),
					'post_status'  => $status,
				),
				true
			);
			$this->assertSame( $post_id, $result );
			wp_set_object_terms( $post_id, 'photo', 'kind' );

			return rest_ensure_response( array( 'id' => $post_id ) );
		};

		$register = static function () use ( $update ) {
			register_rest_route(
				'daymark/v1',
				'/marks/(?P<id>\d+)',
				array(
					array(
						'methods'             => WP_REST_Server::EDITABLE,
						'callback'            => $update,
						'permission_callback' => '__return_true',
					),
				)
			);
		};

		add_action( 'rest_api_init', $register );
		$GLOBALS['wp_rest_server'] = null;
		$response                  = rest_do_request( new WP_REST_Request( 'POST', '/daymark/v1/marks/' . $post_id ) );
		remove_action( 'rest_api_init', $register );
		$GLOBALS['wp_rest_server'] = null;

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
	}

	/**
	 * Assert a Mark kept its media blocks, kind and the expected format.
	 *
	 * @param int    $post_id Mark ID.
	 * @param string $format  Expected format slug.
	 * @param string $stage   Lifecycle stage for the failure message.
	 */
	private function assert_mark( $post_id, $format, $stage ) {
		$this->assertSame( $format, get_post_format( $post_id ) ?: 'standard', "$stage: format" );
		$this->assertSame( array( 'photo' ), wp_get_post_terms( $post_id, 'kind', array( 'fields' => 'slugs' ) ), "$stage: kind" );
		$this->assertSame(
			array( 'core/image', 'core/video', 'core/paragraph' ),
			array_values( array_filter( array_column( parse_blocks( get_post_field( 'post_content', $post_id ) ), 'blockName' ) ) ),
			"$stage: media blocks"
		);
	}

	/**
	 * Run a Mark through create, draft edit, scheduled publish and update.
	 *
	 * @param string $format Expected format at every stage.
	 */
	private function assert_lifecycle( $format ) {
		$published = $this->daymark_publish();
		$this->assert_mark( $published, $format, 'immediate create' );
		$this->daymark_update( $published, 'publish' );
		$this->assert_mark( $published, $format, 'later update' );

		$draft = $this->daymark_publish( 'draft' );
		$this->assert_mark( $draft, $format, 'draft create' );
		$this->daymark_update( $draft, 'draft' );
		$this->assert_mark( $draft, $format, 'draft edit' );
		$this->daymark_update( $draft, 'publish' );
		$this->assert_mark( $draft, $format, 'draft publish' );

		$scheduled = $this->daymark_publish( 'future', gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) );
		$this->assertSame( 'future', get_post_status( $scheduled ) );
		$this->assert_mark( $scheduled, $format, 'scheduled create' );
		wp_publish_post( $scheduled );
		$this->assertSame( 'publish', get_post_status( $scheduled ) );
		$this->assert_mark( $scheduled, $format, 'scheduled publish' );
		$this->daymark_update( $scheduled, 'publish' );
		$this->assert_mark( $scheduled, $format, 'scheduled later update' );
	}

	/**
	 * Daymark policy keeps the mixed Mark at Standard through its lifecycle.
	 */
	public function test_daymark_policy_keeps_mixed_mark_standard() {
		update_option( self::OPTION, 'daymark' );

		$this->assert_lifecycle( 'standard' );
	}

	/**
	 * When the Daymark flag is present at insert (the proposed upstream
	 * meta_input change), the first save never carries a detected Image.
	 */
	public function test_daymark_policy_skips_first_insert_when_flag_present_at_insert() {
		update_option( self::OPTION, 'daymark' );
		$seen = array();
		$spy  = static function ( $post_id ) use ( &$seen ) {
			$seen[] = get_post_format( $post_id ) ?: 'standard';
		};
		add_action( 'wp_after_insert_post', $spy, 8 );

		$post_id = wp_insert_post(
			array(
				'post_status'  => 'publish',
				'post_title'   => 'Flagged at insert',
				'post_content' => wp_slash( self::MIXED_CONTENT ),
				'meta_input'   => array( '_daymark_is_mark' => '1' ),
			)
		);

		remove_action( 'wp_after_insert_post', $spy, 8 );
		$this->assertSame( array( 'standard' ), $seen );
		$this->assertFalse( get_post_format( $post_id ) );
		$this->assertSame( 'image', get_post_meta( $post_id, PFBT_Format_Detector::META_KEY_DETECTED, true ), 'detection is still recorded' );
	}

	/**
	 * Daymark policy holds even with the reverse bridge disabled.
	 */
	public function test_daymark_policy_without_reverse_bridge() {
		update_option( self::OPTION, 'daymark' );
		add_filter( 'pfbt_auto_suggest_format', '__return_false' );

		$this->assert_lifecycle( 'standard' );
	}

	/**
	 * Companion policy classifies the mixed Mark as Image.
	 */
	public function test_companion_policy_classifies_mixed_mark_image() {
		update_option( self::OPTION, 'post-formats' );

		$this->assert_lifecycle( 'image' );
	}

	/**
	 * Companion classification does not depend on the kind → format bridge.
	 */
	public function test_companion_policy_without_reverse_bridge() {
		update_option( self::OPTION, 'post-formats' );
		add_filter( 'pfbt_auto_suggest_format', '__return_false' );

		$this->assert_lifecycle( 'image' );
	}

	/**
	 * With no stored choice the plugin default is the companion policy.
	 */
	public function test_unset_or_unknown_policy_uses_plugin_default() {
		$this->assert_mark( $this->daymark_publish(), 'image', 'unset policy' );

		update_option( self::OPTION, 'bogus' );
		$this->assert_mark( $this->daymark_publish(), 'image', 'unknown policy' );
	}

	/**
	 * The pfbt_daymark_format_policy filter outranks the stored option.
	 */
	public function test_filter_overrides_site_default() {
		update_option( self::OPTION, 'post-formats' );
		$filter = static function () {
			return 'daymark';
		};
		add_filter( 'pfbt_daymark_format_policy', $filter );

		$this->assert_mark( $this->daymark_publish(), 'standard', 'filtered policy' );

		remove_filter( 'pfbt_daymark_format_policy', $filter );
	}

	/**
	 * An explicit per-post format outranks the companion site default.
	 */
	public function test_explicit_mark_format_outranks_companion_default() {
		update_option( self::OPTION, 'post-formats' );
		$post_id = $this->daymark_publish();

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_param( 'format', 'standard' );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );

		$this->daymark_update( $post_id, 'publish' );
		$this->assert_mark( $post_id, 'standard', 'explicit Standard after Daymark update' );
	}

	/**
	 * A post without the Daymark flag keeps detection under either policy.
	 */
	public function test_ordinary_post_detection_ignores_daymark_policy() {
		foreach ( array( 'daymark', 'post-formats' ) as $policy ) {
			update_option( self::OPTION, $policy );
			$post_id = self::factory()->post->create( array( 'post_content' => self::MIXED_CONTENT ) );

			$this->assertSame( 'image', get_post_format( $post_id ), "$policy: detected format" );
			$this->assertSame( array( 'photo' ), wp_get_post_terms( $post_id, 'kind', array( 'fields' => 'slugs' ) ), "$policy: format → kind" );
		}
	}

	/**
	 * Ordinary posts keep kind → format and format → kind propagation.
	 */
	public function test_ordinary_post_propagation_both_ways_under_daymark_policy() {
		update_option( self::OPTION, 'daymark' );

		$kind_first = self::factory()->post->create( array( 'post_content' => '' ) );
		wp_set_post_terms( $kind_first, array( 'listen' ), 'kind' );
		$this->assertSame( 'audio', get_post_format( $kind_first ), 'kind → format' );

		$format_first = self::factory()->post->create( array( 'post_content' => '' ) );
		wp_set_post_terms( $format_first, array(), 'kind' );
		set_post_format( $format_first, 'audio' );
		$this->assertSame( array( 'listen' ), wp_get_post_terms( $format_first, 'kind', array( 'fields' => 'slugs' ) ), 'format → kind' );
	}

	/**
	 * A REST create with an explicit Standard format survives the kind write
	 * in the same request.
	 */
	public function test_rest_create_explicit_standard_survives_kind_terms() {
		$photo   = get_term_by( 'slug', 'photo', 'kind' );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts' );
		$request->set_param( 'title', 'Explicit Standard' );
		$request->set_param( 'content', self::MIXED_CONTENT );
		$request->set_param( 'status', 'publish' );
		$request->set_param( 'format', 'standard' );
		$request->set_param( 'kind', array( $photo->term_id ) );

		$response = rest_do_request( $request );
		$this->assertSame( 201, $response->get_status() );
		$post_id = $response->get_data()['id'];

		$this->assertFalse( get_post_format( $post_id ), 'create: explicit Standard' );
		$this->assertSame( 'standard', $response->get_data()['format'], 'create: response format' );

		wp_set_post_terms( $post_id, array( 'watch' ), 'kind' );
		$this->assertFalse( get_post_format( $post_id ), 'later kind change' );
	}

	/**
	 * A REST create with an explicit non-standard format survives later kind writes.
	 */
	public function test_rest_create_explicit_aside_survives_kind_terms() {
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts' );
		$request->set_param( 'title', 'Explicit Aside' );
		$request->set_param( 'content', self::MIXED_CONTENT );
		$request->set_param( 'status', 'publish' );
		$request->set_param( 'format', 'aside' );

		$response = rest_do_request( $request );
		$this->assertSame( 201, $response->get_status() );
		$post_id = $response->get_data()['id'];

		$this->assertSame( 'aside', get_post_format( $post_id ) );
		wp_set_post_terms( $post_id, array( 'photo' ), 'kind' );
		$this->assertSame( 'aside', get_post_format( $post_id ) );
	}

	/**
	 * A REST update with an explicit Standard format survives the kind write
	 * in the same request and later kind writes.
	 */
	public function test_rest_update_explicit_standard_survives_kind_terms() {
		$post_id = self::factory()->post->create( array( 'post_content' => self::MIXED_CONTENT ) );
		$this->assertSame( 'image', get_post_format( $post_id ) );

		$photo   = get_term_by( 'slug', 'photo', 'kind' );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_param( 'format', 'standard' );
		$request->set_param( 'kind', array( $photo->term_id ) );

		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( get_post_format( $post_id ), 'update: explicit Standard' );

		wp_set_post_terms( $post_id, array( 'listen' ), 'kind' );
		$this->assertFalse( get_post_format( $post_id ), 'later kind change' );
	}

	/**
	 * A REST update that omits the format keeps kind → format propagation.
	 */
	public function test_rest_update_without_format_keeps_propagation() {
		$post_id = self::factory()->post->create( array( 'post_content' => '' ) );

		$listen  = get_term_by( 'slug', 'listen', 'kind' );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_param( 'kind', array( $listen->term_id ) );

		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( 'audio', get_post_format( $post_id ) );
		$this->assertFalse( PFBT_Format_Detector::is_manual( $post_id ) );
	}

	/**
	 * A REST save that sends the post's current format isn't a format
	 * choice, so a later kind still suggests the format, as before the
	 * policy existed.
	 */
	public function test_rest_unchanged_format_keeps_propagation() {
		$post_id = self::factory()->post->create( array( 'post_content' => '' ) );
		$this->assertFalse( get_post_format( $post_id ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_param( 'title', 'Saved with its current format' );
		$request->set_param( 'format', 'standard' );

		$this->assertSame( 200, rest_do_request( $request )->get_status() );

		wp_set_post_terms( $post_id, array( 'photo' ), 'kind' );
		$this->assertSame( 'image', get_post_format( $post_id ), 'later kind' );
		$this->assertFalse( PFBT_Format_Detector::is_manual( $post_id ), 'unchanged format' );
	}

	/**
	 * The format microformats flag and the policy do not read each other.
	 */
	public function test_microformats_flag_is_independent_of_policy() {
		$flag_before = PFBT_Feature_Flags::has_indieweb();

		update_option( self::OPTION, 'daymark' );
		$this->assertSame( $flag_before, PFBT_Feature_Flags::has_indieweb(), 'policy does not toggle microformats' );
		$this->assertNull( get_option( 'pfbt_feature_indieweb_integration', null ), 'policy writes no microformats option' );

		PFBT_Feature_Flags::set_flag( 'indieweb_integration', ! $flag_before );
		$this->assert_mark( $this->daymark_publish(), 'standard', 'microformats toggled, Daymark policy' );

		update_option( self::OPTION, 'post-formats' );
		$this->assert_mark( $this->daymark_publish(), 'image', 'microformats toggled, companion policy' );

		PFBT_Feature_Flags::reset_flag( 'indieweb_integration' );
	}

	/**
	 * Editor pattern availability does not depend on the policy.
	 */
	public function test_pattern_availability_is_independent_of_policy() {
		$registry = WP_Block_Patterns_Registry::get_instance();
		$before   = array_column( $registry->get_all_registered(), 'name' );

		update_option( self::OPTION, 'daymark' );
		PFBT_Pattern_Manager::instance()->register_v2_display_patterns();

		$this->assertSame( $before, array_column( $registry->get_all_registered(), 'name' ) );
		$this->assertSame( 'daymark', get_option( self::OPTION ) );
	}

	/**
	 * Rendered microformats depend on the format microformats option alone.
	 *
	 * Crosses the option (on, off) with each format ownership policy and with
	 * this plugin's editor patterns registered and unregistered. For each
	 * state it rebuilds the mf2 generator the way a new request does, renders
	 * one ordinary Image post in the singular main loop, and records every
	 * mismatch before asserting, so a coupling names each state it breaks.
	 */
	public function test_rendered_microformats_depend_only_on_the_option() {
		$registry = WP_Block_Patterns_Registry::get_instance();
		$ours     = function () use ( $registry ) {
			$names = array_column( $registry->get_all_registered(), 'name' );
			$names = array_values(
				array_filter(
					$names,
					function ( $name ) {
						return 0 === strpos( $name, 'pfbt/' );
					}
				)
			);
			sort( $names );
			return $names;
		};

		PFBT_Pattern_Manager::instance()->register_v2_display_patterns();
		$patterns = $ours();
		$this->assertNotEmpty( $patterns, 'this plugin registers editor patterns' );

		$post_id = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:image --><figure class="wp-block-image"><img src="https://example.test/fixture.png" alt=""/></figure><!-- /wp:image -->',
			)
		);
		set_post_format( $post_id, 'image' );

		$expected = array();
		$failures = array();

		try {
			foreach ( array( true, false ) as $option ) {
				foreach ( array( PFBT_Format_Policy::DAYMARK, PFBT_Format_Policy::POST_FORMATS ) as $policy ) {
					foreach ( array( true, false ) as $available ) {
						$state = sprintf( 'option %s, policy %s, patterns %s', $option ? 'on' : 'off', $policy, $available ? 'available' : 'unavailable' );

						PFBT_Feature_Flags::set_flag( 'indieweb_integration', $option );
						update_option( self::OPTION, $policy );
						$this->set_patterns( $available );
						$this->rebuild_mf2();

						if ( $option !== PFBT_Feature_Flags::has_indieweb() ) {
							$failures[] = "$state: option reads " . ( PFBT_Feature_Flags::has_indieweb() ? 'on' : 'off' );
						}
						if ( $policy !== get_option( self::OPTION ) ) {
							$failures[] = "$state: policy reads " . get_option( self::OPTION );
						}
						if ( ( $available ? $patterns : array() ) !== $ours() ) {
							$failures[] = "$state: patterns read " . implode( ',', $ours() );
						}

						$rendered = $this->render_mf2( $post_id );
						$key      = $option ? 'on' : 'off';
						if ( ! isset( $expected[ $key ] ) ) {
							$expected[ $key ] = $rendered;
						} elseif ( $expected[ $key ] !== $rendered ) {
							$failures[] = "$state: rendered " . wp_json_encode( $rendered ) . ', expected ' . wp_json_encode( $expected[ $key ] );
						}
					}
				}
			}
		} finally {
			PFBT_Feature_Flags::reset_flag( 'indieweb_integration' );
			$this->set_patterns( true );
			$this->rebuild_mf2();
		}

		$this->assertSame( array(), $failures );
		$this->assertSame(
			array(
				'entry'   => array( 'h-entry' ),
				'content' => 'e-content',
				'author'  => true,
			),
			$expected['on'],
			'option on renders mf2'
		);
		$this->assertSame(
			array(
				'entry'   => array(),
				'content' => '',
				'author'  => false,
			),
			$expected['off'],
			'option off renders no mf2'
		);
	}

	/**
	 * Register or unregister this plugin's editor patterns.
	 *
	 * @param bool $available Whether the patterns are registered.
	 */
	private function set_patterns( $available ) {
		$registry = WP_Block_Patterns_Registry::get_instance();
		foreach ( array_column( $registry->get_all_registered(), 'name' ) as $name ) {
			if ( 0 === strpos( $name, 'pfbt/' ) ) {
				unregister_block_pattern( $name );
			}
		}
		if ( $available ) {
			PFBT_Pattern_Manager::instance()->register_v2_display_patterns();
		}
	}

	/**
	 * Drop the mf2 generator's hooks and build it again, as a new request
	 * reads the option when the plugin loads.
	 */
	private function rebuild_mf2() {
		$prop = new ReflectionProperty( PFBT_Format_Mf2::class, 'instance' );
		$prop->setAccessible( true );
		$old = $prop->getValue();
		if ( $old ) {
			remove_filter( 'post_class', array( $old, 'add_mf2_post_classes' ), 10 );
			remove_filter( 'the_content', array( $old, 'wrap_content_mf2' ), 5 );
			remove_filter( 'the_author', array( $old, 'wrap_author_hcard' ) );
		}
		$prop->setValue( null, null );
		PFBT_Format_Mf2::instance();
	}

	/**
	 * Render a post in the singular main loop and keep only its mf2 parts.
	 *
	 * @param int $post_id Post ID.
	 * @return array{entry: string[], content: string, author: bool}
	 */
	private function render_mf2( $post_id ) {
		$this->go_to( get_permalink( $post_id ) );
		$this->assertTrue( is_singular( 'post' ), 'singular post view' );

		$rendered = array();
		while ( have_posts() ) {
			the_post();
			$entry = array_values(
				array_filter(
					get_post_class(),
					function ( $token ) {
						return 1 === preg_match( '/^(h|p|u|dt|e)-/', $token );
					}
				)
			);
			$content  = apply_filters( 'the_content', get_the_content() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
			$rendered = array(
				'entry'   => $entry,
				'content' => 1 === preg_match( '/<div class="([^"]*\be-content\b[^"]*)">/', $content, $match ) ? $match[1] : '',
				'author'  => false !== strpos( get_the_author(), 'h-card' ),
			);
		}
		wp_reset_postdata();

		return $rendered;
	}
}
