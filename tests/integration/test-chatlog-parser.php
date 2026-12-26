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
	 * The Discord and Teams layouts copy these public examples:
	 *
	 * - Discord, July 2026: https://github.com/osaurus-ai/osaurus/blob/01de80e639306873e013e6285da1bc44b30a13d8/docs/evidence/computer-use-2026-07-22/applescript16-user-report.txt
	 * - Discord, 12-hour date: https://github.com/landy8697/open-scioly-fermi/blob/5c80fc0f26c26fae111b2797479fc874f7c96521/test_parser/misc/daily_fermi_raw_data.txt
	 * - Discord, 24-hour date: https://github.com/NP558565/100devs/blob/2aa791e2fc957a7b66eeed73a815bd158163e343/class69/info.txt
	 * - Teams chat, before August 2024: https://learn.microsoft.com/en-us/answers/questions/4425081/microsoft-teams-copying-name-timestamp-and-message
	 * - Teams chat, time only: https://github.com/tonybutzer/the_handbook/blob/30cca7a01860c92d1cbede1433da95475ff91bff/docs/_sources/00weekbyweek.md.txt
	 * - Teams chat, zero-width space: https://github.com/BhanuBuddha18/Codes/blob/9143116bdc19ac832c10b17d8a74ceacbc4d18d5/Azure%20PS%20Setup%20cmd.txt
	 * - Teams meeting transcript: https://learn.microsoft.com/en-us/graph/api/calltranscript-get?view=graph-rest-1.0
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
			'Slack, today'            => array( "Alice Smith\n  9:30 AM{$a}Today\nBob\n  9:32 AM{$b}" ),
			'Discord, day'            => array( "Alice Smith — Yesterday at 9:30 AM{$a}Bob — Today at 9:32 AM{$b}" ),
			'Discord, time only'      => array( "Alice Smith — 9:30 AM{$a}Bob — 9:32 AM{$b}" ),
			'Discord, name above day' => array( "Alice Smith\n — Yesterday at 9:30 AM{$a}Bob\n — 9:32 AM{$b}" ),
			'Discord, label'          => array( "Alice Smith\nOP\n — Yesterday at 9:30 AM{$a}Bob\r\nBOT\r\n — 9:32 AM{$b}" ),
			// The July 2026 paste has a narrow no-break space (U+202F) before AM and PM.
			'Discord, narrow space'   => array( "Alice Smith\nOP\n — Yesterday at 9:30\u{202F}AM{$a}Bob — 9:32\u{202F}AM{$b}" ),
			'Discord, 12-hour date'   => array( "Alice Smith — 03/15/2023 9:30 AM{$a}Bob — 03/15/2023 9:32 AM{$b}", '03/15/2023 9:30 AM', '03/15/2023 9:32 AM' ),
			'Discord, 24-hour date'   => array( "Alice Smith — 04/11/2022 21:30{$a}Bob — 04/11/2022 21:32{$b}", '04/11/2022 21:30', '04/11/2022 21:32' ),
			'Teams chat, yesterday'   => array( "[Yesterday 9:30 AM] Alice Smith{$a}[Yesterday 9:32 AM] Bob{$b}" ),
			'Teams chat, time only'   => array( "[9:30 AM] Alice Smith{$a}[9:32 AM] Bob{$b}" ),
			'Teams chat, no break'    => array( "[9:30 AM] Alice Smith\n    Hello there\nHow are you?\u{200B}[9:32 AM] Bob\n    Fine, thanks" ),
			'Teams meeting'           => array( "WEBVTT\n\n00:00:16.246 --> 00:00:17.726\n<v Alice Smith>Hello there\nHow are you?</v>\n\n00:00:18.000 --> 00:00:19.200\n<v Bob>Fine, thanks</v>", '00:00:16.246', '00:00:18.000' ),
		);
	}

	/**
	 * Discord gives a person's next message a time in brackets and no name.
	 *
	 * Copied from https://github.com/skylersaleh/SkyEmu/blob/c1a325df9e533fbe7e819cbec99a70820e43434c/docs/SameBoy%20Audio%20Video%20Sync.txt
	 */
	public function test_discord_follow_up_keeps_its_speaker() {
		$this->assertSame(
			array(
				"LIJI|2:41 AM|In Cocoa I'm basically asking Metal to render at the exact 59.72 frame rate",
				"LIJI|2:41 AM|Obviously it can't on most displays",
				'Sky|2:44 AM|So, is your scheme basically to sync on the audio and have duplicate frames occasionally?',
			),
			$this->parse( "LIJI — Today at 2:41 AM\nIn Cocoa I'm basically asking Metal to render at the exact 59.72 frame rate\n[2:41 AM]\nObviously it can't on most displays\n\nSky — Today at 2:44 AM\nSo, is your scheme basically to sync on the audio and have duplicate frames occasionally?" )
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
	 * A one-word message that matches a Slack label still shows.
	 */
	public function test_one_word_messages_show() {
		$this->assertSame(
			array( 'Alice|9:30 AM|Today', 'Bob|9:32 AM|New' ),
			$this->parse( "Alice  9:30 AM\nToday\nBob  9:32 AM\nNew" )
		);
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
				'[01/16/2024, 10:23:00] Mom: Good morning!',
				array( 'Mom', '01/16/2024, 10:23:00', 'Good morning!' ),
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
