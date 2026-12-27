<?php
/**
 * Every synced pattern text saved by releases 1.1.0 to 1.2.0, as MD5 hashes.
 *
 * Those releases didn't record what they saved, so PFBT_Pattern_Manager uses
 * this list to tell an untouched pattern from an edited one. Each hash is of
 * the trimmed text, including the versions for Post Kinds and Bookmark Card
 * blocks, and the text WordPress 6.9 and 7.2 store when they filter HTML on save.
 *
 * Don't add to this list. Later releases record a fingerprint on each pattern.
 *
 * @package PostFormatsBlockThemes
 * @since 1.2.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'aside'    => array(
		'0c3cdc92c98aa40e001ab7eff999d095',
		'2feeb6707596dcacf77f70698c3ea0ca',
		'f81c80a1d9f290ba3a156749bb8150c6',
	),
	'audio'    => array(
		'1357304421caf54c22799bc661323fe5',
		'7d38e97650f5ce82d3f42c18cb6babdd',
		'ab7f0a0694ac99f8046f5375d423e5ea',
		'b1df83b0d38b1f09e78884e0a21fec53',
		'c1adec1ad29cf07444f65dec94e34370',
	),
	'chat'     => array(
		'6a0a17affca773e64a04c41635b9c226',
		'6bd76ee3a34355fd99e8c639ad523c49',
		'fa6d415f2b63378cdfd61509bee0844b',
	),
	'gallery'  => array(
		'59679647e6133e215c0f93aac7be5781',
		'69a7536f5cdf752c0c1a14735e7b0eb3',
		'70d9b830fce8b4e2cf2e23e820303960',
		'9be7bedaeba8b237c193e7633e0c4ae8',
		'b5e732df4c0fe2d66ae3b49b55435fe8',
		'c3ec8165bc5ab8da1bd8941cc8bda33f',
		'f807af65cef130d4ba22e162aadb265e',
	),
	'image'    => array(
		'04704bbe9d93876490da240b9a4162a8',
		'04883a14fccff1e59c15b0e8ff1f6c33',
		'0e4c6b33905925508ebf17f414fcd579',
		'1727f42cb43544b975983f74f103835c',
		'29b8a7f9cd5667a226fe817ebeea2d4e',
		'3e8d70b6f55e54367509ad8d04913486',
		'47a8e075acb5685fc5c97592c4c64b4d',
		'5784d5d2dc5a7af1e0bdbc50daeb8707',
		'8e5f1b6a4c24be61b1ea40b5dd50f789',
		'9cbbeb726981aacdf3637097f868690b',
		'a45771c46f8338c6bc9de4911d15fb04',
		'fdb75ce211adef5c4ff2d39e639151e3',
	),
	'link'     => array(
		'4037ad9711db15d2e104161ed7086166',
		'59ebedd315603e8a1cc874ad04589d45',
		'695e728bee9701075510cbf8cbad894b',
		'7f3277bb55af2a6ec2c2b87a7673295f',
		'a8cfb51a1f33e9ebcd51106f9ea1ff7b',
		'e0a073cb39b2625f7e273fe5c3612d83',
	),
	'quote'    => array(
		'05a8f05d9dffa68af2d11efd9af36bf8',
		'4b85871ce29e4d7a35286c62cff1dc2a',
		'60353d0038fd9adf65f3a9079be5951b',
		'9532c72cd0f0631b6745fe540c4bc6ad',
	),
	'standard' => array(
		'0c3cdc92c98aa40e001ab7eff999d095',
		'e430d486e26023b1794e3d1f1951d42e',
	),
	'status'   => array(
		'535c3fc527a3762e8c78d98a8e3134dd',
		'57d26dd7c39c5b0c40963e4361ef161d',
		'7f2130bcd581b04796c5918249f36a85',
		'86793ccf5b08d12e0bf083f8b1e6f3cb',
		'b9781bdf9a9ec40e6d3aa751a94e79a5',
	),
	'video'    => array(
		'25a150178cbaeecc701066464285e41f',
		'3e1cc7b5874df6870f45f51a3a9ebe23',
		'7ea73e1de237dc751da269cabe9dcdef',
		'981273f04df48a0e16f66faafa9603e2',
		'a88e7e1db23999a25ca0ddf5a0bf3aa6',
		'f4410766274bb4c3a4d6bda96a7b3047',
	),
);
