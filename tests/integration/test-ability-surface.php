<?php
/**
 * Pins the whole post-formats/* ability surface: schemas, exposure, who may
 * call each ability on each channel, and that no stored secret leaks out.
 *
 * The snapshot in tests/fixtures/ability-surface.json is the contract. When a
 * schema or exposure change is intended, regenerate it with
 * PFBT_UPDATE_ABILITY_SNAPSHOT=1 and commit the diff, so review sees it.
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
	 * a specific post live in each execute callback, not here.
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
		return rest_do_request( $request );
	}

	private function rest_method( $name ) {
		$annotations = (array) wp_get_ability( $name )->get_meta_item( 'annotations', array() );
		return true === ( $annotations['readonly'] ?? null ) ? 'GET' : 'POST';
	}

	private function allows( $role, $name ) {
		return self::PERMISSIONS[ $name ][ array_search( $role, self::ROLES, true ) ];
	}

	/**
	 * Abilities executed in the leak scan: everything that is not a write.
	 *
	 * @return string[]
	 */
	private function reads() {
		return array_values( array_diff( array_keys( self::PERMISSIONS ), self::WRITES ) );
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

	public function test_reads_leak_no_seeded_secret() {
		$canaries = array();
		$mint     = static function ( $label ) use ( &$canaries ) {
			$canaries[ $label ] = 'cnry' . bin2hex( random_bytes( 12 ) );
			return $canaries[ $label ];
		};

		// The one secret this plugin stores: the repair tool's undo token.
		foreach ( $this->posts as $status => $post_id ) {
			update_post_meta(
				$post_id,
				'_pfbt_format_repair_undo',
				array(
					'previous' => 'standard',
					'applied'  => 'quote',
					'token'    => $mint( "repair undo token ({$status} post)" ),
				)
			);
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

		$haystack = array( $this->encode( $this->live_surface() ) );
		foreach ( wp_get_abilities( array( 'namespace' => 'post-formats' ) ) as $name => $ability ) {
			$haystack[] = wp_json_encode( array( $ability->get_label(), $ability->get_description(), $ability->get_meta() ) );
		}

		foreach ( $this->reads() as $name ) {
			$ability = wp_get_ability( $name );
			foreach ( $this->posts as $post_id ) {
				$input = $this->input( $name, $post_id );
				foreach ( self::ROLES as $role ) {
					wp_set_current_user( $this->users[ $role ] );
					$result     = $ability->execute( $input );
					$haystack[] = is_wp_error( $result )
						? wp_json_encode( array( $result->get_error_codes(), $result->get_error_messages(), $result->get_error_data() ) )
						: wp_json_encode( $result );

					if ( $ability->get_meta_item( 'show_in_rest' ) ) {
						$response   = $this->run_rest( $name, $this->rest_method( $name ), $input );
						$haystack[] = wp_json_encode( array( $response->get_status(), $response->get_headers(), $response->get_data() ) );
					}
				}
			}
		}

		wp_set_current_user( $this->users['administrator'] );
		$haystack[] = wp_json_encode( rest_do_request( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' ) )->get_data() );

		$blob = implode( "\n", $haystack );
		// 2 undo tokens + 4 users x (app password, its hash, session token).
		$this->assertGreaterThanOrEqual( 14, count( $canaries ), 'Fewer canaries were seeded than expected.' );
		foreach ( $canaries as $label => $value ) {
			// assertFalse() so a failure names the label and never prints the value.
			$this->assertFalse( false !== strpos( $blob, $value ), "Seeded secret '{$label}' appeared in an ability result, REST response, schema or description." );
		}
	}
}
