<?php
/**
 *
 * Stop Forum Spam extension for the phpBB Forum Software package
 *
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
	'MCP_SFS_QUEUE'			=> 'Stop Forum Spam',
	'MCP_SFS_QUEUE_POSTS'	=> 'Held posts',

	// Log entries shown in a member's user notes
	'LOG_SFS_QUEUED'		=> '<strong>Stop Forum Spam held a post for approval</strong>:<br />Username: %1$s<br />IP: %2$s<br />Highest confidence: %4$s%%',
	'LOG_SFS_QUEUED_DOWN'	=> '<strong>Stop Forum Spam was down, so a post was held for approval</strong>:<br />Username: %1$s<br />IP: %2$s',
]);
