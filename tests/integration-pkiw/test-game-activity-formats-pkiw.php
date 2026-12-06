<?php
/**
 * Game activities keep the Status format with Post Kinds loaded.
 *
 * Runs against the Post Kinds for IndieWeb checkout the phpunit-pkiw CI
 * job provides, so the `kind` taxonomy, the play, wish and acquisition
 * card blocks, and Post Kinds' first-block kind sync are all real.
 *
 * Fixtures follow the Games Collector contract (CONTRACT.md §9). IDs are
 * synthetic (9000001 and up) and never leave the test.
 *
 * @package PostFormatsBlockThemes
 */

require_once dirname( __DIR__ ) . '/helpers/class-pfbt-rss-chat-router-stand-in.php';

/**
 * Test that game activity posts publish as status, routed or not.
 */
class Test_Game_Activity_Formats_PKIW extends WP_UnitTestCase {

	/**
	 * Meta key Post Kinds sets when its first-block sync assigns a kind.
	 *
	 * Mirrors PKIW\Taxonomy::AUTO_KIND_META_KEY.
	 *
	 * @var string
	 */
	private const PKIW_AUTO_KIND_META_KEY = '_pkiw_kind_auto_assigned';

	/**
	 * Router stand-in, when a test opens a routing window.
	 *
	 * @var PFBT_RSS_Chat_Router_Stand_In|null
	 */
	private $router = null;

	/**
	 * Make sure the kind terms the fixtures need exist.
	 *
	 * Post Kinds creates its default terms on `init`; this only fills a
	 * gap if the test database started without them.
	 */
	public function set_up() {
		parent::set_up();

		foreach ( array( 'play', 'wish', 'acquisition', 'note' ) as $slug ) {
			if ( ! term_exists( $slug, 'kind' ) ) {
				wp_insert_term( $slug, 'kind' );
			}
		}
	}

	/**
	 * Remove the router stand-in if a test attached one.
	 */
	public function tear_down() {
		if ( $this->router ) {
			$this->router->detach();
			$this->router = null;
		}

		parent::tear_down();
	}

	/**
	 * Post Kinds is loaded and registers the game kinds and card blocks.
	 */
	public function test_post_kinds_provides_game_kinds_and_cards() {
		$this->assertTrue( defined( 'PKIW_VERSION' ) );
		$this->assertTrue( taxonomy_exists( 'kind' ) );
		$this->assertTrue( PFBT_Post_Kinds_Integration::instance()->is_post_kinds_active() );

		foreach ( array( 'play', 'wish', 'acquisition' ) as $kind ) {
			$this->assertNotNull( term_exists( $kind, 'kind' ), "Kind '$kind' is missing." );
			$this->assertTrue(
				WP_Block_Type_Registry::get_instance()->is_registered( 'post-kinds-indieweb/' . $kind . '-card' ),
				"Block post-kinds-indieweb/$kind-card is not registered."
			);
		}
	}

	/**
	 * A published game activity whose first block is its kind card gets the
	 * status format and the matching kind.
	 *
	 * @dataProvider data_game_activities
	 *
	 * @param string $kind    Kind slug.
	 * @param string $title   Fixture post title.
	 * @param string $content Fixture post content.
	 */
	public function test_game_activity_publishes_as_status( $kind, $title, $content ) {
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => $title,
				'post_content' => $content,
			)
		);

		$this->assertSame( 'status', get_post_meta( $post_id, PFBT_Format_Detector::META_KEY_DETECTED, true ) );
		$this->assertSame( 'status', get_post_format( $post_id ) );
		$this->assertSame( array( 'post-format-status' ), PFBT_RSS_Chat_Router_Stand_In::stored_format_slugs( $post_id ) );
		$this->assertSame( array( $kind ), wp_get_post_terms( $post_id, 'kind', array( 'fields' => 'slugs' ) ) );
	}

	/**
	 * A game activity published while RSS Chat Routing sends it to rss.chat
	 * keeps the status format.
	 *
	 * Post Kinds assigns the kind from the first block at
	 * `wp_after_insert_post` priority 10, inside the routing window, while
	 * the post reads as chat. PFBT's kind-to-format handler runs on that
	 * kind change; it must not write chat.
	 *
	 * @dataProvider data_game_activities
	 *
	 * @param string $kind    Kind slug.
	 * @param string $title   Fixture post title.
	 * @param string $content Fixture post content.
	 */
	public function test_game_activity_keeps_status_when_routed_to_rss_chat( $kind, $title, $content ) {
		$this->router = new PFBT_RSS_Chat_Router_Stand_In();
		$this->router->attach();

		$post_id = self::factory()->post->create(
			array(
				'post_title'   => $title,
				'post_content' => $content,
			)
		);

		$this->router->detach();

		$this->assertSame(
			'chat',
			$this->router->formats_seen_in_window[ $post_id ] ?? null,
			'The routing window never engaged, so this test proved nothing.'
		);
		$this->assertSame(
			$kind,
			get_post_meta( $post_id, self::PKIW_AUTO_KIND_META_KEY, true ),
			'Post Kinds did not assign the kind inside the routing window.'
		);
		$this->assertSame( 'status', get_post_format( $post_id ) );
		$this->assertSame( array( 'post-format-status' ), PFBT_RSS_Chat_Router_Stand_In::stored_format_slugs( $post_id ) );
		$this->assertSame( array( $kind ), wp_get_post_terms( $post_id, 'kind', array( 'fields' => 'slugs' ) ) );
	}

	/**
	 * Data provider: game activities from the contract fixtures.
	 *
	 * FX-A1 plays FX-W1 (bgg:boardgame:9000001). FX-A5 wishes for FX-W3
	 * (bgg:boardgameexpansion:9000003). FX-A6 acquires FX-W3 for 30.00,
	 * with the price kept private.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public function data_game_activities() {
		return array(
			'FX-A1 play'        => array(
				'play',
				'Played Harbor Lights',
				'<!-- wp:post-kinds-indieweb/play-card {"title":"Harbor Lights","bggId":"9000001","status":"completed"} /-->',
			),
			'FX-A5 wish'        => array(
				'wish',
				'Wish: Harbor Lights: Storm Season',
				'<!-- wp:post-kinds-indieweb/wish-card {"title":"Harbor Lights: Storm Season","url":"https://boardgamegeek.com/boardgameexpansion/9000003"} /-->',
			),
			'FX-A6 acquisition' => array(
				'acquisition',
				'Acquired Harbor Lights: Storm Season',
				'<!-- wp:post-kinds-indieweb/acquisition-card {"title":"Harbor Lights: Storm Season","cost":"30.00","showCostPublicly":false} /-->',
			),
		);
	}
}
