<?php
/**
 *
 * Stop Forum Spam extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\stopforumspam\core;

/**
 * Stands in for phpBB's function of this name, and keeps what it was given
 *
 * @param mixed ...$arguments
 * @return void
 */
function user_ban(...$arguments)
{
	\phpbbmodders\stopforumspam\tests\core\sfsapi_test::$ban_arguments = $arguments;
}

namespace phpbbmodders\stopforumspam\tests\core;

use phpbbmodders\stopforumspam\core\sfsapi;

/**
 * Tests \phpbbmodders\stopforumspam\core\sfsapi
 */
class sfsapi_test extends \phpbb_test_case
{
	/** @var array Arguments of the last ban */
	public static $ban_arguments = [];

	public static function ban_data()
	{
		return [
			'reason shown to the user'	=> [1, 'SFS_BANNED'],
			'reason kept to the staff'	=> [0, ''],
		];
	}

	/**
	 * @dataProvider ban_data
	 */
	public function test_ban_arguments_fit_this_phpbb_version($show_reason, $expected)
	{
		global $phpbb_root_path, $phpEx;

		$language = $this->getMockBuilder('\phpbb\language\language')->disableOriginalConstructor()->getMock();
		$language->method('lang')->willReturnArgument(0);
		$config = new \phpbb\config\config(['sfs_ban_ip' => 1, 'sfs_ban_time' => 60, 'sfs_ban_reason' => $show_reason]);
		$sfsapi = new sfsapi(
			$config,
			$language,
			$this->getMockBuilder('\phpbb\log\log')->disableOriginalConstructor()->getMock(),
			$this->getMockBuilder('\phpbb\user')->disableOriginalConstructor()->getMock(),
			$phpbb_root_path,
			$phpEx
		);

		$sfsapi->sfs_ban('ip', '192.0.2.1', 7);

		$names = array_map(function ($parameter) {
			return $parameter->getName();
		}, (new \ReflectionFunction('user_ban'))->getParameters());
		$this->assertCount(count($names), self::$ban_arguments);

		$ban = array_combine($names, self::$ban_arguments);
		$this->assertSame('ip', $ban['mode']);
		$this->assertSame('192.0.2.1', $ban['ban']);
		$this->assertSame(60, $ban['ban_len']);
		$this->assertSame('SFS_BANNED', $ban['ban_reason']);
		$this->assertSame($expected, $ban['ban_give_reason']);
	}
}
