<?php
/**
 * The Chat Log block reads the transcripts the plugin says it reads.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Names, times and every line of each message.
 */
class Test_Chatlog_Parser extends WP_UnitTestCase {

	/**
	 * Parse a transcript into "name|time|message" strings.
	 *
	 * @param string $transcript Pasted text.
	 * @return string[]
	 */
	private function parse( $transcript ) {
		$messages = chatlog_parse_transcript( $transcript );
		$this->assertIsArray( $messages, 'The transcript was refused.' );

		return array_map(
			static function ( $message ) {
				return "{$message['speaker']}|{$message['timestamp']}|{$message['body']}";
			},
			$messages
		);
	}

	/**
	 * Every documented example keeps every word of every message.
	 */
	public function test_documented_examples_lose_nothing() {
		$examples = file_get_contents( PFBT_PLUGIN_DIR . '.wordpress-org/CHAT-LOG-FORMAT-EXAMPLES.md' );
		preg_match_all( '~^### (Format \d+: [^\n]+).*?^```\n(.*?)^```~ms', $examples, $matches, PREG_SET_ORDER );
		$this->assertCount( 9, $matches );

		foreach ( $matches as list( , $title, $transcript ) ) {
			$parsed = implode( "\n", $this->parse( $transcript ) );

			foreach ( explode( "\n", trim( $transcript ) ) as $line ) {
				// Subtitles number each line and give a start and an end time.
				if ( 'WEBVTT' === $line || ctype_digit( $line ) || str_contains( $line, '-->' ) ) {
					continue;
				}
				$line = str_replace( '— Today at', '', $line );
				foreach ( preg_split( '~<v |[\s\[\]()>|—]+~u', rtrim( $line ), -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
					$this->assertStringContainsString( rtrim( $word, ':,' ), $parsed, "{$title} lost a word of: {$line}" );
				}
			}
		}
	}

	/**
	 * The same conversation, in each layout, reads the same way.
	 *
	 * @dataProvider data_layouts
	 *
	 * @param string $transcript Pasted text.
	 * @param string $first      First time, as the page shows it.
	 * @param string $second     Second time, as the page shows it.
	 */
	public function test_pasted_conversation( $transcript, $first = '9:30 AM', $second = '9:32 AM' ) {
		$this->assertSame(
			array(
				"Alice Smith|{$first}|Hello there\nHow are you?",
				"Bob|{$second}|Fine, thanks",
			),
			$this->parse( $transcript )
		);
	}

	/**
	 * One conversation in each layout. The names and words are made up.
	 *
	 * The Discord and Teams layouts follow public pastes from 2022 to 2026.
	 *
	 * @return array[]
	 */
	public function data_layouts() {
		$a = "\nHello there\nHow are you?\n";
		$b = "\nFine, thanks";

		return array(
			'Slack, one line'         => array( "Alice Smith  9:30 AM{$a}Bob  9:32 AM{$b}" ),
			'Slack, name above time'  => array( "Alice Smith\n  9:30 AM{$a}Bob\n  9:32 AM{$b}" ),
			'Slack, status emoji'     => array( "Alice Smith\n:flag-ie:  9:30 AM{$a}Bob\n:palm_tree:  9:32 AM{$b}" ),
			'Slack, brackets'         => array( "Alice Smith [9:30 AM]{$a}Bob [9:32 AM]{$b}" ),
			'Slack, thread summary'   => array( "Alice Smith\n  9:30 AM{$a}2 replies\nLast reply today at 9:45 AM\nView thread\nBob\n  9:32 AM{$b}" ),
			'Slack, one-line thread'  => array( "Alice Smith  9:30 AM{$a}2 replies\nLast reply today at 9:45 AM\nView thread\nBob  9:32 AM{$b}" ),
			'Slack, new and dates'    => array( "Alice Smith\n  9:30 AM{$a}image.png\nTuesday, January 16th\nNew\nBob\n  9:32 AM{$b}" ),
			'Slack, app label'        => array( "Alice Smith\nAPP\n  9:30 AM{$a}Bob\nAPP\n  9:32 AM{$b}" ),
			'Slack, emoji above time' => array( "Alice Smith\n:palm_tree:\n  9:30 AM{$a}Bob\n:flag-ie:\n  9:32 AM{$b}" ),
			'Slack, today'            => array( "Alice Smith\n  9:30 AM{$a}Today\nBob\n  9:32 AM{$b}" ),
			'Discord, day'            => array( "Alice Smith — Yesterday at 9:30 AM{$a}Bob — Today at 9:32 AM{$b}" ),
			'Discord, time only'      => array( "Alice Smith — 9:30 AM{$a}Bob — 9:32 AM{$b}" ),
			'Discord, name above day' => array( "Alice Smith\n — Yesterday at 9:30 AM{$a}Bob\n — 9:32 AM{$b}" ),
			'Discord, label'          => array( "Alice Smith\nOP\n — Yesterday at 9:30 AM{$a}Bob\r\nBOT\r\n — 9:32 AM{$b}" ),
			// The July 2026 paste has a narrow no-break space (U+202F) before AM and PM.
			'Discord, narrow space'   => array( "Alice Smith\nOP\n — Yesterday at 9:30\u{202F}AM{$a}Bob — 9:32\u{202F}AM{$b}" ),
			'Discord, app label'      => array( "Alice Smith\nAPP\n — Yesterday at 9:30 AM{$a}Bob\nAPP\n — 9:32 AM{$b}" ),
			'Discord, 12-hour date'   => array( "Alice Smith — 03/15/2023 9:30 AM{$a}Bob — 03/15/2023 9:32 AM{$b}", '03/15/2023 9:30 AM', '03/15/2023 9:32 AM' ),
			'Discord, 24-hour date'   => array( "Alice Smith — 04/11/2022 21:30{$a}Bob — 04/11/2022 21:32{$b}", '04/11/2022 21:30', '04/11/2022 21:32' ),
			'Teams chat, yesterday'   => array( "[Yesterday 9:30 AM] Alice Smith{$a}[Yesterday 9:32 AM] Bob{$b}" ),
			'Teams chat, time only'   => array( "[9:30 AM] Alice Smith{$a}[9:32 AM] Bob{$b}" ),
			'Teams chat, no break'    => array( "[9:30 AM] Alice Smith\n    Hello there\nHow are you?\u{200B}[9:32 AM] Bob\n    Fine, thanks" ),
			'Teams meeting'           => array( "WEBVTT\n\n00:00:16.246 --> 00:00:17.726\n<v Alice Smith>Hello there\nHow are you?</v>\n\n00:00:18.000 --> 00:00:19.200\n<v Bob>Fine, thanks</v>", '00:00:16.246', '00:00:18.000' ),
			'Teams meeting, IDs'      => array( "WEBVTT\n\n0b4a7d0f-1c2d-4e3f-8a9b-0c1d2e3f4a5b/14-0\n00:00:16.246 --> 00:00:17.726\n<v Alice Smith>Hello there\nHow are you?</v>\n\nfb4a7d0f-1c2d-4e3f-8a9b-0c1d2e3f4a5b/21-1\n00:00:18.000 --> 00:00:19.200\n<v Bob>Fine, thanks</v>", '00:00:16.246', '00:00:18.000' ),
			'Teams meeting, notes'    => array( "\u{FEFF}WEBVTT\r\n\r\nNOTE duration:\"00:05:06\"\r\n\r\nNOTE Confidence: 0.91\r\n\r\nfb4a7d0f-1c2d-4e3f-8a9b-0c1d2e3f4a5b\r\n00:00:16.246 --> 00:00:17.726\r\n<v Alice Smith>Hello there\r\nHow are you?</v>\r\n\r\nNOTE Confidence: 0.87\r\n\r\n0b4a7d0f-1c2d-4e3f-8a9b-0c1d2e3f4a5b\r\n00:00:18.000 --> 00:00:19.200\r\n<v Bob>Fine, thanks</v>", '00:00:16.246', '00:00:18.000' ),
			'Captions, no hours'      => array( "WEBVTT\n\n00:16.246 --> 00:17.726 align:start\n<v Alice Smith>Hello there\nHow are you?\n\n00:18.000 --> 00:19.200\n<v Bob>Fine, thanks", '00:16.246', '00:18.000' ),
			'Captions, short times'   => array( "WEBVTT\n\nfb4a7d0f-1c2d-4e3f-8a9b-0c1d2e3f4a5b\n0:0:5.320 --> 0:0:12.40\n<v Alice Smith>Hello there\nHow are you?</v>\n\nab4a7d0f-1c2d-4e3f-8a9b-0c1d2e3f4a5b\n0:0:13.5 --> 0:1:2.0\n<v Bob>Fine, thanks</v>", '0:0:5.320', '0:0:13.5' ),
			'Captions, name above'    => array( "Alice Smith\n00:00:16.246 --> 00:00:17.726{$a}\nBob\n00:00:18.000 --> 00:00:19.200{$b}", '00:00:16.246', '00:00:18.000' ),
			'WhatsApp'                => array( "[01/16/2024, 09:30:00] Alice Smith: Hello there\nHow are you?\n[01/16/2024, 09:32:00] Bob: Fine, thanks", '01/16/2024, 09:30:00', '01/16/2024, 09:32:00' ),
			'Descript'                => array( "Alice Smith (00:00:16): Hello there\nHow are you?\n\nBob (00:00:18): Fine, thanks", '00:00:16', '00:00:18' ),
			'Bracket timecodes'       => array( "[00:00:16] Alice Smith: Hello there\nHow are you?\n\n[00:00:18] Bob: Fine, thanks", '00:00:16', '00:00:18' ),
		);
	}

	/**
	 * Discord gives a person's next message a time in brackets and no name.
	 */
	public function test_discord_follow_up_keeps_its_speaker() {
		$this->assertSame(
			array( 'Alice|9:30 AM|Hello there', 'Alice|9:31 AM|One more thing', 'Bob|9:32 AM|Fine, thanks' ),
			$this->parse( "Alice — Today at 9:30 AM\nHello there\n[9:31 AM]\nOne more thing\n\nBob — Today at 9:32 AM\nFine, thanks" )
		);
	}

	/**
	 * Lines that only look a little like a name and a time stay in the message.
	 */
	public function test_message_lines_do_not_become_speakers() {
		$lines = "Agenda\n[10:30] standup\n[1/16 9:30 AM] notes\nLunch — 12 people\nNew\u{A0}plan";

		$this->assertSame( array( "Alice|9:30 AM|{$lines}" ), $this->parse( "Alice  9:30 AM\n{$lines}" ) );
	}

	/**
	 * A message that is only a Slack label, a number or an emoji still shows.
	 */
	public function test_one_word_messages_show() {
		foreach ( array( 'Today', 'New', 'View thread', '3 replies', 'Last reply 2 days ago', 'Last reply on Friday', '42', '0', '+1', '👋' ) as $message ) {
			$this->assertSame(
				array( "Alice|9:30 AM|{$message}", 'Bob|9:32 AM|Hi' ),
				$this->parse( "Alice  9:30 AM\n{$message}\nBob  9:32 AM\nHi" )
			);
		}
	}

	/**
	 * Captions, WhatsApp and Descript have no reactions or date lines, so each line is text.
	 *
	 * @dataProvider data_plain_layouts
	 *
	 * @param string $start Everything above the second line of a message.
	 */
	public function test_labels_are_text_outside_chat_apps( $start ) {
		$lines  = "42\nToday\n+1\n3 replies\nLast reply today at noon";
		$parsed = $this->parse( "{$start}\n{$lines}" );

		$this->assertCount( 1, $parsed );
		$this->assertStringEndsWith( "|Hello\n{$lines}", $parsed[0] );
	}

	/**
	 * The start of a message in each layout that isn't a chat app's.
	 *
	 * @return array[]
	 */
	public function data_plain_layouts() {
		return array(
			'SubRip'   => array( "1\n00:00:00,000 --> 00:00:03,500\nHello" ),
			'WebVTT'   => array( "WEBVTT\n\n00:00:01.000 --> 00:00:04.000\n<v Alice>Hello" ),
			'WhatsApp' => array( '[01/16/2024, 10:23:00] Alice: Hello' ),
			'Descript' => array( 'Alice (00:00:01): Hello' ),
			'Brackets' => array( '[00:00:01] Alice: Hello' ),
		);
	}

	/**
	 * Text right above a pasted caption time isn't the caption's ID when it's part of a chat.
	 *
	 * @dataProvider data_text_above_a_caption_time
	 *
	 * @param string $transcript Text above the caption time.
	 * @param string $expected   The message it holds.
	 */
	public function test_text_above_a_caption_time_shows( $transcript, $expected ) {
		$parsed = $this->parse( "{$transcript}\n00:01:01.000 --> 00:01:02.000\nMore" );

		$this->assertCount( 2, $parsed );
		$this->assertSame( $expected, $parsed[0] );
	}

	/**
	 * A chat message, and the first message of each layout that names a person on the same line.
	 *
	 * @return array[]
	 */
	public function data_text_above_a_caption_time() {
		return array(
			'Slack, below a gap'   => array( "Alice  9:30 AM\nIt broke.\n\nThis cue fails:", "Alice|9:30 AM|It broke.\nThis cue fails:" ),
			'Discord, below a gap' => array( "Alice — Today at 9:30 AM\nIt broke.\n\nThis cue fails:", "Alice|9:30 AM|It broke.\nThis cue fails:" ),
			'WhatsApp, after a gap' =>array( "[01/16/2024, 09:30:00] Alice: It broke.\n\nThis cue fails:", "Alice|01/16/2024, 09:30:00|It broke.\nThis cue fails:" ),
			'Slack, name only'     => array( 'Alice  9:30 AM', 'Alice|9:30 AM|' ),
			'WhatsApp'             => array( '[01/16/2024, 09:30:00] Alice: Hi', 'Alice|01/16/2024, 09:30:00|Hi' ),
			'Descript'             => array( 'Alice (00:00:01): Hi', 'Alice|00:00:01|Hi' ),
			'Brackets'             => array( '[00:00:01] Alice: Hi', 'Alice|00:00:01|Hi' ),
			'Voice tag'            => array( '<v Alice>Hi', 'Alice|00:00:00|Hi' ),
		);
	}

	/**
	 * Slack's thread summary goes, whatever time it gives. A message that starts the same way stays.
	 */
	public function test_only_slack_wording_counts_as_a_thread_summary() {
		$summaries = array( 'today at 9:45 AM', 'yesterday at 21:45', '2 days ago', 'a month ago', 'about 1 year ago', 'on Jan 5th', 'Monday at 9:45 AM', 'January 5th, 2024 at 9:45 AM', 'today at 9:45 AMView thread' );
		foreach ( $summaries as $summary ) {
			$this->assertSame( array( 'Alice|9:30 AM|Hello' ), $this->parse( "Alice  9:30 AM\nHello\n2 replies\nLast reply {$summary}" ), $summary );
		}

		foreach ( array( 'Last reply from the vendor was on Tuesday, so I will chase them.', 'Last reply', 'Last reply today was rude', 'Last reply 2 days ago said no' ) as $message ) {
			$this->assertSame( array( "Alice|9:30 AM|{$message}\n{$message}" ), $this->parse( "Alice  9:30 AM\n{$message}\n{$message}" ) );
		}
	}

	/**
	 * Every message version 1.2.0 showed still shows, under the same names.
	 *
	 * Each line below goes into each layout version 1.2.0 read, first as the
	 * whole message and then as its second line.
	 */
	public function test_nothing_1_2_0_showed_goes_missing() {
		$long    = 'This line runs past eighty characters, so version 1.2.0 never took it for the name of a person.';
		$layouts = array(
			'one line'   => array( 'Alice  9:30 AM', 'Bob  9:32 AM' ),
			'brackets'   => array( 'Alice [9:30 AM]', 'Bob [9:32 AM]' ),
			'name above' => array( "Alice\n9:30 AM", "Bob\n9:32 AM" ),
			'24-hour'    => array( "Alice\n9:30", "Bob\n9:32" ),
			'emoji time' => array( "Alice\n:flag-ie:  9:30 AM", "Bob\n:flag-ie:  9:32 AM" ),
			'emoji line' => array( "Alice\n:flag-ie:\n9:30 AM", "Bob\n:flag-ie:\n9:32 AM" ),
			'Discord'    => array( 'Alice — Today at 9:30 AM', 'Bob — Today at 9:32 AM' ),
			'WebVTT'     => array( "WEBVTT\n\nfirst\n00:00:01.000 --> 00:00:02.000\n<v Alice>Hi", "\nsecond\n00:00:03.000 --> 00:00:04.000\n<v Bob>Hi" ),
			'SubRip'     => array( "1\n00:00:01,000 --> 00:00:02,000", "\n2\n00:00:03,000 --> 00:00:04,000" ),
			'WhatsApp'   => array( "[01/16/2024, 09:30:00] Alice: {$long}", "[01/16/2024, 09:32:00] Bob: {$long}" ),
			'Descript'   => array( 'Alice (00:00:01): Hi', 'Bob (00:00:03): Hi' ),
		);
		$lines   = array(
			'Hello there',
			$long,
			'Last reply from the vendor was on Tuesday, so I will chase them.',
			"Last reply from the vendor: {$long}",
			'Last reply 2 days ago',
			'Last reply on Friday',
			'Lunch — 12:30',
			'Lunch — 12:30 PM',
			'Lunch — Today at 12:30',
			"{$long} — 12:30",
			'[10:00 AM] Kickoff',
			'[Yesterday 10:00 AM] Kickoff',
			'[10:00 AM]',
			"[10:00 AM] {$long}",
			'[10:00] Kickoff',
			'[docs] see: the plan',
			'[10:00] Kickoff: main room',
			'[01/16/2024] Due: the invoice',
			'View thread',
			'New',
			'Today',
			'image.png',
			'Tuesday, January 16th',
			'BOT',
			'APP',
			'WEBVTT is a caption format',
			'NOTE to self: call the bank',
			'0',
			'42',
			'3 replies',
			'+1 for this',
			':tada: Shipped',
			'https://example.com/',
			"Lunch\n— 12:30",
			"Doors open\n— 6:00 PM",
			'00:01:01.000 --> 00:01:02.000',
			"The caption file is broken.\n\n{$long}\n00:01:01.000 --> 00:01:02.000",
			"[10:00 AM] Kickoff\n[11:00 AM] Review",
			"Lunch — 12:30\nReview — 15:00",
		);

		$compared = 0;
		foreach ( $layouts as $layout => list( $first, $second ) ) {
			foreach ( $lines as $line ) {
				if ( 'Discord' === $layout && '[10:00 AM]' === $line ) {
					continue; // In Discord this is the time of the next message.
				}
				foreach ( array( $line, "{$long}\n{$line}", "{$line}\n{$long}" ) as $message ) {
					$transcript = "{$first}\n{$message}\n{$second}\n{$long}";
					$this->assert_shows_what_1_2_0_showed( $transcript, "{$layout}: {$message}" );
					++$compared;
				}
			}
		}
		$this->assertSame( ( count( $layouts ) * count( $lines ) - 1 ) * 3, $compared );
	}

	/**
	 * Compare the names and the message lines with version 1.2.0.
	 *
	 * @param string $transcript Pasted text.
	 * @param string $label      What to call it in a failure.
	 */
	private function assert_shows_what_1_2_0_showed( $transcript, $label ) {
		require_once dirname( __DIR__ ) . '/fixtures/chatlog-parser-1.2.0.php';

		$before = pfbt_test_chatlog_parser_1_2_0( $transcript );
		$after  = chatlog_parse_transcript( $transcript );
		$this->assertIsArray( $before, $label );
		$this->assertIsArray( $after, $label );

		// Below an empty message, version 1.2.0 printed the next name as text.
		$shown = array_merge( explode( "\n", implode( "\n", array_column( $after, 'body' ) ) ), array_intersect( array_column( $after, 'speaker' ), array( 'Bob' ) ) );
		foreach ( $before as $message ) {
			foreach ( array_filter( explode( "\n", $message['body'] ), 'strlen' ) as $line ) {
				// Version 1.2.0 cut "[docs] see: the plan" into a name and "the plan".
				$place = key( array_filter( $shown, static fn( $now ) => str_ends_with( $now, $line ) ) );
				$this->assertNotNull( $place, "{$label}\nMissing: {$line}" );
				unset( $shown[ $place ] );
			}
		}

		// Version 1.2.0 kept the dash on a name, and took second lines for names. "Speaker" stands for a caption without a name.
		$names = array_map( static fn( $name ) => preg_replace( '~ —(?: Today at)?$~u', '', $name ), array_column( $before, 'speaker' ) );
		$this->assertSame( array(), array_values( array_diff( array_column( $after, 'speaker' ), $names, array( 'Alice', 'Bob', 'Speaker' ) ) ), "{$label}\nNew name" );
	}

	/**
	 * A chat saved before the parser changed shows every line it showed then.
	 *
	 * The block stores the pasted text and prints it on each view. The second
	 * value lists what the 1.2.0 parser put on the page for that text.
	 *
	 * @dataProvider data_saved_chats
	 *
	 * @param string   $transcript Text saved in the block.
	 * @param string[] $shown      Lines version 1.2.0 showed.
	 * @param string[] $hidden     Message lines version 1.2.0 left out.
	 */
	public function test_saved_chat_shows_every_line( $transcript, $shown, $hidden = array() ) {
		require_once dirname( __DIR__ ) . '/fixtures/chatlog-parser-1.2.0.php';
		$before = pfbt_test_chatlog_parser_1_2_0( $transcript );
		$before = explode( "\n", implode( "\n", array_merge( array_column( $before, 'speaker' ), array_column( $before, 'timestamp' ), array_column( $before, 'body' ) ) ) );
		$this->assertSame( array(), array_values( array_diff( $shown, $before ) ), 'Version 1.2.0 did not show this.' );

		$saved = get_comment_delimited_block_content( 'chatlog/conversation', array( 'rawTranscript' => $transcript ), '' );
		$html  = do_blocks( $saved );
		$page  = html_entity_decode( wp_strip_all_tags( str_replace( array( '<br />', '</span>', '</time>', '</p>' ), "\n", $html ) ), ENT_QUOTES );
		$page  = array_map( 'trim', explode( "\n", $page ) );

		foreach ( array_merge( $shown, $hidden ) as $line ) {
			$this->assertContains( $line, $page );
		}
	}

	/**
	 * Saved chats in the layouts version 1.2.0 documented.
	 *
	 * @return array[]
	 */
	public function data_saved_chats() {
		return array(
			'Slack, one line'        => array(
				"sarah  9:32 AM\nGreat! Let's start with the tech stack discussion.\nWhat about React?\n\nmike  9:34 AM\n+1 for React.",
				array( 'sarah', '9:32 AM', "Great! Let's start with the tech stack discussion.", 'mike', '9:34 AM' ),
				array( 'What about React?', '+1 for React.' ),
			),
			'Slack, name above time' => array(
				"sarah\n9:30\nHey team!\nReady?\nmike\n9:31\nAbsolutely!",
				array( 'sarah', '9:30', 'Hey team!', 'mike', '9:31', 'Absolutely!' ),
				array( 'Ready?' ),
			),
			'WhatsApp'               => array(
				"[01/16/2024, 10:23:00] Mom: Good morning! Has everyone thought about the lake house trip next weekend?\n[01/16/2024, 10:25:00] Dad: I'm in!\nFriday or Saturday?",
				array( 'Mom', '01/16/2024, 10:23:00', 'Good morning! Has everyone thought about the lake house trip next weekend?' ),
				array( 'Dad', "I'm in!", 'Friday or Saturday?' ),
			),
			'SubRip'                 => array(
				"1\n00:00:00,000 --> 00:00:03,500\nWelcome to our tutorial!",
				array( 'Welcome to our tutorial!' ),
			),
			'WebVTT'                 => array(
				"WEBVTT\n\n00:00:01.000 --> 00:00:04.000\n<v Speaker 1>Good morning everyone.",
				array( 'Speaker 1', '00:00:01.000', 'Good morning everyone.' ),
			),
			'Descript'               => array(
				"Alice (00:00:01): Hello and welcome!\n[00:00:15] Bob: Thanks for having me!",
				array( 'Alice', '00:00:01', 'Hello and welcome!', 'Bob', '00:00:15', 'Thanks for having me!' ),
			),
		);
	}

	/**
	 * A second message from the same person has a time and no name.
	 */
	public function test_follow_up_message_keeps_its_speaker() {
		$this->assertSame(
			array( 'Alice|9:30 AM|Hello', 'Alice|9:31|One more thing' ),
			$this->parse( "Alice  9:30 AM\nHello\n9:31\nOne more thing" )
		);
	}
}
