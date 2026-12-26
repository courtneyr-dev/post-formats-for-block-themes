<?php
/**
 * Plugin Name:       Chat Log – Display Conversation Transcripts
 * Plugin URI:        https://wordpress.org/plugins/chatlog-block/
 * Description:       Display beautiful, accessible chat transcripts from Slack, Discord, Microsoft Teams, Telegram, WhatsApp, and Signal with threaded conversations and multiple visual styles.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.2
 * Author:            Courtney Robertson
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       post-formats-for-block-themes
 * Domain Path:       /languages
 *
 * @package ChatLog
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define constants with PFBT prefix to avoid conflicts.
if ( ! defined( 'PFBT_CHATLOG_VERSION' ) ) {
	define( 'PFBT_CHATLOG_VERSION', '1.0.0' );
}
if ( ! defined( 'PFBT_CHATLOG_PLUGIN_DIR' ) ) {
	define( 'PFBT_CHATLOG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
/**
 * Version a built Chat Log asset by its content.
 *
 * The block's CSS changes between plugin releases (#102, #103), and a
 * fixed version kept browsers and CDNs on the old file. The first eight
 * hex characters of the file's MD5 change exactly when its bytes do.
 *
 * @since 1.2.0
 *
 * @param string $relative Path under blocks/chatlog/, such as build/style-index.css.
 * @return string Version for wp_register_style().
 */
function pfbt_chatlog_asset_version( $relative ) {
	$file = __DIR__ . '/' . $relative;
	return PFBT_CHATLOG_VERSION . ( is_readable( $file ) ? '.' . substr( (string) md5_file( $file ), 0, 8 ) : '' );
}

if ( ! defined( 'PFBT_CHATLOG_PLUGIN_URL' ) ) {
	define( 'PFBT_CHATLOG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'PFBT_CHATLOG_PLUGIN_FILE' ) ) {
	define( 'PFBT_CHATLOG_PLUGIN_FILE', __FILE__ );
}

/**
 * Load plugin text domain for translations
 *
 * Note: WordPress.org automatically loads translations for plugins,
 * so load_plugin_textdomain() is not needed when hosted on WordPress.org.
 * Kept for reference but not actively used.
 *
 * @since 1.0.0
 * @deprecated WordPress handles translations automatically
 */

/**
 * Register the Chat Log block.
 *
 * Registers all necessary scripts, styles, and the block type itself.
 * This function handles:
 * - Editor JavaScript and dependencies
 * - Script translations
 * - Editor and frontend stylesheets
 * - Block registration with render callback
 *
 * @since 1.0.0
 *
 * @global string PFBT_CHATLOG_VERSION Plugin version constant
 * @global string PFBT_CHATLOG_PLUGIN_URL Plugin URL constant
 * @global string PFBT_CHATLOG_PLUGIN_DIR Plugin directory constant
 *
 * @return void
 */
if ( ! function_exists( 'chatlog_register_block' ) ) {
	/**
	 * Register block scripts, styles, and block type.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	function chatlog_register_block() {
		// Register block script.
		wp_register_script(
			'chatlog-block-editor',
			PFBT_CHATLOG_PLUGIN_URL . 'build/index.js',
			array(
				'wp-blocks',
				'wp-element',
				'wp-block-editor',
				'wp-components',
				'wp-i18n',
				'wp-data',
			),
			PFBT_CHATLOG_VERSION,
			true
		);

		// Set script translations.
		wp_set_script_translations(
			'chatlog-block-editor',
			'post-formats-for-block-themes',
			PFBT_CHATLOG_PLUGIN_DIR . 'languages'
		);

		// Register editor styles.
		wp_register_style(
			'chatlog-block-editor',
			PFBT_CHATLOG_PLUGIN_URL . 'build/index.css',
			array( 'wp-edit-blocks' ),
			pfbt_chatlog_asset_version( 'build/index.css' )
		);

		// Block metadata and the render callback share the content-versioned handle.
		$style_file = 'build/style-index.css';
		$rtl_file   = 'build/style-index-rtl.css';
		$has_rtl    = is_readable( PFBT_CHATLOG_PLUGIN_DIR . $rtl_file );
		wp_register_style(
			'chatlog-block-style',
			PFBT_CHATLOG_PLUGIN_URL . $style_file,
			array(),
			pfbt_chatlog_asset_version( $has_rtl && is_rtl() ? $rtl_file : $style_file )
		);
		if ( $has_rtl ) {
			wp_style_add_data( 'chatlog-block-style', 'rtl', 'replace' );
		}

		// Register the block.
		register_block_type(
			PFBT_CHATLOG_PLUGIN_DIR . 'build/block.json',
			array(
				'render_callback' => 'chatlog_render_callback',
			)
		);
	}
	add_action( 'init', 'chatlog_register_block' );
}

/**
 * Get emoji shortcode map.
 *
 * Returns an associative array mapping emoji shortcodes (e.g., ':smile:')
 * to their corresponding Unicode emoji characters. This map is used by
 * chatlog_replace_emoji() to convert shortcodes in message text.
 *
 * The map includes 100+ commonly used emoji across categories:
 * - Smileys & Emotion
 * - Hand gestures
 * - Hearts
 * - Common symbols
 * - Nature
 * - Food & Drink
 * - Activities
 * - Objects
 * - Symbols
 *
 * @since 1.0.0
 *
 * @return array Associative array of shortcode => emoji pairs.
 *               Example: array( ':smile:' => '😊', ':fire:' => '🔥' )
 *
 * @example
 * $emoji_map = chatlog_get_emoji_map();
 * echo $emoji_map[':thumbsup:']; // Outputs: 👍
 */
if ( ! function_exists( 'chatlog_get_emoji_map' ) ) {
	/**
	 * Return the full emoji shortcode-to-character map.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	function chatlog_get_emoji_map() {
		return array(
			// Smileys & Emotion.
			':smile:'                      => '😊',
			':grinning:'                   => '😀',
			':smiley:'                     => '😃',
			':grin:'                       => '😄',
			':laughing:'                   => '😆',
			':sweat_smile:'                => '😅',
			':joy:'                        => '😂',
			':rofl:'                       => '🤣',
			':relaxed:'                    => '☺️',
			':blush:'                      => '😊',
			':innocent:'                   => '😇',
			':wink:'                       => '😉',
			':heart_eyes:'                 => '😍',
			':kissing_heart:'              => '😘',
			':kissing:'                    => '😗',
			':thinking:'                   => '🤔',
			':neutral_face:'               => '😐',
			':expressionless:'             => '😑',
			':no_mouth:'                   => '😶',
			':smirk:'                      => '😏',
			':unamused:'                   => '😒',
			':grimacing:'                  => '😬',
			':lying_face:'                 => '🤥',
			':relieved:'                   => '😌',
			':pensive:'                    => '😔',
			':sleepy:'                     => '😪',
			':sleeping:'                   => '😴',
			':mask:'                       => '😷',
			':face_with_thermometer:'      => '🤒',
			':face_with_head_bandage:'     => '🤕',
			':dizzy_face:'                 => '😵',
			':sunglasses:'                 => '😎',
			':confused:'                   => '😕',
			':worried:'                    => '😟',
			':frowning:'                   => '🙁',
			':cry:'                        => '😢',
			':sob:'                        => '😭',
			':scream:'                     => '😱',
			':fearful:'                    => '😨',
			':angry:'                      => '😠',
			':rage:'                       => '😡',
			':triumph:'                    => '😤',
			':exploding_head:'             => '🤯',
			':flushed:'                    => '😳',
			':disappointed:'               => '😞',
			':sweat:'                      => '😓',
			':weary:'                      => '😩',
			':tired_face:'                 => '😫',
			':yawning_face:'               => '🥱',
			':partying_face:'              => '🥳',
			':pleading_face:'              => '🥺',

			// Hand gestures.
			':thumbsup:'                   => '👍',
			':thumbs_up:'                  => '👍',
			':+1:'                         => '👍',
			':thumbsdown:'                 => '👎',
			':thumbs_down:'                => '👎',
			':-1:'                         => '👎',
			':clap:'                       => '👏',
			':raised_hands:'               => '🙌',
			':wave:'                       => '👋',
			':ok_hand:'                    => '👌',
			':point_up:'                   => '☝️',
			':point_down:'                 => '👇',
			':point_left:'                 => '👈',
			':point_right:'                => '👉',
			':raised_hand:'                => '✋',
			':pray:'                       => '🙏',
			':handshake:'                  => '🤝',
			':muscle:'                     => '💪',
			':fist:'                       => '✊',
			':v:'                          => '✌️',
			':crossed_fingers:'            => '🤞',
			':metal:'                      => '🤘',
			':call_me_hand:'               => '🤙',

			// Hearts.
			':heart:'                      => '❤️',
			':orange_heart:'               => '🧡',
			':yellow_heart:'               => '💛',
			':green_heart:'                => '💚',
			':blue_heart:'                 => '💙',
			':purple_heart:'               => '💜',
			':black_heart:'                => '🖤',
			':brown_heart:'                => '🤎',
			':white_heart:'                => '🤍',
			':broken_heart:'               => '💔',
			':two_hearts:'                 => '💕',
			':sparkling_heart:'            => '💖',
			':heartpulse:'                 => '💗',
			':heartbeat:'                  => '💓',
			':revolving_hearts:'           => '💞',
			':cupid:'                      => '💘',
			':gift_heart:'                 => '💝',

			// Common symbols.
			':fire:'                       => '🔥',
			':star:'                       => '⭐',
			':star2:'                      => '🌟',
			':sparkles:'                   => '✨',
			':zap:'                        => '⚡',
			':boom:'                       => '💥',
			':dizzy:'                      => '💫',
			':100:'                        => '💯',
			':sos:'                        => '🆘',
			':white_check_mark:'           => '✅',
			':heavy_check_mark:'           => '✔️',
			':x:'                          => '❌',
			':o:'                          => '⭕',
			':wavy_dash:'                  => '〰️',
			':recycle:'                    => '♻️',

			// Nature.
			':sun:'                        => '☀️',
			':cloud:'                      => '☁️',
			':umbrella:'                   => '☂️',
			':snowflake:'                  => '❄️',
			':snowman:'                    => '⛄',
			':rainbow:'                    => '🌈',
			':tree:'                       => '🌳',
			':herb:'                       => '🌿',
			':seedling:'                   => '🌱',
			':rose:'                       => '🌹',
			':tulip:'                      => '🌷',
			':cherry_blossom:'             => '🌸',

			// Food & Drink.
			':coffee:'                     => '☕',
			':tea:'                        => '🍵',
			':beer:'                       => '🍺',
			':beers:'                      => '🍻',
			':wine_glass:'                 => '🍷',
			':pizza:'                      => '🍕',
			':hamburger:'                  => '🍔',
			':cake:'                       => '🍰',
			':birthday:'                   => '🎂',
			':apple:'                      => '🍎',
			':banana:'                     => '🍌',
			':strawberry:'                 => '🍓',
			':watermelon:'                 => '🍉',
			':bread:'                      => '🍞',
			':popcorn:'                    => '🍿',

			// Activities.
			':soccer:'                     => '⚽',
			':basketball:'                 => '🏀',
			':football:'                   => '🏈',
			':baseball:'                   => '⚾',
			':tennis:'                     => '🎾',
			':8ball:'                      => '🎱',
			':trophy:'                     => '🏆',
			':medal:'                      => '🏅',
			':dart:'                       => '🎯',
			':game_die:'                   => '🎲',

			// Objects.
			':phone:'                      => '☎️',
			':calling:'                    => '📲',
			':computer:'                   => '💻',
			':keyboard:'                   => '⌨️',
			':email:'                      => '📧',
			':envelope:'                   => '✉️',
			':pencil:'                     => '📝',
			':memo:'                       => '📝',
			':book:'                       => '📖',
			':books:'                      => '📚',
			':newspaper:'                  => '📰',
			':calendar:'                   => '📅',
			':clock:'                      => '🕐',
			':alarm_clock:'                => '⏰',
			':hourglass:'                  => '⌛',
			':watch:'                      => '⌚',
			':lock:'                       => '🔒',
			':unlock:'                     => '🔓',
			':key:'                        => '🔑',
			':mag:'                        => '🔍',
			':bulb:'                       => '💡',
			':camera:'                     => '📷',
			':video_camera:'               => '📹',
			':movie_camera:'               => '🎥',
			':money_with_wings:'           => '💸',
			':dollar:'                     => '💵',
			':chart_with_upwards_trend:'   => '📈',
			':chart_with_downwards_trend:' => '📉',

			// Symbols.
			':warning:'                    => '⚠️',
			':no_entry:'                   => '⛔',
			':stop_sign:'                  => '🛑',
			':question:'                   => '❓',
			':grey_question:'              => '❔',
			':exclamation:'                => '❗',
			':grey_exclamation:'           => '❕',
			':information_source:'         => 'ℹ️',
			':new:'                        => '🆕',
			':up:'                         => '🆙',
			':cool:'                       => '🆒',
			':free:'                       => '🆓',
			':ok:'                         => '🆗',
			':vs:'                         => '🆚',
			':arrow_up:'                   => '⬆️',
			':arrow_down:'                 => '⬇️',
			':arrow_left:'                 => '⬅️',
			':arrow_right:'                => '➡️',
			':arrow_upper_right:'          => '↗️',
			':arrow_lower_right:'          => '↘️',
			':arrow_lower_left:'           => '↙️',
			':arrow_upper_left:'           => '↖️',
		);
	}
}

/**
 * Replace emoji shortcodes with actual emoji.
 *
 * Converts emoji shortcodes (e.g., ':smile:', ':thumbsup:') to their
 * corresponding Unicode emoji characters using the emoji map from
 * chatlog_get_emoji_map(). This function is automatically called during
 * transcript parsing to ensure emoji display correctly.
 *
 * @since 1.0.0
 *
 * @param string $text Text containing emoji shortcodes. May contain multiple
 *                     shortcodes and other content.
 *
 * @return string Text with shortcodes replaced by emoji characters.
 *
 * @example
 * $text = "Great work :thumbsup: :fire:";
 * echo chatlog_replace_emoji( $text );
 * // Outputs: "Great work 👍 🔥"
 *
 * @see chatlog_get_emoji_map() For the complete emoji mapping.
 */
if ( ! function_exists( 'chatlog_replace_emoji' ) ) {
	/**
	 * Replace emoji shortcodes in text with Unicode emoji.
	 *
	 * @since 1.0.0
	 * @param string $text Input text.
	 * @return string Text with shortcodes replaced.
	 */
	function chatlog_replace_emoji( $text ) {
		$emoji_map = chatlog_get_emoji_map();

		// Replace all shortcodes with their emoji equivalents.
		foreach ( $emoji_map as $shortcode => $emoji ) {
			$text = str_replace( $shortcode, $emoji, $text );
		}

		return $text;
	}
}

/**
 * Parse chat transcript.
 *
 * Parses raw chat transcript text into a structured array of messages.
 * Supports multiple platform formats including Slack, Discord, WhatsApp,
 * Microsoft Teams, Telegram, and Signal. Can auto-detect the platform
 * or use a specified source.
 *
 * The parser handles:
 * - Multi-line messages
 * - Threaded conversations
 * - Emoji shortcode conversion
 * - Various timestamp formats
 * - Platform-specific formatting
 *
 * @since 1.0.0
 *
 * @param string $raw_transcript Raw transcript text from any supported platform.
 *                               Can contain multiple messages with timestamps and usernames.
 * @param string $source         Optional. Platform identifier for parsing. Accepts:
 *                               'auto' (default), 'slack', 'discord', 'teams',
 *                               'telegram', 'whatsapp', 'signal'.
 *
 * @return array|WP_Error Array of parsed message objects on success, WP_Error on failure.
 *                        Each message object contains:
 *                        - string 'speaker'    Username/display name
 *                        - string 'timestamp'  Message timestamp
 *                        - string 'body'       Message content (with emoji converted)
 *                        - string 'type'       Message type ('message', 'system', etc.)
 *                        - bool   'is_thread'  Optional. Whether message is in a thread
 *
 * @example
 * // Parse Slack-format transcript
 * $transcript = "Alice  10:30 AM\nHello!\nBob  10:31 AM\nHi there!";
 * $messages = chatlog_parse_transcript( $transcript, 'slack' );
 *
 * if ( ! is_wp_error( $messages ) ) {
 *     foreach ( $messages as $message ) {
 *         echo $message['speaker'] . ': ' . $message['body'];
 *     }
 * }
 *
 * @example
 * // Auto-detect platform
 * $messages = chatlog_parse_transcript( $transcript, 'auto' );
 *
 * @see chatlog_replace_emoji() For emoji shortcode conversion.
 */
if ( ! function_exists( 'chatlog_parse_transcript' ) ) {
	/**
	 * Parse raw transcript text into an array of message objects.
	 *
	 * @since 1.0.0
	 * @param string $raw_transcript Raw transcript text.
	 * @param string $source         Platform identifier or 'auto'.
	 * @return array|WP_Error
	 */
	function chatlog_parse_transcript( $raw_transcript, $source = 'auto' ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		if ( empty( $raw_transcript ) ) {
			return new WP_Error( 'empty_transcript', __( 'No transcript provided', 'post-formats-for-block-themes' ) );
		}

		$messages        = array();
		$current_message = null;
		$last_username   = null;
		// The layout of the first message, when it's one that version 1.2.0 couldn't read.
		$layout = '';
		// Where the current message comes from, unless it's a chat app: 'captions', or 'named' for WhatsApp and Descript.
		// Those have no reactions or date lines, so every line is text.
		$plain = '';

		// Drop closing caption tags. Teams puts a zero-width space, and sometimes no line break, before "[9:30 AM] Name".
		$text = str_ireplace( array( "\u{FEFF}", "\r\n", '</v>', "\u{200B}[" ), array( '', "\n", '', "\n[" ), $raw_transcript );

		// Discord puts a narrow no-break space (U+202F) before AM and PM.
		$text = preg_replace( '~(?<=\d)\xE2\x80\xAF(?=[AP]M\b)~', ' ', $text ) ?? $text;

		// Discord can put the name, a label such as BOT, and "— Today at 9:30 AM" on separate lines. Join them.
		// The space Discord puts before the dash tells it from a line of text such as "— 6:00 PM".
		$discord_time = '(?:(?:Today|Yesterday) at )?((?:\d{2}/\d{2}/\d{4} )?\d{1,2}:\d{2}(?: [AP]M)?)';
		$text         = preg_replace( '~^(.+)\R(?:(?:APP|BOT|OP)\R)?[ \t]+— (?=' . $discord_time . '\s*$)~m', '$1 — ', $text ) ?? $text;

		// Slack can put an APP label or a status emoji on a line between the name and the time. Drop that line.
		$clock = '(?:Yesterday|Today|Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday)?\s*(?:at\s+)?(\d{1,2}:\d{2}\s*(?:AM|PM)?)';
		$text  = preg_replace( '~^(?!.*\d:\d{2})(.+)\n[ \t]*(?:APP|:\w+(?:-\w+)*:)[ \t]*\n(?=[ \t]*(?i:' . $clock . ')[ \t]*$)~m', "$1\n", $text ) ?? $text;

		// The time above a caption, such as "00:00:01.000 --> 00:00:05.000". The hours can be missing, settings can follow, and some files write "0:0:5.32".
		$cue_time = '((?:\d+:)?\d{1,2}:\d{1,2}[.,]\d{1,3})\s*-->\s*(?:\d+:)?\d{1,2}:\d{1,2}[.,]\d{1,3}(?:\s.*)?';
		// Caption files can hold notes and styles that players don't show, such as "NOTE Confidence: 0.91" from Teams.
		if ( preg_match( '/^\s*WEBVTT\b/', $text ) ) {
			$text = preg_replace( '~(?<=\n\n)(?:NOTE(?!\S).*|(?:STYLE|REGION)[ \t]*)(?:\n(?!' . $cue_time . ')[ \t]*\S.*)*$~m', '', $text ) ?? $text;
		}

		$lines     = array();
		$after_gap = array();
		$gap       = false;
		foreach ( array_map( 'trim', explode( "\n", $text ) ) as $line ) {
			if ( '' !== $line ) {
				$lines[]     = $line;
				$after_gap[] = $gap;
			}
			$gap = '' === $line;
		}

		// A line that holds only a time, such as "9:30 AM" or "Yesterday at 9:30 AM".
		$time_line = '/^' . $clock . '$/i';
		// The same with a Slack status emoji first, such as ":flag-ie:  3:45 AM".
		$emoji_time_line = '/^:\w+(?:-\w+)*:\s+(\d{1,2}:\d{2}\s*(?:AM|PM)?)$/i';
		// Discord's next message from the same person, such as "[9:31 AM]".
		$follow_up_line = '/^\[(\d{1,2}:\d{2} [AP]M)\]$/';
		// Slack's thread summary, such as "Last reply today at 9:45 AM", "Last reply 2 days ago" or "Last reply on Jan 5th".
		$last_reply = 'Last reply (?:today|yesterday|(?:(?:about|almost|over|less than) )?(?:an?|\d+) (?:second|minute|hour|day|week|month|year)s? ago|(?:on )?(?:(?:Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)day|(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]* \d{1,2}(?:st|nd|rd|th)?(?:, \d{4})?))(?: at \d{1,2}:\d{2}(?: ?[AP]M)?)?(?:\s*View thread)?';

		/*
		 * Add a message that has its name and its first line together. Its other
		 * lines follow, except inside a Slack or Discord message, where this is
		 * more likely to be part of the text and the lines below it still belong
		 * to that message.
		 */
		$add_named = static function ( $speaker, $timestamp, $body ) use ( &$messages, &$current_message, &$plain ) {
			$message = array(
				'speaker'   => trim( $speaker ),
				'timestamp' => $timestamp,
				'body'      => trim( $body ),
				'type'      => 'message',
				'is_thread' => false,
			);
			if ( null !== $current_message && '' === $plain ) {
				$message['body'] = chatlog_replace_emoji( $message['body'] );
				$messages[]      = $message;
				return;
			}
			if ( null !== $current_message ) {
				$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
				$messages[]              = $current_message;
			}
			$current_message = $message;
			$plain           = 'named';
		};

		// Detect format and parse accordingly.
		foreach ( $lines as $line_index => $line ) {
			// Skip WEBVTT header.
			if ( 'WEBVTT' === $line || preg_match( '/^WEBVTT\s/', $line ) ) {
				continue;
			}

			$next_line = $lines[ $line_index + 1 ] ?? '';
			$has_text  = '' !== ( $current_message['body'] ?? '' );
			$is_cue    = preg_match( '/^' . $cue_time . '$/', $line, $matches );

			// The line above a caption's time is its ID: a number, or in Teams a code such as "fb4a7d0f-…/14-0".
			if ( ! $is_cue && preg_match( '/^' . $cue_time . '$/', $next_line ) ) {
				$is_code = preg_match( '~^(?:\d+|[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}(?:/\S+)?)$~i', $line );
				// Any other line is an ID only at the start or after a blank line in a caption file, and only without a time or a voice tag of its own.
				// Version 1.2.0 showed lines of 80 characters or more, so those stay too.
				$is_name = ! preg_match( '/\d:\d{2}|^<v\s/i', $line ) &&
					( null === $current_message || ( 'captions' === $plain && $has_text && $after_gap[ $line_index ] && strlen( $line ) < 80 ) );
				if ( $is_code || $is_name ) {
					// Some people type a name there.
					if ( ! $is_code && strlen( $line ) < 80 && preg_match( '/^[^\d:+][^:]*$/', $line ) ) {
						$last_username = $line;
					}
					continue;
				}
			}

			// SRT and VTT format: 00:00:01.000 --> 00:00:05.000. phpcs:ignore Squiz.PHP.CommentedOutCode.Found.
			if ( $is_cue ) {
				$plain = 'captions';
				if ( null !== $current_message ) {
					$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
					$messages[]              = $current_message;
				}
				$current_message = array(
					'speaker'   => ! empty( $last_username ) ? $last_username : 'Speaker',
					'timestamp' => $matches[1],
					'body'      => '',
					'type'      => 'message',
					'is_thread' => false,
				);
				continue;
			}

			// VTT format: <v Speaker Name>Dialogue text. phpcs:ignore Squiz.PHP.CommentedOutCode.Found.
			if ( preg_match( '/^<v\s+([^>]+)>(.*)$/i', $line, $matches ) ) {
				if ( $has_text ) {
					$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
					$messages[]              = $current_message;
				}
				$plain         = 'captions';
				$speaker       = trim( $matches[1] );
				$text          = trim( $matches[2] );
				$last_username = $speaker;
				if ( null !== $current_message && ! $has_text ) {
					$current_message['speaker'] = $speaker;
					$current_message['body']    = $text;
				} else {
					$current_message = array(
						'speaker'   => $speaker,
						'timestamp' => '00:00:00',
						'body'      => $text,
						'type'      => 'message',
						'is_thread' => false,
					);
				}
				continue;
			}

			// Descript format: Speaker Name (00:00:01): Dialogue.
			if ( preg_match( '/^([^([:]+)\s*\((\d{2}:\d{2}:\d{2}(?:[.,]\d{3})?)\):\s*(.+)$/i', $line, $matches ) ) {
				$add_named( $matches[1], $matches[2], $matches[3] );
				$last_username = trim( $matches[1] );
				continue;
			}

			// Descript format: [00:00:01] Speaker Name: Dialogue.
			if ( preg_match( '/^\[(\d{2}:\d{2}:\d{2}(?:[.,]\d{3})?)\]\s*([^:]+):\s*(.+)$/i', $line, $matches ) ) {
				$add_named( $matches[2], $matches[1], $matches[3] );
				$last_username = trim( $matches[2] );
				continue;
			}

			// Skip URLs.
			if ( null === $current_message && preg_match( '/^https?:\/\//', $line ) ) {
				continue;
			}

			// Skip "Posted using" lines.
			if ( preg_match( '/^Posted using/', $line ) ) {
				continue;
			}

			// Below a message, skip Slack's reply count and thread summary.
			if ( '' === $plain && $has_text && preg_match( '/^(?:\d+ ?(?i:repl(?:y|ies))|' . $last_reply . ')$/', $line ) ) {
				continue;
			}

			// Below a message, skip reactions (":tada:", "+1" or a count), "View thread", the "New" marker, date dividers and pasted image names.
			if ( '' === $plain && $has_text &&
				preg_match( '/^(?:(?::\w+(?:-\w+)*:|\+\d+)\s*(?:' . $last_reply . ')?|\d+|View thread|New|image\.png|Today|Yesterday|(?:(?:Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)day, )?(?:January|February|March|April|May|June|July|August|September|October|November|December) \d{1,2}(?:st|nd|rd|th)(?:, \d{4})?)$/', $line ) ) {
				continue;
			}

			// Slack format: emoji + timestamp on same line (e.g., ":flag-ie:  3:45 AM").
			if ( preg_match( $emoji_time_line, $line, $matches ) ) {
				// Save previous message if exists.
				if ( null !== $current_message ) {
					$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
					$messages[]              = $current_message;
				}

				$plain = '';

				// Use the last username we saw.
				$username = ! empty( $last_username ) ? $last_username : 'Unknown';

				$current_message = array(
					'speaker'   => trim( $username ),
					'timestamp' => trim( $matches[1] ),
					'body'      => '',
					'type'      => 'message',
					'is_thread' => false,
				);
				continue;
			}

			// Slack format with relative dates or just time.
			// Handles: "Yesterday at 3:45 PM", "3:45 PM", "3:45" (sequential messages from same user).
			if ( preg_match( $time_line, $line, $matches ) || ( 'discord' === $layout && preg_match( $follow_up_line, $line, $matches ) ) ) {
				// This is a timestamp line.
				// Save previous message if exists.
				if ( null !== $current_message ) {
					// Replace emoji shortcodes in the message body.
					$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
					$messages[]              = $current_message;
				}

				$plain = '';

				// Use the last username we saw (allows sequential messages from same person).
				$username = ! empty( $last_username ) ? $last_username : 'Unknown';

				$current_message = array(
					'speaker'   => trim( $username ),
					'timestamp' => trim( $matches[1] ),
					'body'      => '',
					'type'      => 'message',
					'is_thread' => false,
				);
				continue;
			}

			// A username is a short line with a time on the next line. Any other
			// line belongs to the message, so a message can have several lines.
			// Usernames don't start with : (emoji), digits, +, or contain timestamps.
			if ( ( null === $current_message || $has_text ) && strlen( $line ) < 80 &&
				( preg_match( $time_line, $next_line ) || preg_match( $emoji_time_line, $next_line ) ) &&
				! preg_match( '/^[:\d\+]/', $line ) &&
				! preg_match( '/\d{1,2}:\d{2}\s*(?:AM|PM)/i', $line ) &&
				! preg_match( '/^https?:\/\//', $line ) ) {
				// Could be a username - save it.
				$last_username = $line;
				continue;
			}

			// Teams: "[9:30 AM] Name" or "[Yesterday 9:30 AM] Name", with the message below.
			// Discord: "Name — 9:30 AM", "Name — Today at 9:30 AM" or "Name — 01/16/2024 21:30".
			$name        = '';
			$time        = '';
			$line_layout = '';
			if ( preg_match( '/^\[(?:Yesterday )?(\d{1,2}:\d{2} [AP]M)\] ([^:]{1,80})$/', $line, $matches ) ) {
				list( , $time, $name ) = $matches;
				$line_layout           = 'teams';
			} elseif ( preg_match( '~^(.{1,80}?) — ' . $discord_time . '$~', $line, $matches ) ) {
				list( , $name, $time ) = $matches;
				$line_layout           = str_ends_with( $time, 'M' ) ? 'discord' : 'discord-24-hour';
			}

			// The first message sets the layout. Without this, "Lunch — 12:30" in a Slack message would become a person.
			if ( '' !== $name && null === $current_message && empty( $messages ) ) {
				$layout = $line_layout;
			}

			// A name, a dash and AM or PM always starts a message, as it did in version 1.2.0.
			if ( '' !== $name && ( 'discord' === $line_layout || $layout === $line_layout ) ) {
				$plain = '';
				if ( null !== $current_message ) {
					$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
					$messages[]              = $current_message;
				}

				$last_username   = $name;
				$current_message = array(
					'speaker'   => $name,
					'timestamp' => $time,
					'body'      => '',
					'type'      => 'message',
					'is_thread' => false,
				);
				continue;
			}

			// Slack/Discord format variations (original formats):
			// 1. "Name  HH:MM AM/PM" (2+ spaces)
			// 2. "Name [HH:MM AM/PM]" (brackets)
			// 3. "Name HH:MM AM/PM" (single space).
			if ( preg_match( '/^(.+?)(?:\s{2,}|\s*\[|\s+)(\d{1,2}:\d{2}\s*(?:AM|PM|am|pm))\]?(?:\s+\(in thread\))?$/i', $line, $matches ) ) {
				// Save previous message if exists.
				if ( null !== $current_message ) {
					// Replace emoji shortcodes in the message body.
					$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
					$messages[]              = $current_message;
				}

				$plain           = '';
				$last_username   = trim( $matches[1] );
				$current_message = array(
					'speaker'   => $last_username,
					'timestamp' => trim( $matches[2] ),
					'body'      => '',
					'type'      => 'message',
					'is_thread' => false !== stripos( $line, 'in thread' ),
				);
				continue;
			}

			// WhatsApp format: [DD/MM/YYYY, HH:MM:SS] Name: Message.
			// Below another message, the brackets need a date and a time, so "[docs] see: the plan" stays text.
			// Version 1.2.0 took any brackets when the line had 80 characters, so WhatsApp chats still do.
			if ( preg_match( '/^\[([^\]]+)\]\s*([^:]+):\s*(.+)$/', $line, $matches ) &&
				( null === $current_message || ( 'named' === $plain && strlen( $line ) >= 80 ) || preg_match( '~\d[/.-]\d.*\d:\d{2}~', $matches[1] ) ) ) {
				$add_named( $matches[2], $matches[1], $matches[3] );
				continue;
			}

			// If we have a current message, this line is part of its body.
			if ( null !== $current_message ) {
				if ( $has_text ) {
					$current_message['body'] .= "\n" . $line;
				} else {
					$current_message['body'] = $line;
				}
			}
		}

		// Don't forget the last message.
		if ( null !== $current_message ) {
			$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
			$messages[]              = $current_message;
		}

		if ( empty( $messages ) ) {
			return new WP_Error( 'parse_failed', __( 'Could not parse transcript. Please check the format.', 'post-formats-for-block-themes' ) );
		}

		return $messages;
	}
}

/**
 * Render parsed messages.
 *
 * Converts an array of parsed message objects into formatted HTML output.
 * Supports multiple display styles, avatars, timestamps, threading, and
 * various customization options. The output is server-side rendered for
 * performance.
 *
 * @since 1.0.0
 *
 * @param array $messages         Array of message objects from chatlog_parse_transcript().
 *                               Each message should contain 'speaker', 'timestamp',
 *                               'body', and 'type' keys.
 * @param array $options         Optional. Array of rendering options. Default empty array.
 *
 * @type string $display_style           Display style. Accepts 'bubbles', 'irc', 'transcript',
 *                                       'timeline'. Default 'bubbles'.
 * @type bool   $show_avatars            Whether to display avatars. Default true.
 * @type bool   $show_timestamps         Whether to display timestamps. Default true.
 * @type string $timestamp_format        Timestamp format. Accepts 'time-only', 'absolute',
 *                                       'relative'. Default 'time-only'.
 * @type bool   $show_participant_list   Whether to show participant list. Default false.
 * @type string $highlight_current_user  Username to highlight. Default empty string.
 * @type string $device_frame            Device frame mockup. Accepts 'none', 'phone',
 *                                       'desktop', 'slack-app', 'discord-app'. Default 'none'.
 * @type string $platform                Platform identifier for styling. Default 'auto'.
 *
 * @return string Rendered HTML markup for the chat log.
 *
 * @example
 * // Basic rendering with default options
 * $html = chatlog_render_messages( $messages );
 * echo $html;
 *
 * @example
 * // Custom rendering options
 * $html = chatlog_render_messages( $messages, array(
 *     'display_style' => 'bubbles',
 *     'show_avatars' => true,
 *     'show_timestamps' => true,
 *     'highlight_current_user' => 'Alice',
 *     'device_frame' => 'phone',
 * ) );
 *
 * @see chatlog_parse_transcript() For generating the messages array.
 * @see chatlog_get_avatar_html() For avatar generation.
 */
if ( ! function_exists( 'chatlog_render_messages' ) ) {
	/**
	 * Convert parsed messages array to HTML.
	 *
	 * @since 1.0.0
	 * @param array $messages Array of parsed message objects.
	 * @param array $options  Rendering options.
	 * @return string HTML output.
	 */
	function chatlog_render_messages( $messages, $options = array() ) {
		$defaults = array(
			'display_style'          => 'bubbles',
			'show_avatars'           => true,
			'show_timestamps'        => true,
			'timestamp_format'       => 'time-only',
			'collapse_threads'       => false,
			'show_participant_list'  => false,
			'highlight_current_user' => '',
			'device_frame'           => 'none',
			'platform'               => 'auto',
		);

		$options = wp_parse_args( $options, $defaults );

		// Start device frame if needed.
		$output = '';
		if ( 'none' !== $options['device_frame'] ) {
			$frame_class = 'chatlog-device-frame chatlog-device-frame--' . esc_attr( $options['device_frame'] );
			$output     .= sprintf( '<div class="%s">', $frame_class );
		}

		static $conversation_number = 0;
		++$conversation_number;
		$label = 1 === $conversation_number
			? __( 'Chat conversation', 'post-formats-for-block-themes' )
			: sprintf(
				/* translators: %d: Conversation number on the page. */
				__( 'Chat conversation %d', 'post-formats-for-block-themes' ),
				$conversation_number
			);

		$output .= sprintf(
			'<div class="chatlog chatlog--%s" data-wp-interactive="post-formats/chatlog" role="region" aria-label="%s">',
			esc_attr( $options['display_style'] ),
			esc_attr( $label )
		);

		if ( $options['show_participant_list'] ) {
			$participants = array_unique( wp_list_pluck( $messages, 'speaker' ) );
			$output      .= '<details class="chatlog-participants">';
			$output      .= sprintf(
				'<summary>%s (%d)</summary>',
				esc_html__( 'Participants', 'post-formats-for-block-themes' ),
				count( $participants )
			);
			$output      .= '<ul class="chatlog-participants-list">';
			foreach ( $participants as $participant ) {
				$output .= sprintf(
					'<li>%s%s</li>',
					$options['show_avatars'] ? chatlog_get_avatar_html( $participant ) : '',
					esc_html( $participant )
				);
			}
			$output .= '</ul></details>';
		}

		$output .= '<ol class="chatlog-messages">';

		$in_thread_group = false;
		$message_count   = count( $messages );

		foreach ( $messages as $index => $message ) {
			$is_thread      = ! empty( $message['is_thread'] );
			$next_is_thread = isset( $messages[ $index + 1 ] ) && ! empty( $messages[ $index + 1 ]['is_thread'] );

			// Open thread group wrapper when entering a thread sequence.
			if ( $is_thread && ! $in_thread_group ) {
				$in_thread_group = true;

				// Count consecutive thread messages for the toggle label.
				$thread_count = 0;
				for ( $j = $index; $j < $message_count && ! empty( $messages[ $j ]['is_thread'] ); $j++ ) {
					++$thread_count;
				}

				$context_attr = wp_interactivity_data_wp_context(
					array(
						'isThreadExpanded' => true,
						'collapseOnInit'   => (bool) $options['collapse_threads'],
					)
				);
				$output      .= sprintf( '<li class="chatlog-thread-group" data-wp-init="callbacks.collapseThreadOnInit" %s>', $context_attr );
				$output      .= sprintf(
					'<button type="button" class="chatlog-thread-toggle" data-wp-on--click="actions.toggleThread" data-wp-bind--aria-expanded="context.isThreadExpanded">%s</button>',
					sprintf(
						/* translators: %d: Number of thread replies */
						esc_html__( 'Thread replies (%d)', 'post-formats-for-block-themes' ),
						$thread_count
					)
				);
				$output .= '<ol class="chatlog-thread" data-wp-bind--hidden="!context.isThreadExpanded">';
			}

			// Render individual message.
			$is_highlighted = ! empty( $options['highlight_current_user'] ) &&
								$message['speaker'] === $options['highlight_current_user'];

			$message_class = 'chatlog-message';
			if ( $is_highlighted ) {
				$message_class .= ' chatlog-message--highlighted';
			}
			if ( $is_thread ) {
				$message_class .= ' chatlog-message--thread';
			}

			$output .= sprintf( '<li class="%s">', esc_attr( $message_class ) );

			$output .= '<div class="chatlog-message-header">';

			if ( $options['show_avatars'] ) {
				$output .= chatlog_get_avatar_html( $message['speaker'] );
			}

			$output .= '<div class="chatlog-meta">';
			$output .= sprintf(
				'<span class="chatlog-speaker">%s</span>',
				esc_html( $message['speaker'] )
			);

			if ( $options['show_timestamps'] ) {
				$output .= sprintf(
					'<time class="chatlog-timestamp" datetime="%s">%s</time>',
					esc_attr( $message['timestamp'] ),
					esc_html( $message['timestamp'] )
				);
			}

			$output .= '</div></div>';

			$output .= sprintf(
				'<div class="chatlog-body"><p>%s</p></div>',
				make_clickable( nl2br( esc_html( $message['body'] ) ) )
			);

			$output .= '</li>';

			// Close thread group wrapper when leaving a thread sequence.
			if ( $is_thread && ! $next_is_thread ) {
				$output         .= '</ol></li>';
				$in_thread_group = false;
			}
		}

		// Defensive: close thread group if still open at end of messages.
		if ( $in_thread_group ) {
			$output .= '</ol></li>';
		}

		$output .= '</ol></div>';

		// Close device frame if opened.
		if ( 'none' !== $options['device_frame'] ) {
			$output .= '</div>';
		}

		return $output;
	}
}

/**
 * Get avatar HTML.
 *
 * Generates HTML for a user avatar using initials and a deterministic color.
 * The avatar displays the user's initials in a colored circle. Colors are
 * assigned consistently based on the username hash, ensuring the same user
 * always gets the same color.
 *
 * @since 1.0.0
 *
 * @param string $name User name to generate avatar for. Can be full name or username.
 *
 * @return string HTML markup for the avatar element with inline styles and data attributes.
 *
 * @example
 * $avatar = chatlog_get_avatar_html( 'Jane Doe' );
 * // Returns: <span class="chatlog-avatar" style="--avatar-bg: #6366f1" data-initials="JD"></span>
 *
 * @see chatlog_get_initials() For initial generation logic.
 * @see chatlog_get_user_color() For color assignment algorithm.
 */
if ( ! function_exists( 'chatlog_get_avatar_html' ) ) {
	/**
	 * Generate avatar HTML for a user.
	 *
	 * @since 1.0.0
	 * @param string $name User name.
	 * @return string Avatar HTML.
	 */
	function chatlog_get_avatar_html( $name ) {
		$initials = chatlog_get_initials( $name );
		$color    = chatlog_get_user_color( $name );

		return sprintf(
			'<span class="chatlog-avatar" style="--avatar-bg: %s" data-initials="%s" aria-hidden="true"></span>',
			esc_attr( $color ),
			esc_attr( $initials )
		);
	}
}

/**
 * Get user initials.
 *
 * Extracts initials from a user's name for avatar display. For names with
 * two or more words, returns the first letter of the first two words.
 * For single-word names, returns the first two characters.
 *
 * @since 1.0.0
 *
 * @param string $name User name to extract initials from. Can contain spaces and
 *                     multiple words.
 *
 * @return string Two-character uppercase initials.
 *
 * @example
 * echo chatlog_get_initials( 'John Smith' );  // Outputs: "JS"
 * echo chatlog_get_initials( 'Alice' );       // Outputs: "AL"
 * echo chatlog_get_initials( 'Bob Lee Chen' ); // Outputs: "BL"
 */
if ( ! function_exists( 'chatlog_get_initials' ) ) {
	/**
	 * Extract two-character initials from a name.
	 *
	 * @since 1.0.0
	 * @param string $name User name.
	 * @return string Uppercase initials.
	 */
	function chatlog_get_initials( $name ) {
		$words    = explode( ' ', $name );
		$initials = '';

		if ( count( $words ) >= 2 ) {
			$initials = strtoupper( substr( $words[0], 0, 1 ) . substr( $words[1], 0, 1 ) );
		} else {
			$initials = strtoupper( substr( $name, 0, 2 ) );
		}

		return $initials;
	}
}

/**
 * Get deterministic color for user.
 *
 * Generates a consistent color for a user based on their name. Uses a hash
 * of the username to select from a predefined palette of 12 colors. The same
 * name will always produce the same color, providing visual consistency across
 * multiple messages and sessions.
 *
 * The color palette is designed for:
 * - Good contrast on light backgrounds
 * - Accessibility (sufficient color differentiation)
 * - Visual appeal and variety
 *
 * @since 1.0.0
 *
 * @param string $name User name to generate color for.
 *
 * @return string Hex color code (e.g., '#6366f1').
 *
 * @example
 * $color = chatlog_get_user_color( 'Bob' );
 * // Returns consistent color like "#6366f1"
 *
 * @example
 * // Use in custom avatar implementation
 * $name = 'Alice';
 * $color = chatlog_get_user_color( $name );
 * echo '<div style="background-color: ' . esc_attr( $color ) . '">...</div>';
 */
if ( ! function_exists( 'chatlog_get_user_color' ) ) {
	/**
	 * Return a deterministic hex color for a given name.
	 *
	 * @since 1.0.0
	 * @param string $name User name.
	 * @return string Hex color string.
	 */
	function chatlog_get_user_color( $name ) {
		$colors = array(
			'#6366f1',
			'#8b5cf6',
			'#ec4899',
			'#f43f5e',
			'#f97316',
			'#f59e0b',
			'#10b981',
			'#14b8a6',
			'#06b6d4',
			'#0ea5e9',
			'#3b82f6',
			'#6366f1',
		);

		// Keep the hash in 32 bits. Unbounded, it outgrows PHP's integer
		// range after about 13 characters, turns into a float, and the
		// next shift warns "not representable as an int" and can yield a
		// negative index.
		$hash     = 0;
		$name_len = strlen( (string) $name );
		for ( $i = 0; $i < $name_len; $i++ ) {
			$hash = ( ord( $name[ $i ] ) + ( $hash << 5 ) - $hash ) & 0xFFFFFFFF;
		}

		$index = $hash % count( $colors );
		return $colors[ $index ];
	}
}

/**
 * Render callback for the Chat Log block.
 *
 * Server-side render callback for the Chat Log Gutenberg block. This function:
 * 1. Enqueues necessary frontend styles
 * 2. Extracts and validates block attributes
 * 3. Parses the raw transcript
 * 4. Renders the formatted HTML output
 *
 * This callback is registered in chatlog_register_block() and is called by
 * WordPress when rendering the block on the frontend.
 *
 * @since 1.0.0
 *
 * @param array    $attributes Block attributes from block.json.
 * @param string   $content    Block content (unused for dynamic blocks).
 * @param WP_Block $block      Block instance with additional context.
 *
 * @return string Rendered HTML output for the chat log, or error/placeholder markup.
 *
 * @example
 * // This function is called automatically by WordPress.
 * // Manual usage for testing:
 * $html = chatlog_render_callback( array(
 *     'rawTranscript' => $transcript,
 *     'source' => 'slack',
 *     'displayStyle' => 'bubbles',
 * ), '', null );
 *
 * @see chatlog_parse_transcript() For transcript parsing.
 * @see chatlog_render_messages() For HTML generation.
 */
function chatlog_render_callback( $attributes, $content, $block ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- $content and $block required by WP block render callback signature.
	// Enqueue frontend styles.
	wp_enqueue_style( 'chatlog-block-style' );

	// Get attributes with defaults.
	$raw_transcript         = $attributes['rawTranscript'] ?? '';
	$source                 = $attributes['source'] ?? 'auto';
	$display_style          = $attributes['displayStyle'] ?? 'bubbles';
	$show_avatars           = $attributes['showAvatars'] ?? true;
	$show_timestamps        = $attributes['showTimestamps'] ?? true;
	$timestamp_format       = $attributes['timestampFormat'] ?? 'time-only';
	$collapse_threads       = $attributes['collapseThreads'] ?? false;
	$show_participant_list  = $attributes['showParticipantList'] ?? false;
	$highlight_current_user = $attributes['highlightCurrentUser'] ?? '';
	$device_frame           = $attributes['deviceFrame'] ?? 'none';

	/*
	 * 2.0.1 — wrapper attributes from block.json's `supports` field.
	 *
	 * The block.json declares align (left/center/wide/full), className,
	 * color, spacing, typography, and border supports — but the inner
	 * chatlog_render_messages() output hardcodes its `<div class="chatlog">`
	 * without honoring those attributes. Without this wrapper, alignfull
	 * never reaches the DOM, theme-supplied classNames get dropped, and
	 * user color/spacing settings are lost.
	 *
	 * Pattern: get_block_wrapper_attributes() merges WP-computed classes
	 * (alignfull, custom className, has-X-color, etc.) and styles into
	 * one attributes string. We wrap the rendered chatlog in a div that
	 * carries those attributes; the inner .chatlog div retains its
	 * structural classes for theme targeting.
	 */
	$wrapper_attributes = get_block_wrapper_attributes(
		array(
			'class' => 'wp-block-chatlog-conversation',
		)
	);

	// If no transcript, return placeholder.
	if ( empty( $raw_transcript ) ) {
		return sprintf(
			'<div %s><div class="chatlog-placeholder">%s</div></div>',
			$wrapper_attributes,
			esc_html__( 'Paste your chat transcript to get started.', 'post-formats-for-block-themes' )
		);
	}

	// Parse the transcript.
	$messages = chatlog_parse_transcript( $raw_transcript, $source );

	// If parsing failed, show error.
	if ( is_wp_error( $messages ) ) {
		return sprintf(
			'<div %s><div class="chatlog-error"><p>%s</p><p>%s</p></div></div>',
			$wrapper_attributes,
			esc_html__( 'Error parsing chat transcript:', 'post-formats-for-block-themes' ),
			esc_html( $messages->get_error_message() )
		);
	}

	// Render the transcript inside the block wrapper so align / className /
	// color / spacing settings from the editor reach the DOM.
	return sprintf(
		'<div %s>%s</div>',
		$wrapper_attributes,
		chatlog_render_messages(
			$messages,
			array(
				'display_style'          => $display_style,
				'show_avatars'           => $show_avatars,
				'show_timestamps'        => $show_timestamps,
				'timestamp_format'       => $timestamp_format,
				'collapse_threads'       => $collapse_threads,
				'show_participant_list'  => $show_participant_list,
				'highlight_current_user' => $highlight_current_user,
				'device_frame'           => $device_frame,
				'platform'               => $source,
			)
		)
	);
}

/**
 * Set post format to 'chat' when Chat Log block is present.
 *
 * Automatically sets the post format to 'chat' when a Chat Log block is
 * detected in a post. This allows themes that support the 'chat' post format
 * to apply special styling. Only runs if the theme supports post formats and
 * includes 'chat' in the supported formats list.
 *
 * Hooked to 'save_post' action with priority 20 to run after core save operations.
 *
 * @since 1.0.0
 *
 * @param int $post_id Post ID being saved.
 *
 * @return void Early returns if:
 *              - Saving an autosave
 *              - Post doesn't exist
 *              - Post doesn't contain Chat Log block
 *              - Theme doesn't support chat format
 *
 * @example
 * // This function runs automatically on post save.
 * // To manually set post format:
 * if ( has_block( 'chatlog/conversation', $post_id ) ) {
 *     chatlog_set_post_format( $post_id );
 * }
 */
function chatlog_set_post_format( $post_id ) {
	// Skip autosaves.
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	// Check for chatlog block.
	$post = get_post( $post_id );
	if ( ! $post || ! has_block( 'chatlog/conversation', $post ) ) {
		return;
	}

	// Set chat format if theme supports it.
	if ( current_theme_supports( 'post-formats' ) ) {
		$formats = get_theme_support( 'post-formats' );
		if ( is_array( $formats[0] ) && in_array( 'chat', $formats[0], true ) ) {
			set_post_format( $post_id, 'chat' );
		}
	}
}
add_action( 'save_post', 'chatlog_set_post_format', 20 );

/**
 * Add theme support for chat format if not present.
 *
 * Ensures the 'chat' post format is available by adding theme support if not
 * already present. This allows the Chat Log block to set the post format
 * appropriately, even in themes that don't explicitly declare chat format support.
 *
 * Hooked to 'after_setup_theme' with priority 99 to run after theme setup.
 *
 * @since 1.0.0
 *
 * @global array $GLOBALS['_wp_theme_features'] WordPress theme features array.
 *
 * @return void Modifies theme support registration if needed.
 *
 * @example
 * // This function runs automatically on theme setup.
 * // To check if chat format is supported after this runs:
 * if ( post_type_supports( 'post', 'post-formats' ) ) {
 *     $formats = get_theme_support( 'post-formats' );
 *     if ( in_array( 'chat', $formats[0], true ) ) {
 *         echo 'Chat format is supported!';
 *     }
 * }
 */
function chatlog_add_chat_format_support() {
	$formats = get_theme_support( 'post-formats' );

	if ( false === $formats ) {
		add_theme_support( 'post-formats', array( 'chat' ) );
	} elseif ( is_array( $formats[0] ) && ! in_array( 'chat', $formats[0], true ) ) {
		$formats[0][] = 'chat';
		add_theme_support( 'post-formats', $formats[0] );
	}
}
// Chat format support is handled by main plugin's pfbt_init() function.
