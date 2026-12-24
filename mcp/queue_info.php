<?php
/**
 *
 * Stop Forum Spam extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\stopforumspam\mcp;

/**
* MCP module info: the list of posts Stop Forum Spam held for approval
*/
class queue_info
{
	public function module()
	{
		return [
			'filename'	=> '\phpbbmodders\stopforumspam\mcp\queue_module',
			'title'		=> 'MCP_SFS_QUEUE',
			'modes'		=> [
				'queue'	=> ['title' => 'MCP_SFS_QUEUE_POSTS', 'auth' => 'ext_phpbbmodders/stopforumspam && cfg_sfs_queue && aclf_m_approve', 'cat' => ['MCP_SFS_QUEUE']],
			],
		];
	}
}
