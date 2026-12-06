<?php
/**
 * Game activities keep the Status format.
 *
 * Post Kinds for IndieWeb records plays, wishes and acquisitions as `post`
 * posts with a term in the `kind` taxonomy. This suite has no Post Kinds
 * checkout, so it registers a stand-in `kind` taxonomy and terms by name
 * only, the same way test-post-kinds-integration.php does. The Post Kinds
 * suite (tests/integration-pkiw) repeats the end-to-end cases against the
 * real plugin.
 *
 * Fixtures follow the Games Collector contract (CONTRACT.md §9): FX-A1 is
 * a play of Harbor Lights, FX-A5 a wish for Harbor Lights: Storm Season,
 * FX-A6 the acquisition converted from that wish.
 *
 * @package PostFormatsBlockThemes
 */

require_once dirname( __DIR__ ) . '/helpers/class-pfbt-rss-chat-router-stand-in.php';

/**
 * Test that play, wish and acquisition map to status and stay there.
 */
class Test_Game_Activity_Formats extends WP_UnitTestCase {

	/**
	 * Kind terms the stand-in taxonomy needs: the three game kinds, plus
	 * the kinds PFBT suggests for the standard and status formats.
	 *
	 * @var string[]
	 */
	private const KIND_TERMS = array( 'play', 'wish', 'acquisition', 'note', 'article' );

	/**
	 * Integration instance under test.
	 *
	 * @var PFBT_Post_Kinds_Integration|null
	 */
	private $integration = null;

	/**
	 * Router stand-in, when a test opens a routing window.
	 *
	 * @var PFBT_RSS_Chat_Router_Stand_In|null
	 */
	private $router = null;

	/**
	 * Callback that re-saves the kind inside the routing window.
	 *
	 * @var callable|null
	 */
	private $kind_resync = null;

	/**
	 * Register the stand-in kind taxonomy and build a fresh integration.
	 */
	public function set_up() {
		parent::set_up();

		register_taxonomy(
			'kind',
			array( 'post' ),
			array(
				'hierarchical' => false,
				'public'       => true,
			)
		);

		foreach ( self::KIND_TERMS as $slug ) {
			wp_insert_term( $slug, 'kind' );
		}

		$this->integration = $this->fresh_integration();
	}

	/**
	 * Remove the hooks this test added and reset global state.
	 */
	public function tear_down() {
		if ( $this->router ) {
			$this->router->detach();
			$this->router = null;
		}

		if ( $this->kind_resync ) {
			remove_action( 'wp_after_insert_post', $this->kind_resync, 10 );
			$this->kind_resync = null;
		}

		if ( $this->integration ) {
			remove_action( 'init', array( $this->integration, 'register_kind_meta' ), 20 );
			remove_filter( 'pfbt_editor_script_data', array( $this->integration, 'add_kind_mapping_to_editor' ) );
			remove_action( 'set_object_terms', array( $this->integration, 'suggest_kind_on_format_terms' ) );
			remove_action( 'set_object_terms', array( $this->integration, 'suggest_format_on_kind_change' ) );
			remove_action( 'rest_api_init', array( $this->integration, 'register_rest_routes' ) );
			$this->integration = null;
		}

		self::reset_singleton();

		if ( taxonomy_exists( 'kind' ) ) {
			unregister_taxonomy( 'kind' );
		}

		parent::tear_down();
	}

	/**
	 * Null the singleton so the next instance() call re-runs the active check.
	 */
	private static function reset_singleton() {
		$prop = new ReflectionProperty( PFBT_Post_Kinds_Integration::class, 'instance' );
		$prop->setAccessible( true );
		$prop->setValue( null, null );
	}

	/**
	 * Build a fresh integration instance against the stand-in taxonomy.
	 *
	 * @return PFBT_Post_Kinds_Integration
	 */
	private function fresh_integration() {
		self::reset_singleton();
		return PFBT_Post_Kinds_Integration::instance();
	}

	/**
	 * The kind-to-format map sends each game kind to status.
	 *
	 * Guards class-pfbt-post-kinds-integration.php, the play, wish and
	 * acquisition rows of $kind_format_map.
	 *
	 * @dataProvider data_game_kinds
	 *
	 * @param string $kind Kind slug.
	 */
	public function test_game_kind_maps_to_status( $kind ) {
		$this->assertTrue( $this->integration->is_post_kinds_active() );
		$this->assertSame( 'status', $this->integration->get_format_for_kind( $kind ) );
		$this->assertSame( 'status', $this->integration->get_all_kind_format_mappings()[ $kind ] );
	}

	/**
	 * The kind-card map sends each game card block to status.
	 *
	 * Guards class-format-registry.php, the play-card, wish-card and
	 * acquisition-card rows of $kind_card_map.
	 *
	 * @dataProvider data_game_kinds
	 *
	 * @param string $kind Kind slug.
	 */
	public function test_game_card_block_maps_to_status( $kind ) {
		$this->assertSame(
			'status',
			PFBT_Format_Registry::get_format_by_block( 'post-kinds-indieweb/' . $kind . '-card' )
		);
	}

	/**
	 * Setting a game kind on a post with no format gives it status.
	 *
	 * @dataProvider data_game_kinds
	 *
	 * @param string $kind  Kind slug.
	 * @param string $title Fixture post title.
	 */
	public function test_setting_game_kind_sets_status_format( $kind, $title ) {
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => $title,
				'post_content' => '',
			)
		);

		wp_set_post_terms( $post_id, array( $kind ), 'kind' );

		$this->assertSame( 'status', get_post_format( $post_id ) );
		$this->assertSame( array( 'post-format-status' ), PFBT_RSS_Chat_Router_Stand_In::stored_format_slugs( $post_id ) );
		$this->assertSame( array( $kind ), wp_get_post_terms( $post_id, 'kind', array( 'fields' => 'slugs' ) ) );
	}

	/**
	 * A game activity published while RSS Chat Routing sends it to rss.chat
	 * keeps the status format it already had.
	 *
	 * The draft gets its kind first, the way the block editor assigns terms
	 * before `wp_after_insert_post`. Publishing then runs the routing window,
	 * and inside it the kind is saved again, the way Post Kinds' first-block
	 * sync does at `wp_after_insert_post` priority 10. PFBT reacts to that
	 * kind save while the post reads as chat; it must not write chat.
	 *
	 * @dataProvider data_game_kinds
	 *
	 * @param string $kind  Kind slug.
	 * @param string $title Fixture post title.
	 */
	public function test_game_activity_keeps_status_when_routed_to_rss_chat( $kind, $title ) {
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => $title,
				'post_content' => '',
				'post_status'  => 'draft',
			)
		);
		wp_set_post_terms( $post_id, array( $kind ), 'kind' );
		$this->assertSame( 'status', get_post_format( $post_id ), 'Precondition: the draft has the status format.' );

		$this->kind_resync = static function ( $routed_post_id ) use ( $post_id, $kind ) {
			if ( (int) $routed_post_id === $post_id ) {
				wp_set_post_terms( $post_id, array( $kind ), 'kind' );
			}
		};
		add_action( 'wp_after_insert_post', $this->kind_resync, 10, 1 );

		$this->router = new PFBT_RSS_Chat_Router_Stand_In();
		$this->router->attach();

		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'publish',
			)
		);

		$this->router->detach();

		$this->assertSame(
			'chat',
			$this->router->formats_seen_in_window[ $post_id ] ?? null,
			'The routing window never engaged, so this test proved nothing.'
		);
		$this->assertSame( 'status', get_post_format( $post_id ) );
		$this->assertSame( array( 'post-format-status' ), PFBT_RSS_Chat_Router_Stand_In::stored_format_slugs( $post_id ) );
		$this->assertSame( array( $kind ), wp_get_post_terms( $post_id, 'kind', array( 'fields' => 'slugs' ) ) );
	}

	/**
	 * Data provider: game kinds with their contract fixture titles.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function data_game_kinds() {
		return array(
			'FX-A1 play'        => array( 'play', 'Played Harbor Lights' ),
			'FX-A5 wish'        => array( 'wish', 'Wish: Harbor Lights: Storm Season' ),
			'FX-A6 acquisition' => array( 'acquisition', 'Acquired Harbor Lights: Storm Season' ),
		);
	}
}
