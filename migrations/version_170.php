<?php
/**
 *
 * Stop Forum Spam extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\stopforumspam\migrations;

/**
* Migration for holding suspected spam posts in the approval queue
*/

class version_170 extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['sfs_queue']);
	}

	public static function depends_on()
	{
		return ['\phpbbmodders\stopforumspam\migrations\version_161'];
	}

	public function update_schema()
	{
		return [
			'add_tables'	=> [
				$this->table_prefix . 'sfs_queue'	=> [
					'COLUMNS'		=> [
						'post_id'			=> ['UINT', 0],
						'queue_time'		=> ['TIMESTAMP', 0],
						// score or down
						'queue_reason'		=> ['VCHAR:10', ''],
						// Bits of the fields that were looked up: 1 user name, 2 email, 4 IP
						'queue_checked'		=> ['TINT:4', 0],
						'username_freq'		=> ['UINT', 0],
						'username_conf'		=> ['DECIMAL', 0],
						'email_freq'		=> ['UINT', 0],
						'email_conf'		=> ['DECIMAL', 0],
						'ip_freq'			=> ['UINT', 0],
						'ip_conf'			=> ['DECIMAL', 0],
					],
					'PRIMARY_KEY'	=> 'post_id',
					'KEYS'			=> [
						'queue_time'	=> ['INDEX', 'queue_time'],
					],
				],
			],
		];
	}

	public function revert_schema()
	{
		return [
			'drop_tables'	=> [
				$this->table_prefix . 'sfs_queue',
			],
		];
	}

	public function update_data()
	{
		// All off by default, so nothing changes until a board turns it on
		return [
			['config.add', ['sfs_queue', 0]],
			['config.add', ['sfs_queue_confidence', 50]],
			['config.add', ['sfs_queue_down', 0]],

			['module.add', ['mcp', 0, 'MCP_SFS_QUEUE']],
			['module.add', ['mcp', 'MCP_SFS_QUEUE', [
				'module_basename'	=> '\phpbbmodders\stopforumspam\mcp\queue_module',
				'modes'				=> ['queue'],
			]]],
		];
	}
}
