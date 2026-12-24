<?php
/**
 *
 * Stop Forum Spam extension for the phpBB Forum Software package
 *
 * @copyright (c) 2017 Rich McGirr (RMcGirr83)
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

/**
* DO NOT CHANGE
*/
if (!defined('IN_PHPBB'))
{
	exit;
}

if (empty($lang) || !is_array($lang))
{
	$lang = [];
}

// DEVELOPERS PLEASE NOTE
//
// All language files should use UTF-8 as their encoding and the files must not contain a BOM.
//
// Placeholders can now contain order information, e.g. instead of
// 'Page %s of %s' you can (and should) write 'Page %1$s of %2$s', this allows
// translators to re-order the output of data while ensuring it remains correct
//
// You do not need this where single placeholders are used, e.g. 'Message %d' is fine
// equally where a string contains only two placeholders which are used to wrap text
// in a url you again do not need to specify an order e.g., 'Click %sHERE%s' is fine

$lang = array_merge($lang, [
	'LOG_SFS_REPORTED' => '<strong>User was reported to Stop Forum Spam</strong><br>» %1$s',
	'LOG_SFS_REPORT_FAILED' => '<strong>Reporting a disapproved post’s poster to Stop Forum Spam failed</strong><br>» %1$s',
	'SFS_REPORT_DISAPPROVED' => 'Report the poster to Stop Forum Spam',

	// Posts held for approval
	'MCP_SFS_QUEUE_EXPLAIN'	=> 'New topics and replies that Stop Forum Spam held for approval, in the forums where you can approve posts. They are also in the usual approval queue. Open a post to read it before you decide.',
	'SFS_QUEUE_HELD'		=> 'Held',
	'SFS_QUEUE_EMPTY'		=> 'No posts are held.',
	'SFS_QUEUE_TOTAL'		=> [
		1	=> '%d held post',
		2	=> '%d held posts',
	],
	'SFS_QUEUE_REASON_SCORE'	=> 'Stop Forum Spam score',
	'SFS_QUEUE_REASON_DOWN'		=> 'Stop Forum Spam was down',
	'SFS_QUEUE_DOWN_EXPLAIN'	=> 'Stop Forum Spam couldn’t be reached, so there are no scores.',
	'SFS_QUEUE_SCORE'		=> '%1$s%% confidence, frequency %2$d',
	'SFS_QUEUE_NOT_LISTED'	=> 'Not listed',
	'SFS_QUEUE_NOT_CHECKED'	=> 'Not checked',
]);
