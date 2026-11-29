<?php
/**
 * Pins the whole post-formats/* ability surface: schemas, exposure, who may
 * call each ability on each channel, and that no stored secret leaks out.
 *
 * The snapshot in tests/fixtures/ability-surface.json is the contract. It is
 * generated, never edited by hand. When a schema or exposure change is
 * intended, regenerate it and commit the diff, so review sees it:
 *
 *     PFBT_UPDATE_ABILITY_SNAPSHOT=1 vendor/bin/phpunit --filter test_snapshot_names_match_registry
 *
 * The leak scan runs every ability, writes included, as every role on both
 * channels and scans every result: each WP_Error code's messages and data,
 * and REST bodies and headers. It reads the canary set after the run, so
 * canaries minted during it count, and that set includes what WordPress
 * stores for each user: the session verifiers (SHA-256 keys in the
 * session_tokens user meta) and application password hashes.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Ability surface contract tests.
 *
 * @covers PFBT_Abilities_Manager
 * @covers PFBT_Abilities_Formats
 * @covers PFBT_Core_Abilities
 * @covers PFBT_IndieWeb_Abilities
 * @covers PFBT_MCP_Abilities
 */
class Test_Ability_Surface extends WP_UnitTestCase {

	const SNAPSHOT = __DIR__ . '/../fixtures/ability-surface.json';

	const ROLES = array( 'anonymous', 'subscriber', 'author', 'editor', 'administrator' );

	/**
	 * Expected check_permissions() result per role, in ROLES order.
	 *
	 * Every permission callback here is a sitewide capability check, so the
	 * same row holds for the published and the private fixture post:
	 * 'read' reads allow subscriber and up, 'edit_posts' allows author and
	 * up, and the bulk repair needs 'manage_options'. Object-level checks on
	 * a specific post live in each execute callback; OBJECT_CELLS pins them.
	 */
	const PERMISSIONS = array(
		'post-formats/list-formats'            => array( false, true, true, true, true ),
		'post-formats/get-format-template'     => array( false, false, true, true, true ),
		'post-formats/validate-format'         => array( false, false, true, true, true ),
		'post-formats/set-post-format'         => array( false, false, true, true, true ),
		'post-formats/get-post-format'         => array( false, true, true, true, true ),
		'post-formats/score-format'            => array( false, false, true, true, true ),
		'post-formats/detect-format'           => array( false, false, true, true, true ),
		'post-formats/switch-format'           => array( false, false, true, true, true ),
		'post-formats/repair-formats'          => array( false, false, false, false, true ),
		'post-formats/get-format-stats'        => array( false, false, true, true, true ),
		'post-formats/mf2-markup'              => array( false, true, true, true, true ),
		'post-formats/mf2-validate'            => array( false, false, true, true, true ),
		'post-formats/posse-prepare'           => array( false, false, true, true, true ),
		'post-formats/posse-targets'           => array( false, false, true, true, true ),
		'post-formats/webmention-context'      => array( false, true, true, true, true ),
		'post-formats/suggest-format'          => array( false, true, true, true, true ),
		'post-formats/analyze-content'         => array( false, true, true, true, true ),
		'post-formats/validate-format-content' => array( false, true, true, true, true ),
		'post-formats/get-format-signals'      => array( false, true, true, true, true ),
	);

	/**
	 * Abilities that change data. None may be MCP-public or annotated readonly.
	 */
	const WRITES = array(
		'post-formats/set-post-format',
		'post-formats/switch-format',
		'post-formats/repair-formats',
	);

	/**
	 * The MCP-public read list, pinned. These carry no readonly annotation;
	 * the deployment treats them as reads only because they are on this list,
	 * so adding a name here must be a deliberate, reviewed change.
	 */
	const MCP_PUBLIC_READS = array(
		'post-formats/list-formats',
		'post-formats/get-format-template',
		'post-formats/validate-format',
		'post-formats/get-post-format',
		'post-formats/score-format',
		'post-formats/suggest-format',
		'post-formats/analyze-content',
		'post-formats/validate-format-content',
		'post-formats/get-format-signals',
		'post-formats/mf2-markup',
		'post-formats/mf2-validate',
		'post-formats/posse-prepare',
		'post-formats/posse-targets',
		'post-formats/webmention-context',
	);

	/**
	 * Expected outcome of each post-scoped ability, per target post and role
	 * (ROLES order), as "PHP result/REST status". "ok" is a success, "deny"
	 * is the permission callback's refusal (ability_invalid_permissions over
	 * PHP, rest_ability_cannot_execute over REST), and any other word is the
	 * error code the execute callback returns on both channels.
	 *
	 * Written from intent: a subscriber reads published posts only, an author
	 * reads and edits their own posts and reads a peer's published post, and
	 * editors and administrators may do both on any post.
	 */
	const OBJECT_CELLS = array(
		//                                                        anonymous    subscriber              author                  editor    administrator
		'post-formats/get-post-format' => array(
			'own publish'  => array( 'deny/401', 'ok/200', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'pfbt_forbidden/403', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'ok/200', 'ok/200', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'pfbt_forbidden/403', 'pfbt_forbidden/403', 'ok/200', 'ok/200' ),
		),
		'post-formats/mf2-markup'      => array(
			'own publish'  => array( 'deny/401', 'ok/200', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'pfbt_forbidden/403', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'ok/200', 'ok/200', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'pfbt_forbidden/403', 'pfbt_forbidden/403', 'ok/200', 'ok/200' ),
		),
		'post-formats/mf2-validate'    => array(
			'own publish'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'deny/403', 'pfbt_forbidden/403', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'deny/403', 'pfbt_forbidden/403', 'ok/200', 'ok/200' ),
		),
		'post-formats/posse-prepare'   => array(
			'own publish'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'deny/403', 'pfbt_forbidden/403', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'deny/403', 'pfbt_forbidden/403', 'ok/200', 'ok/200' ),
		),
		'post-formats/detect-format'   => array(
			'own publish'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'deny/403', 'forbidden/403', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'deny/403', 'forbidden/403', 'ok/200', 'ok/200' ),
		),
		'post-formats/set-post-format' => array(
			'own publish'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'deny/403', 'forbidden/403', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'deny/403', 'forbidden/403', 'ok/200', 'ok/200' ),
		),
		'post-formats/switch-format'   => array(
			'own publish'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'deny/403', 'forbidden/403', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'deny/403', 'forbidden/403', 'ok/200', 'ok/200' ),
		),
		'post-formats/repair-formats'  => array(
			'own publish'  => array( 'deny/401', 'deny/403', 'deny/403', 'deny/403', 'ok/200' ),
			'own private'  => array( 'deny/401', 'deny/403', 'deny/403', 'deny/403', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'deny/403', 'deny/403', 'deny/403', 'ok/200' ),
			'peer private' => array( 'deny/401', 'deny/403', 'deny/403', 'deny/403', 'ok/200' ),
		),
	);

	const CONTENT = '<!-- wp:quote --><blockquote class="wp-block-quote"><p>Fixture quote.</p></blockquote><!-- /wp:quote -->';

	/**
	 * User ID per role; anonymous is 0.
	 *
	 * @var array<string, int>
	 */
	private $users = array();

	/**
	 * Author-owned fixture posts keyed by status.
	 *
	 * @var array<string, int>
	 */
	private $posts = array();

	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API needs WordPress 6.9 or later.' );
		}

		$this->users = array( 'anonymous' => 0 );
		foreach ( array_slice( self::ROLES, 1 ) as $role ) {
			$this->users[ $role ] = self::factory()->user->create( array( 'role' => $role ) );
		}
		foreach ( array( 'publish', 'private' ) as $status ) {
			$this->posts[ $status ] = self::factory()->post->create(
				array(
					'post_status'  => $status,
					'post_author'  => $this->users['author'],
					'post_content' => self::CONTENT,
				)
			);
		}

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * A schema-valid input for each ability, bound to the given post.
	 *
	 * @param string $name    Ability name.
	 * @param int    $post_id Fixture post ID.
	 * @return array
	 */
	private function input( $name, $post_id ) {
		$inputs = array(
			'post-formats/list-formats'            => array( 'include_counts' => true ),
			'post-formats/get-format-template'     => array( 'format' => 'quote' ),
			'post-formats/validate-format'         => array(
				'format'  => 'quote',
				'content' => self::CONTENT,
			),
			'post-formats/set-post-format'         => array(
				'post_id' => $post_id,
				'format'  => 'quote',
			),
			'post-formats/get-post-format'         => array( 'post_id' => $post_id ),
			'post-formats/score-format'            => array( 'content' => self::CONTENT ),
			'post-formats/detect-format'           => array( 'post_id' => $post_id ),
			'post-formats/switch-format'           => array(
				'post_id'    => $post_id,
				'new_format' => 'quote',
			),
			'post-formats/repair-formats'          => array( 'post_ids' => array( $post_id ) ),
			'post-formats/get-format-stats'        => array(),
			'post-formats/mf2-markup'              => array( 'post_id' => $post_id ),
			'post-formats/mf2-validate'            => array( 'post_id' => $post_id ),
			'post-formats/posse-prepare'           => array( 'post_id' => $post_id ),
			'post-formats/posse-targets'           => array(),
			'post-formats/webmention-context'      => array( 'format' => 'quote' ),
			'post-formats/suggest-format'          => array( 'content' => self::CONTENT ),
			'post-formats/analyze-content'         => array( 'content' => self::CONTENT ),
			'post-formats/validate-format-content' => array(
				'content' => self::CONTENT,
				'format'  => 'quote',
			),
			'post-formats/get-format-signals'      => array( 'format' => 'quote' ),
		);

		$this->assertArrayHasKey( $name, $inputs, "No fixture input for {$name}." );
		return $inputs[ $name ];
	}

	/**
	 * The live surface in snapshot form.
	 *
	 * @return array<string, array>
	 */
	private function live_surface() {
		$surface = array();
		foreach ( wp_get_abilities( array( 'namespace' => 'post-formats' ) ) as $name => $ability ) {
			$annotations = (array) $ability->get_meta_item( 'annotations', array() );
			$mcp         = (array) $ability->get_meta_item( 'mcp', array() );

			$surface[ $name ] = array(
				'input_schema'  => $ability->get_input_schema(),
				'output_schema' => $ability->get_output_schema(),
				'readonly'      => $annotations['readonly'] ?? null,
				'show_in_rest'  => (bool) $ability->get_meta_item( 'show_in_rest', false ),
				'mcp_public'    => $mcp['public'] ?? null,
				'mcp_type'      => $mcp['type'] ?? null,
			);
		}
		ksort( $surface );
		return $surface;
	}

	/**
	 * Encode the surface exactly as the snapshot file stores it.
	 *
	 * @param array $surface Surface map.
	 * @return string
	 */
	private function encode( $surface ) {
		return wp_json_encode( $surface, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
	}

	/**
	 * Snapshot entries as arrays, for reading fields.
	 *
	 * @param bool $as_objects Decode JSON objects as stdClass so re-encoding
	 *                         keeps {} and [] apart, for byte comparison.
	 * @return array<string, mixed>
	 */
	private function snapshot( $as_objects = false ) {
		$this->assertFileExists( self::SNAPSHOT );
		$decoded = json_decode( file_get_contents( self::SNAPSHOT ), ! $as_objects );
		$this->assertNotNull( $decoded, 'tests/fixtures/ability-surface.json is not valid JSON.' );
		return (array) $decoded;
	}

	private function run_rest( $name, $method, $input ) {
		$request = new WP_REST_Request( $method, '/wp-abilities/v1/abilities/' . $name . '/run' );
		if ( 'GET' === $method ) {
			$request->set_query_params( array( 'input' => $input ) );
		} else {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( array( 'input' => $input ) ) );
		}
		return $this->serve( $request );
	}

	/**
	 * Dispatch a request and pass the result through rest_post_dispatch, as
	 * WP_REST_Server::serve_request() does, so headers and bodies match what
	 * an HTTP client would receive.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	private function serve( $request ) {
		$server = rest_get_server();
		return rest_ensure_response( apply_filters( 'rest_post_dispatch', rest_ensure_response( $server->dispatch( $request ) ), $server, $request ) );
	}

	/**
	 * A fresh post with the fixture content, for runs that may change it.
	 *
	 * @param int    $author Post author.
	 * @param string $status Post status.
	 * @return int
	 */
	private function throwaway_post( $author, $status ) {
		return self::factory()->post->create(
			array(
				'post_status'  => $status,
				'post_author'  => $author,
				'post_content' => self::CONTENT,
			)
		);
	}

	/**
	 * What a write may change on a post: its format, content and meta.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public function post_state( $post_id ) {
		clean_post_cache( $post_id );
		return array( get_post_format( $post_id ), get_post_field( 'post_content', $post_id ), get_post_meta( $post_id ) );
	}

	/**
	 * A WP_Error flattened per code, so every code's messages and data are
	 * scanned; get_error_data() alone returns only the first code's data.
	 *
	 * @param mixed $result Ability result.
	 * @return mixed
	 */
	private function as_data( $result ) {
		if ( ! is_wp_error( $result ) ) {
			return $result;
		}
		$flat = array();
		foreach ( $result->get_error_codes() as $code ) {
			$flat[] = array( $code, $result->get_error_messages( $code ), $result->get_all_error_data( $code ) );
		}
		return $flat;
	}

	/**
	 * Secrets as WordPress stores them after the run: each user's session
	 * verifiers (WP_User_Meta_Session_Tokens keys sessions by the token's
	 * SHA-256), application password hashes, and every repair undo token,
	 * including any the repair tool generated during the run.
	 *
	 * @return array<string, string> Label => stored value.
	 */
	private function stored_secrets() {
		global $wpdb;
		$stored = array();
		foreach ( array_slice( self::ROLES, 1 ) as $role ) {
			$sessions = get_user_meta( $this->users[ $role ], 'session_tokens', true );
			foreach ( array_keys( is_array( $sessions ) ? $sessions : array() ) as $i => $verifier ) {
				$stored[ "stored session verifier ({$role} #{$i})" ] = (string) $verifier;
			}
			foreach ( WP_Application_Passwords::get_user_application_passwords( $this->users[ $role ] ) as $i => $app ) {
				$stored[ "stored application password hash ({$role} #{$i})" ] = (string) $app['password'];
			}
		}
		$records = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", '_pfbt_format_repair_undo' ) );
		foreach ( $records as $record ) {
			$undo = maybe_unserialize( $record->meta_value );
			if ( is_array( $undo ) && ! empty( $undo['token'] ) ) {
				$stored[ "stored repair undo token (post {$record->post_id})" ] = (string) $undo['token'];
			}
		}
		$this->assertNotEmpty( $stored, 'No stored secrets to scan for.' );
		return $stored;
	}

	private function rest_method( $name ) {
		$annotations = (array) wp_get_ability( $name )->get_meta_item( 'annotations', array() );
		return true === ( $annotations['readonly'] ?? null ) ? 'GET' : 'POST';
	}

	private function allows( $role, $name ) {
		return self::PERMISSIONS[ $name ][ array_search( $role, self::ROLES, true ) ];
	}

	public function test_snapshot_names_match_registry() {
		if ( getenv( 'PFBT_UPDATE_ABILITY_SNAPSHOT' ) ) {
			file_put_contents( self::SNAPSHOT, $this->encode( $this->live_surface() ) );
		}

		$live     = array_keys( $this->live_surface() );
		$expected = array_keys( $this->snapshot() );

		$this->assertSame( array(), array_values( array_diff( $live, $expected ) ), 'Abilities registered but missing from the snapshot.' );
		$this->assertSame( array(), array_values( array_diff( $expected, $live ) ), 'Abilities in the snapshot but no longer registered.' );
		$permissions = array_keys( self::PERMISSIONS );
		sort( $permissions );
		$this->assertSame( $expected, $permissions, 'PERMISSIONS must list exactly the abilities in the snapshot.' );
	}

	public function test_surface_matches_snapshot_byte_for_byte() {
		$live     = $this->live_surface();
		$snapshot = $this->snapshot( true );

		foreach ( $snapshot as $name => $entry ) {
			$this->assertArrayHasKey( $name, $live, "{$name} is in the snapshot but not registered." );
			$this->assertSame(
				wp_json_encode( $entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
				wp_json_encode( $live[ $name ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
				"{$name} drifted from tests/fixtures/ability-surface.json."
			);
		}

		// Catches what a decoded comparison can't, such as {} turning into [].
		$this->assertSame( file_get_contents( self::SNAPSHOT ), $this->encode( $live ), 'The snapshot file is not the exact encoding of the live surface.' );
	}

	public function test_rest_listing_serves_the_snapshot_schemas() {
		wp_set_current_user( $this->users['administrator'] );
		// The byte-for-byte test pins live to the snapshot; this one pins REST to live.
		$surface = $this->live_surface();

		foreach ( $surface as $name => $entry ) {
			$response = rest_do_request( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/' . $name ) );

			if ( ! $entry['show_in_rest'] ) {
				$this->assertSame( 404, $response->get_status(), "{$name} is hidden from REST but GET returned {$response->get_status()}." );
				continue;
			}

			$this->assertSame( 200, $response->get_status(), "GET {$name} failed." );
			$data = $response->get_data();
			foreach ( array( 'input_schema', 'output_schema' ) as $key ) {
				$this->assertSame(
					wp_json_encode( $this->for_client( $entry[ $key ] ) ),
					wp_json_encode( $data[ $key ] ),
					"REST {$key} for {$name} differs from the snapshot."
				);
			}
			$this->assertSame( $entry['readonly'], $data['meta']['annotations']['readonly'] ?? null, "REST readonly annotation for {$name} differs." );
		}
	}

	/**
	 * What core's REST listing does to a stored schema before serving it.
	 *
	 * WordPress 7.2 passes schemas through wp_prepare_json_schema_for_client(),
	 * which rewrites draft-04 keywords such as an empty properties list. Older
	 * versions serve the stored schema unchanged.
	 *
	 * @param array $schema Stored schema.
	 * @return array
	 */
	private function for_client( $schema ) {
		return function_exists( 'wp_prepare_json_schema_for_client' ) ? wp_prepare_json_schema_for_client( $schema ) : $schema;
	}

	public function test_mcp_public_read_list_is_pinned() {
		$this->assertSame( self::MCP_PUBLIC_READS, PFBT_Abilities_Manager::MCP_PUBLIC_ABILITIES, 'MCP_PUBLIC_ABILITIES changed: every name on it is exposed to MCP as a read.' );
		$this->assertSame( array(), array_values( array_intersect( self::WRITES, PFBT_Abilities_Manager::MCP_PUBLIC_ABILITIES ) ), 'A write is on the MCP-public read list.' );

		foreach ( $this->snapshot() as $name => $entry ) {
			if ( in_array( $name, self::WRITES, true ) ) {
				$this->assertNotTrue( $entry['mcp_public'], "Write {$name} is MCP-public." );
				$this->assertNotTrue( $entry['readonly'], "Write {$name} is annotated readonly." );
				continue;
			}
			if ( true === $entry['mcp_public'] ) {
				$this->assertTrue(
					true === $entry['readonly'] || in_array( $name, self::MCP_PUBLIC_READS, true ),
					"{$name} is MCP-public without a readonly annotation or a place on the read list."
				);
			}
		}

		$stats = $this->snapshot()['post-formats/get-format-stats'];
		$this->assertTrue( $stats['mcp_public'], 'get-format-stats should be MCP-public.' );
		$this->assertSame( 'resource', $stats['mcp_type'], 'get-format-stats should be an MCP resource.' );
	}

	public function test_php_permission_matrix() {
		foreach ( self::PERMISSIONS as $name => $row ) {
			$ability = wp_get_ability( $name );
			$this->assertInstanceOf( WP_Ability::class, $ability, "{$name} is not registered." );

			foreach ( $this->posts as $status => $post_id ) {
				$input = $this->input( $name, $post_id );
				$this->assertTrue( $ability->validate_input( $input ), "Fixture input for {$name} is not schema-valid." );

				foreach ( self::ROLES as $role ) {
					wp_set_current_user( $this->users[ $role ] );
					$this->assertSame(
						$this->allows( $role, $name ),
						true === $ability->check_permissions( $input ),
						"PHP check_permissions for {$name} as {$role} on the {$status} post."
					);
				}
			}
		}
	}

	public function test_rest_permission_matrix() {
		$snapshot = $this->snapshot();

		foreach ( self::PERMISSIONS as $name => $row ) {
			foreach ( $this->posts as $status => $post_id ) {
				$input = $this->input( $name, $post_id );

				foreach ( self::ROLES as $role ) {
					$allowed = $this->allows( $role, $name );
					$where   = "REST run of {$name} as {$role} on the {$status} post";

					// Allowed writes are never sent, so nothing mutates.
					if ( $allowed && in_array( $name, self::WRITES, true ) ) {
						continue;
					}

					wp_set_current_user( $this->users[ $role ] );
					$response = $this->run_rest( $name, $this->rest_method( $name ), $input );
					$code     = $response->as_error() ? $response->as_error()->get_error_code() : null;

					if ( ! $snapshot[ $name ]['show_in_rest'] ) {
						$this->assertSame( 404, $response->get_status(), "{$where}: hidden from REST, expected 404." );
						$this->assertSame( 'rest_ability_not_found', $code, $where );
						continue;
					}

					if ( $allowed ) {
						$this->assertNotSame( 'rest_ability_cannot_execute', $code, "{$where}: expected the permission check to pass." );
						$this->assertNotContains( $response->get_status(), array( 400, 404, 405 ), "{$where}: request was rejected before the permission check." );
						continue;
					}

					$this->assertSame( 'anonymous' === $role ? 401 : 403, $response->get_status(), "{$where}: expected a denial." );
					$this->assertSame( 'rest_ability_cannot_execute', $code, $where );
				}
			}
		}
	}

	public function test_object_scoped_cells_match_intent() {
		$owners   = array(
			'own'  => $this->users['author'],
			'peer' => self::factory()->user->create( array( 'role' => 'author' ) ),
		);
		$failures = array();

		foreach ( self::OBJECT_CELLS as $name => $cells ) {
			$ability = wp_get_ability( $name );
			$write   = in_array( $name, self::WRITES, true );
			foreach ( $cells as $target => $expected ) {
				list( $owner, $status ) = explode( ' ', $target );
				foreach ( self::ROLES as $i => $role ) {
					list( $want, $want_status ) = explode( '/', $expected[ $i ] );
					wp_set_current_user( $this->users[ $role ] );

					// Each channel gets its own post, so a write on one can't hide the other.
					$php_post  = $this->throwaway_post( $owners[ $owner ], $status );
					$rest_post = $this->throwaway_post( $owners[ $owner ], $status );
					$before    = array_map( array( $this, 'post_state' ), array( $php_post, $rest_post ) );

					$result = $ability->execute( $this->input( $name, $php_post ) );
					$php      = is_wp_error( $result ) ? $result->get_error_code() : 'ok';

					$response  = $this->run_rest( $name, $this->rest_method( $name ), $this->input( $name, $rest_post ) );
					$rest      = $response->as_error() ? $response->as_error()->get_error_code() : 'ok';

					$want_php  = 'deny' === $want ? 'ability_invalid_permissions' : $want;
					$want_rest = 'deny' === $want ? 'rest_ability_cannot_execute' : $want;
					if ( $php !== $want_php || $rest !== $want_rest || (int) $want_status !== $response->get_status() ) {
						$failures[] = sprintf( '%s on %s post as %s: expected %s, got %s/%d (REST %s)', $name, $target, $role, $expected[ $i ], $php, $response->get_status(), $rest );
					}

					if ( $write && 'ok' !== $want && array_map( array( $this, 'post_state' ), array( $php_post, $rest_post ) ) !== $before ) {
						$failures[] = "{$name} on {$target} post as {$role} was refused but changed the post.";
					}
				}
			}
		}

		$this->assertSame( array(), $failures );
	}

	public function test_no_seeded_secret_reaches_any_ability_output() {
		$canaries = array();
		$mint     = static function ( $label ) use ( &$canaries ) {
			$canaries[ $label ] = 'cnry' . bin2hex( random_bytes( 12 ) );
			return $canaries[ $label ];
		};

		$seed_undo = static function ( $post_id, $label ) use ( $mint ) {
			update_post_meta(
				$post_id,
				'_pfbt_format_repair_undo',
				array(
					'previous' => 'standard',
					'applied'  => 'quote',
					'token'    => $mint( $label ),
				)
			);
		};

		// The one secret this plugin stores: the repair tool's undo token.
		foreach ( $this->posts as $status => $post_id ) {
			$seed_undo( $post_id, "repair undo token ({$status} post)" );
		}

		// Application Passwords and session tokens for every real user.
		foreach ( array_slice( self::ROLES, 1 ) as $role ) {
			$app = WP_Application_Passwords::create_new_application_password( $this->users[ $role ], array( 'name' => 'p45 canary' ) );
			$this->assertNotWPError( $app );
			$canaries[ "application password ({$role})" ]      = $app[0];
			$canaries[ "application password hash ({$role})" ] = $app[1]['password'];
			$canaries[ "session token ({$role})" ]             = WP_Session_Tokens::get_instance( $this->users[ $role ] )->create( time() + HOUR_IN_SECONDS );
		}

		// Any secret-looking option or user meta read during the run gets a canary.
		$secret_option = '/(token|secret|api_?key|_key$|pass(word)?$|credential|webhook)/i';
		add_filter(
			'pre_option',
			static function ( $pre, $option ) use ( $secret_option, $mint, &$canaries ) {
				if ( false !== $pre || ! preg_match( $secret_option, $option ) ) {
					return $pre;
				}
				return $canaries[ "option {$option}" ] ?? $mint( "option {$option}" );
			},
			10,
			2
		);
		add_filter(
			'get_user_metadata',
			static function ( $value, $user_id, $key, $single ) use ( $mint, &$canaries ) {
				if ( ! is_string( $key ) || ! preg_match( '/(token|secret|api_?key|password|credential)/i', $key ) || 'session_tokens' === $key || '_application_passwords' === $key ) {
					return $value;
				}
				$canary = $canaries[ "user meta {$key}" ] ?? $mint( "user meta {$key}" );
				return $single ? $canary : array( $canary );
			},
			10,
			4
		);

		$haystack = array( 'surface' => $this->encode( $this->live_surface() ) );
		foreach ( wp_get_abilities( array( 'namespace' => 'post-formats' ) ) as $name => $ability ) {
			$haystack[ "{$name} definition" ] = wp_json_encode( array( $ability->get_label(), $ability->get_description(), $ability->get_meta() ) );
		}

		// Every ability as every role on both channels, denied runs included.
		// Writes target a throwaway post that carries its own undo token.
		$target    = function ( $name, $status ) use ( $seed_undo ) {
			if ( ! in_array( $name, self::WRITES, true ) ) {
				return $this->posts[ $status ];
			}
			$post_id = $this->throwaway_post( $this->users['author'], $status );
			$seed_undo( $post_id, "repair undo token (throwaway {$status} post {$post_id})" );
			return $post_id;
		};
		$succeeded = array();
		foreach ( self::ROLES as $role ) {
			wp_set_current_user( $this->users[ $role ] );
			$list                                = $this->serve( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' ) );
			$haystack[ "REST abilities list as {$role}" ] = wp_json_encode( array( $list->get_status(), $list->get_headers(), $list->get_data() ) );
			foreach ( array_keys( self::PERMISSIONS ) as $name ) {
				$ability = wp_get_ability( $name );
				foreach ( array_keys( $this->posts ) as $status ) {
					$result = $ability->execute( $this->input( $name, $target( $name, $status ) ) );
					$haystack[ "{$name} PHP on {$status} post as {$role}" ] = wp_json_encode( $this->as_data( $result ) );
					if ( ! is_wp_error( $result ) ) {
						$succeeded[ "{$name} PHP" ] = true;
					}

					$response = $this->run_rest( $name, $this->rest_method( $name ), $this->input( $name, $target( $name, $status ) ) );
					$haystack[ "{$name} REST on {$status} post as {$role}" ] = wp_json_encode( array( $response->get_status(), $response->get_headers(), $response->get_data() ) );
					if ( 200 === $response->get_status() ) {
						$succeeded[ "{$name} REST" ] = true;
					}
				}
			}
		}

		$missing = array();
		foreach ( array_keys( self::PERMISSIONS ) as $name ) {
			foreach ( array( 'PHP', 'REST' ) as $channel ) {
				if ( empty( $succeeded[ "{$name} {$channel}" ] ) && ( 'PHP' === $channel || wp_get_ability( $name )->get_meta_item( 'show_in_rest' ) ) ) {
					$missing[] = "{$name} {$channel}";
				}
			}
		}
		$this->assertSame( array(), $missing, 'These abilities never answered with a success, so the scan saw only their errors.' );
		// One surface, one definition per ability, one list per role, then both
		// channels for each ability, post and role.
		$this->assertSame( 1 + count( self::PERMISSIONS ) * ( 1 + 4 * count( self::ROLES ) ) + count( self::ROLES ), count( $haystack ) );

		// Read the canary set only now: the run mints canaries and undo tokens.
		$canaries += $this->stored_secrets();
		// 2 undo tokens + 4 users x (app password, its hash, session token).
		$this->assertGreaterThanOrEqual( 14, count( $canaries ), 'Fewer canaries were seeded than expected.' );
		$hits = array();
		foreach ( $haystack as $where => $text ) {
			foreach ( $canaries as $label => $value ) {
				if ( false !== strpos( (string) $text, $value ) ) {
					$hits[] = "'{$label}' in {$where}";
				}
			}
		}
		// Labels only, so a failure never prints a secret's value.
		$this->assertSame( array(), $hits, 'Seeded secrets appeared in an ability result, REST response, schema or description.' );
	}
}
