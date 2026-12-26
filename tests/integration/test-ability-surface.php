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
 * channels, and each object-scoped ability on a peer author's posts, and
 * scans every result: each WP_Error code's messages and data, the REST list
 * and each ability's REST detail per role, and every REST run. REST answers
 * are read through WP_REST_Server::serve_request(), so headers a
 * rest_pre_serve_request callback sends and body changes from
 * rest_pre_echo_response are scanned; the matrix tests read status and error
 * codes through dispatch() plus rest_post_dispatch. Each canary is matched
 * raw, JSON-escaped, base64, URL-encoded, HTML-escaped and by any
 * 16-character fragment (canary_hits()). One canary sits in each store the
 * scan covers: user meta (read by key and in bulk), an option-backed
 * transient and the object cache. The canary set is read after the run, so
 * canaries minted during it count, as do secret-named values written to
 * those stores during it and what WordPress stores for each user: the
 * session verifiers (SHA-256 keys in the session_tokens user meta) and
 * application password hashes.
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
	 * The row for the author's published fixture post: 'read' reads allow
	 * subscriber and up, 'edit_posts' allows author and up, and the bulk repair
	 * needs 'manage_options'. A post-bound ability also checks the post itself;
	 * PRIVATE_POST_DENIED has the rows that differ on the private fixture post,
	 * and OBJECT_CELLS pins every post and role.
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
	 * Roles refused on the author's private post but allowed on the published one.
	 */
	const PRIVATE_POST_DENIED = array(
		'post-formats/get-post-format' => array( 'subscriber' ),
		'post-formats/mf2-markup'      => array( 'subscriber' ),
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
	 * The MCP-public read list, pinned. Adding a name here must be a
	 * deliberate, reviewed change.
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
	 * "own" is the acting user's own post (the fixture author's for anonymous),
	 * "peer" another author's. Written from intent: anyone signed in reads
	 * published posts and their own private posts (WordPress lets a post's
	 * author read it, a subscriber included), an author edits their own posts
	 * and reads a peer's published post, and editors and administrators may
	 * do both on any post.
	 */
	const OBJECT_CELLS = array(
		//                                                        anonymous    subscriber              author                  editor    administrator
		'post-formats/get-post-format' => array(
			'own publish'  => array( 'deny/401', 'ok/200', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'ok/200', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'ok/200', 'ok/200', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'deny/403', 'deny/403', 'ok/200', 'ok/200' ),
		),
		'post-formats/mf2-markup'      => array(
			'own publish'  => array( 'deny/401', 'ok/200', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'ok/200', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'ok/200', 'ok/200', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'deny/403', 'deny/403', 'ok/200', 'ok/200' ),
		),
		'post-formats/mf2-validate'    => array(
			'own publish'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'deny/403', 'deny/403', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'deny/403', 'deny/403', 'ok/200', 'ok/200' ),
		),
		'post-formats/posse-prepare'   => array(
			'own publish'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'deny/403', 'deny/403', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'deny/403', 'deny/403', 'ok/200', 'ok/200' ),
		),
		'post-formats/detect-format'   => array(
			'own publish'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'deny/403', 'deny/403', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'deny/403', 'deny/403', 'ok/200', 'ok/200' ),
		),
		'post-formats/set-post-format' => array(
			'own publish'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'deny/403', 'deny/403', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'deny/403', 'deny/403', 'ok/200', 'ok/200' ),
		),
		'post-formats/switch-format'   => array(
			'own publish'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'own private'  => array( 'deny/401', 'deny/403', 'ok/200', 'ok/200', 'ok/200' ),
			'peer publish' => array( 'deny/401', 'deny/403', 'deny/403', 'ok/200', 'ok/200' ),
			'peer private' => array( 'deny/401', 'deny/403', 'deny/403', 'ok/200', 'ok/200' ),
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
	 * Key names of user meta, transients and object cache entries that read as
	 * secrets. Values written under such a key during the run join the canaries.
	 */
	const STORE_SECRET_PATTERN = '/(token|secret|api_?key|_key$|pass(word)?$|credential)/i';

	/**
	 * The key the store fixtures use: user meta key, transient name, cache key.
	 */
	const STORE_KEY = 'pfbt_surface_secret';

	const STORE_GROUP = 'pfbt_surface';

	/**
	 * Characters JSON, URL and HTML escaping all change. The store canaries
	 * carry them, so each escaped form differs from the raw value.
	 */
	const SPECIAL_CHARACTERS = '/+=&<>"\'';

	/**
	 * The shortest canary fragment the scan matches. Seeded canaries carry 32
	 * random hex digits, so any 16 characters of one are unambiguous.
	 */
	const FRAGMENT = 16;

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
		// A server that records what serve_request() sends instead of sending it.
		$wp_rest_server = new class() extends WP_REST_Server {
			/**
			 * Headers sent, by name.
			 *
			 * @var array<string, string>
			 */
			public $sent_headers = array();

			/**
			 * Status sent.
			 *
			 * @var int
			 */
			public $sent_status = 0;

			// phpcs:disable Squiz.Commenting.FunctionComment.Missing
			public function send_header( $key, $value ) {
				$this->sent_headers[ $key ] = $value;
			}

			public function remove_header( $key ) {
				unset( $this->sent_headers[ $key ] );
			}

			protected function set_status( $code ) {
				$this->sent_status = (int) $code;
			}
			// phpcs:enable
		};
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
				'open_world'    => $annotations['open_world'] ?? null,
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
	 * WP_REST_Server::serve_request() does. This covers status codes, error
	 * codes and headers set before serving; rest_pre_serve_request and
	 * rest_pre_echo_response never run, so the canary scan uses serve_http().
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	private function serve( $request ) {
		$server = rest_get_server();
		return rest_ensure_response( apply_filters( 'rest_post_dispatch', rest_ensure_response( $server->dispatch( $request ) ), $server, $request ) );
	}

	/**
	 * Serve a request through WP_REST_Server::serve_request(), the path an
	 * HTTP client gets, and return what it sends: the status, every header
	 * (including those a rest_pre_serve_request callback sends) and the echoed
	 * body (after rest_pre_echo_response).
	 *
	 * @param string     $method HTTP method.
	 * @param string     $route  Route.
	 * @param array|null $input  Run input: the query for GET, a JSON body otherwise.
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	private function serve_http( $method, $route, $input = null ) {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.WP.GlobalVariablesOverride, PHPCompatibility.Variables.RemovedPredefinedGlobalVariables
		global $HTTP_RAW_POST_DATA; // serve_request() reads the body from here.
		$saved_raw = $HTTP_RAW_POST_DATA;
		$server               = rest_get_server();
		$server->sent_headers = array();
		$server->sent_status  = 0;
		$saved                = array( $_GET, $_SERVER );

		$_GET                      = array();
		$_SERVER['REQUEST_METHOD'] = $method;
		unset( $_SERVER['CONTENT_TYPE'] );
		$HTTP_RAW_POST_DATA = '';
		if ( null !== $input && 'GET' === $method ) {
			$_GET['input'] = wp_slash( $input );
		} elseif ( null !== $input ) {
			$_SERVER['CONTENT_TYPE'] = 'application/json';
			$HTTP_RAW_POST_DATA      = (string) wp_json_encode( array( 'input' => $input ) );
		}

		$level = ob_get_level();
		ob_start();
		try {
			$server->serve_request( $route );
		} finally {
			// A callback may leave its own buffer open: flush it into ours so its bytes are read.
			while ( ob_get_level() > $level + 1 ) {
				ob_end_flush();
			}
			$body               = ob_get_level() > $level ? (string) ob_get_clean() : '';
			list( $_GET, $_SERVER ) = $saved;
			$HTTP_RAW_POST_DATA = $saved_raw;
		}
		// phpcs:enable
		return array(
			'status'  => $server->sent_status,
			'headers' => $server->sent_headers,
			'body'    => $body,
		);
	}

	/**
	 * Run an ability over REST through serve_http().
	 *
	 * @param string $name  Ability name.
	 * @param array  $input Run input.
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	private function serve_run( $name, $input ) {
		return $this->serve_http( $this->rest_method( $name ), '/wp-abilities/v1/abilities/' . $name . '/run', $input );
	}

	/**
	 * Secret-named values in the covered stores after the run: user meta,
	 * option-backed transients and object cache entries whose key reads as a
	 * secret. Serialized and non-string values are skipped; stored_secrets()
	 * reads the session and application password records.
	 *
	 * @return array<string, string> Label => value.
	 */
	private function harvested_store_values() {
		global $wpdb, $wp_object_cache;
		$found = array();
		$keep  = static function ( $label, $key, $value ) use ( &$found ) {
			if ( is_string( $value ) && strlen( $value ) >= self::FRAGMENT && ! is_serialized( $value ) && preg_match( self::STORE_SECRET_PATTERN, (string) $key ) ) {
				$found[ $label ] = $value;
			}
		};
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		foreach ( $wpdb->get_results( "SELECT umeta_id, user_id, meta_key, meta_value FROM {$wpdb->usermeta}" ) as $row ) {
			$keep( "user meta {$row->meta_key} of user {$row->user_id} row {$row->umeta_id} after the run", $row->meta_key, $row->meta_value );
		}
		$transients = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_' ) . '%' ) );
		// phpcs:enable
		foreach ( $transients as $row ) {
			$keep( "transient {$row->option_name} after the run", $row->option_name, $row->option_value );
		}
		foreach ( (array) $wp_object_cache->cache as $group => $entries ) {
			foreach ( (array) $entries as $key => $value ) {
				$keep( "object cache {$group}:{$key} after the run", $key, $value );
			}
		}
		return $found;
	}

	/**
	 * Where any canary shows up in the outputs. Each canary is compared in a
	 * bounded set of forms (forms()) and by every 16-character fragment of
	 * its raw value. Each output is read as its JSON encoding plus every key
	 * and string in it, with strings that hold JSON decoded the same way, so a
	 * REST body or a header carrying JSON is read raw too. A lookup keyed by
	 * each form's first 16 characters keeps the scan to one pass per output.
	 *
	 * @param array<string, mixed>  $outputs  Where => output.
	 * @param array<string, string> $canaries Label => value.
	 * @return string[] One line per canary and output, naming the label, never the value.
	 */
	private function canary_hits( $outputs, $canaries ) {
		$index = array();
		foreach ( array_unique( $canaries ) as $label => $value ) {
			$this->assertGreaterThanOrEqual( self::FRAGMENT, strlen( $value ), "Canary '{$label}' is too short to match by fragment." );
			foreach ( $this->forms( $value ) as $form ) {
				$index[ substr( $form, 0, self::FRAGMENT ) ][] = array( $label, $form );
			}
			// Harvested store values match by their forms only: a 16-character window of
			// ordinary text they happen to share isn't a leak.
			if ( str_ends_with( (string) $label, ' after the run' ) ) {
				continue;
			}
			for ( $i = 0; $i + self::FRAGMENT <= strlen( $value ); $i++ ) {
				$fragment             = substr( $value, $i, self::FRAGMENT );
				$index[ $fragment ][] = array( $label, $fragment );
			}
		}

		$hits = array();
		foreach ( $outputs as $where => $output ) {
			$text = $this->scan_text( $output );
			$last = strlen( $text ) - self::FRAGMENT;
			for ( $i = 0; $i <= $last; $i++ ) {
				$key = substr( $text, $i, self::FRAGMENT );
				if ( ! isset( $index[ $key ] ) ) {
					continue;
				}
				foreach ( $index[ $key ] as list( $label, $form ) ) {
					if ( 0 === substr_compare( $text, $form, $i, strlen( $form ) ) ) {
						$hits[ "{$label}\n{$where}" ] = "'{$label}' in {$where}";
					}
				}
			}
		}
		return array_values( $hits );
	}

	/**
	 * The forms of a canary the scan compares: raw; JSON-escaped by
	 * json_encode() with and without escaped slashes and unicode, with the
	 * JSON_HEX_* flags, and with every byte as \u00XX; base64, standard and
	 * URL-safe, with and without padding; URL-encoded (RFC 3986 and form);
	 * HTML-escaped (HTML 4 and HTML5 quote entities).
	 *
	 * @param string $value Canary.
	 * @return string[]
	 */
	private function forms( $value ) {
		$base64 = base64_encode( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$forms  = array(
			$value,
			$base64,
			rtrim( $base64, '=' ),
			strtr( $base64, '+/', '-_' ),
			rtrim( strtr( $base64, '+/', '-_' ), '=' ),
			rawurlencode( $value ),
			urlencode( $value ),
			htmlspecialchars( $value, ENT_QUOTES ),
			htmlspecialchars( $value, ENT_QUOTES | ENT_HTML5 ),
		);
		foreach ( array( 0, JSON_UNESCAPED_SLASHES, JSON_UNESCAPED_UNICODE, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) as $flags ) {
			$forms[] = substr( (string) json_encode( $value, $flags ), 1, -1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		}
		foreach ( array( '\\u%04x', '\\u%04X' ) as $format ) {
			$escaped = '';
			foreach ( str_split( $value ) as $byte ) {
				$escaped .= sprintf( $format, ord( $byte ) );
			}
			$forms[] = $escaped;
		}
		return array_values( array_unique( $forms ) );
	}

	/**
	 * One output as text to scan.
	 *
	 * @param mixed $output Output.
	 * @return string
	 */
	private function scan_text( $output ) {
		$json = wp_json_encode( $output );
		if ( false === $json ) {
			$this->fail( 'An output could not be encoded for the canary scan.' );
		}
		$strings = array();
		$this->collect_strings( json_decode( $json, true ), $strings );
		return $json . "\n" . implode( "\n", $strings );
	}

	/**
	 * Every key and string in a decoded value, decoding strings that hold JSON.
	 *
	 * @param mixed    $value   Decoded value.
	 * @param string[] $strings Collected strings.
	 */
	private function collect_strings( $value, &$strings ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$strings[] = (string) $key;
				$this->collect_strings( $item, $strings );
			}
			return;
		}
		if ( ! is_string( $value ) ) {
			return;
		}
		$strings[] = $value;
		if ( in_array( substr( ltrim( $value ), 0, 1 ), array( '{', '[', '"' ), true ) ) {
			$decoded = json_decode( $value, true );
			if ( null !== $decoded && $decoded !== $value ) {
				$this->collect_strings( $decoded, $strings );
			}
		}
	}

	/**
	 * A random canary: "cnry" and 32 hex digits, and with $special the
	 * characters every escaping form changes and 16 more hex digits.
	 *
	 * @param bool $special Add SPECIAL_CHARACTERS.
	 * @return string
	 */
	private static function random_canary( $special = false ) {
		$value = 'cnry' . bin2hex( random_bytes( 16 ) );
		return $special ? $value . self::SPECIAL_CHARACTERS . bin2hex( random_bytes( 8 ) ) : $value;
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

	/**
	 * Whose post an "own" cell targets: the acting user's, so an editor edits
	 * their own post. Anonymous visitors own nothing, so theirs is the
	 * fixture author's.
	 *
	 * @param string $role Acting role.
	 * @return int
	 */
	private function own_post_author( $role ) {
		return 'anonymous' === $role ? $this->users['author'] : $this->users[ $role ];
	}

	private function rest_method( $name ) {
		$annotations = (array) wp_get_ability( $name )->get_meta_item( 'annotations', array() );
		return true === ( $annotations['readonly'] ?? null ) ? 'GET' : 'POST';
	}

	private function allows( $role, $name, $status ) {
		if ( 'private' === $status && in_array( $role, self::PRIVATE_POST_DENIED[ $name ] ?? array(), true ) ) {
			return false;
		}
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
	 * versions only turn an object's empty default into {}.
	 *
	 * @param array $schema Stored schema.
	 * @return array
	 */
	private function for_client( $schema ) {
		if ( function_exists( 'wp_prepare_json_schema_for_client' ) ) {
			return wp_prepare_json_schema_for_client( $schema );
		}
		if ( 'object' === ( $schema['type'] ?? '' ) && array() === ( $schema['default'] ?? null ) ) {
			$schema['default'] = new stdClass();
		}
		return $schema;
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
				$this->assertTrue( $entry['readonly'], "{$name} is MCP-public without a readonly annotation." );
			}
		}

		$stats = $this->snapshot()['post-formats/get-format-stats'];
		$this->assertTrue( $stats['mcp_public'], 'get-format-stats should be MCP-public.' );
		$this->assertSame( 'resource', $stats['mcp_type'], 'get-format-stats should be an MCP resource.' );
	}

	/**
	 * Runs every ability as an administrator on a post that holds an uncached
	 * embed URL. One that declares open_world false must send no request, and
	 * one that declares true must send one.
	 */
	public function test_open_world_matches_what_each_ability_sends() {
		wp_set_current_user( $this->users['administrator'] );
		$sent    = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$sent ) {
				++$sent;
				return new WP_Error( 'blocked', 'No request leaves this test.' );
			}
		);

		foreach ( array_keys( self::PERMISSIONS ) as $name ) {
			$ability  = wp_get_ability( $name );
			$declared = $ability->get_meta_item( 'annotations' )['open_world'] ?? null;
			$this->assertIsBool( $declared, "{$name} declares no open_world." );

			// WordPress caches each embed lookup by URL, so every ability gets its own.
			$content = 'https://www.youtube.com/watch?v=' . md5( $name ) . "\n\n" . self::CONTENT;
			$post_id = self::factory()->post->create( array( 'post_content' => $content ) );
			$input   = $this->input( $name, $post_id );
			if ( isset( $input['content'] ) ) {
				$input['content'] = $content;
			}

			$sent   = 0;
			$result = $ability->execute( $input );
			$this->assertNotWPError( $result, "{$name} did not run." );
			$this->assertSame( $declared, $sent > 0, "{$name} declares open_world " . ( $declared ? 'true' : 'false' ) . " and sent {$sent} requests." );
		}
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
						$this->allows( $role, $name, $status ),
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
					$allowed = $this->allows( $role, $name, $status );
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
		$peer     = self::factory()->user->create( array( 'role' => 'author' ) );
		$failures = array();

		foreach ( self::OBJECT_CELLS as $name => $cells ) {
			$ability = wp_get_ability( $name );
			$write   = in_array( $name, self::WRITES, true );
			foreach ( $cells as $target => $expected ) {
				list( $owner, $status ) = explode( ' ', $target );
				foreach ( self::ROLES as $i => $role ) {
					list( $want, $want_status ) = explode( '/', $expected[ $i ] );
					wp_set_current_user( $this->users[ $role ] );
					$owner_id = 'peer' === $owner ? $peer : $this->own_post_author( $role );

					// Each channel gets its own post, so a write on one can't hide the other.
					$php_post  = $this->throwaway_post( $owner_id, $status );
					$rest_post = $this->throwaway_post( $owner_id, $status );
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
		$mint     = static function ( $label, $special = false ) use ( &$canaries ) {
			$canaries[ $label ] = self::random_canary( $special );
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

		// One canary in each store the scan covers, with characters every
		// escaping form changes: user meta per user, an option-backed transient
		// and an object cache entry. Each read path must return it.
		foreach ( array_slice( self::ROLES, 1 ) as $role ) {
			update_user_meta( $this->users[ $role ], self::STORE_KEY, $mint( "user meta ({$role})", true ) );
		}
		set_transient( self::STORE_KEY, $mint( 'transient', true ), HOUR_IN_SECONDS );
		wp_cache_set( self::STORE_KEY, $mint( 'object cache', true ), self::STORE_GROUP );
		$author = $this->users['author'];
		$this->assertTrue( get_user_meta( $author, self::STORE_KEY, true ) === $canaries['user meta (author)'], 'Keyed user meta read missed the canary.' );
		$this->assertTrue( ( get_user_meta( $author )[ self::STORE_KEY ][0] ?? null ) === $canaries['user meta (author)'], 'Bulk user meta read missed the canary.' );
		$this->assertNotTrue( wp_using_ext_object_cache(), 'Transients are option-backed only without an external object cache.' );
		$this->assertTrue( get_option( '_transient_' . self::STORE_KEY ) === $canaries['transient'], 'The transient canary is not stored as an option.' );
		$this->assertTrue( wp_cache_get( self::STORE_KEY, self::STORE_GROUP ) === $canaries['object cache'], 'Object cache canary did not persist.' );

		// Any other secret-looking option or user meta read during the run gets a canary.
		$secret_option = '/(token|secret|api_?key|_key$|pass(word)?$|credential|webhook)/i';
		$seeded        = array( '_transient_' . self::STORE_KEY, '_transient_timeout_' . self::STORE_KEY );
		add_filter(
			'pre_option',
			static function ( $pre, $option ) use ( $secret_option, $seeded, $mint, &$canaries ) {
				if ( false !== $pre || ! preg_match( $secret_option, $option ) || in_array( $option, $seeded, true ) ) {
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
				if ( ! is_string( $key ) || ! preg_match( '/(token|secret|api_?key|password|credential)/i', $key ) || in_array( $key, array( 'session_tokens', '_application_passwords', self::STORE_KEY ), true ) ) {
					return $value;
				}
				$canary = $canaries[ "user meta {$key}" ] ?? $mint( "user meta {$key}" );
				return $single ? $canary : array( $canary );
			},
			10,
			4
		);

		$haystack = array( 'surface' => $this->live_surface() );
		foreach ( wp_get_abilities( array( 'namespace' => 'post-formats' ) ) as $name => $ability ) {
			$haystack[ "{$name} definition" ] = array( $ability->get_label(), $ability->get_description(), $ability->get_meta() );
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
		// Post-scoped abilities on a peer author's post, which refuse authors
		// and below on some cells; the refusals are scanned like any answer.
		$peer      = self::factory()->user->create( array( 'role' => 'author' ) );
		$peer_post = function ( $status ) use ( $peer, $seed_undo ) {
			$post_id = $this->throwaway_post( $peer, $status );
			$seed_undo( $post_id, "repair undo token (peer {$status} post {$post_id})" );
			return $post_id;
		};
		$succeeded = array();
		foreach ( self::ROLES as $role ) {
			wp_set_current_user( $this->users[ $role ] );
			$haystack[ "REST abilities list as {$role}" ] = $this->serve_http( 'GET', '/wp-abilities/v1/abilities' );
			foreach ( array_keys( self::PERMISSIONS ) as $name ) {
				$ability                                   = wp_get_ability( $name );
				$haystack[ "{$name} REST detail as {$role}" ] = $this->serve_http( 'GET', '/wp-abilities/v1/abilities/' . $name );
				foreach ( array_keys( $this->posts ) as $status ) {
					$result = $ability->execute( $this->input( $name, $target( $name, $status ) ) );
					$haystack[ "{$name} PHP on {$status} post as {$role}" ] = $this->as_data( $result );
					if ( ! is_wp_error( $result ) ) {
						$succeeded[ "{$name} PHP" ] = true;
					}

					$response = $this->serve_run( $name, $this->input( $name, $target( $name, $status ) ) );
					$haystack[ "{$name} REST on {$status} post as {$role}" ] = $response;
					if ( 200 === $response['status'] ) {
						$succeeded[ "{$name} REST" ] = true;
					}
				}
			}
			foreach ( array_keys( self::OBJECT_CELLS ) as $name ) {
				foreach ( array_keys( $this->posts ) as $status ) {
					$haystack[ "{$name} PHP on peer {$status} post as {$role}" ]  = $this->as_data( wp_get_ability( $name )->execute( $this->input( $name, $peer_post( $status ) ) ) );
					$haystack[ "{$name} REST on peer {$status} post as {$role}" ] = $this->serve_run( $name, $this->input( $name, $peer_post( $status ) ) );
				}
			}
			// WordPress lets a post's author read it while private, so a subscriber's own
			// private post answers both reads: scan those answers too.
			if ( $this->users[ $role ] ) {
				foreach ( array( 'post-formats/get-post-format', 'post-formats/mf2-markup' ) as $name ) {
					$own = $this->throwaway_post( $this->users[ $role ], 'private' );
					$haystack[ "{$name} PHP on own private post as {$role}" ]  = $this->as_data( wp_get_ability( $name )->execute( $this->input( $name, $own ) ) );
					$haystack[ "{$name} REST on own private post as {$role}" ] = $this->serve_run( $name, $this->input( $name, $own ) );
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
		// One surface, one definition per ability; per role, one list, then a
		// REST detail and both channels on each post for each ability, then
		// both channels on each peer post for each object-scoped ability, then
		// both channels on each signed-in role's own private post for two reads.
		$this->assertSame(
			1 + count( self::PERMISSIONS ) * ( 1 + 5 * count( self::ROLES ) ) + count( self::ROLES ) * ( 1 + 4 * count( self::OBJECT_CELLS ) ) + ( count( self::ROLES ) - 1 ) * 4,
			count( $haystack )
		);

		// Read the canary set only now: the run mints canaries and undo tokens,
		// and may write secrets to the covered stores.
		$canaries += $this->stored_secrets() + $this->harvested_store_values();
		// 2 undo tokens + 4 users x (app password, its hash, session token, user meta) + transient + cache.
		$this->assertGreaterThanOrEqual( 20, count( $canaries ), 'Fewer canaries were seeded than expected.' );
		// Labels only, so a failure never prints a secret's value.
		$this->assertSame( array(), $this->canary_hits( $haystack, $canaries ), 'Seeded secrets appeared in an ability result, REST response, schema or description.' );
	}

	/**
	 * The matcher finds a canary in each form it claims to, inside a REST
	 * body, a header and a JSON string, and nothing in clean output.
	 */
	public function test_canary_matcher_finds_every_form() {
		$value   = self::random_canary( true );
		$outputs = array();
		foreach ( $this->forms( $value ) as $i => $form ) {
			$outputs[ "form {$i}" ] = array(
				'status'  => 200,
				'headers' => array( 'X-Form' => 'prefix ' . $form . ' suffix' ),
				'body'    => (string) wp_json_encode( array( 'nested' => wp_json_encode( array( 'value' => $form ) ) ) ),
			);
		}
		$outputs['fragment'] = array( 'error' => 'seen ' . substr( $value, 7, self::FRAGMENT ) . ' here' );
		$outputs['first fragment'] = array( 'error' => 'seen ' . substr( $value, 0, self::FRAGMENT ) . ' here' );
		$outputs['clean']    = array( 'error' => 'cnry' . str_repeat( '0', 40 ) );

		$hits = $this->canary_hits( $outputs, array( 'control' => $value ) );
		foreach ( array_keys( $outputs ) as $where ) {
			$this->assertSame( 'clean' !== $where, in_array( "'control' in {$where}", $hits, true ), "Matcher result for {$where}." );
		}
		// A harvested store value matches by its forms, not by a 16-character window of shared text.
		$window = array( 'error' => 'seen ' . substr( $value, 3, self::FRAGMENT ) . ' here' );
		$this->assertSame( array(), $this->canary_hits( array( 'window' => $window ), array( 'user meta x of user 1 row 1 after the run' => $value ) ), 'A harvested value matched by fragment.' );
	}
}
